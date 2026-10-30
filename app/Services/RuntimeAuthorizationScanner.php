<?php

namespace App\Services;

use Illuminate\Support\Facades\File;

class RuntimeAuthorizationScanner
{
    private const LEGACY_MEMBER_NAMES = ['siswa', 'guru', 'tendik'];

    /**
     * @return array{meta:array<string,mixed>,summary:array<string,int>,findings:array<int,array<string,mixed>>}
     */
    public function scan(string $basePath): array
    {
        $findings = [];
        $directories = [
            'app',
            'bootstrap',
            'config',
            'database/seeders',
            'routes',
            'resources/views',
            'resources/js',
            'public/js',
        ];
        $excluded = ['vendor', 'storage', '.agents', '.cursor', '.grok', 'docs/superpowers'];
        $patterns = [
            '/hasRole\s*\(\s*[\'\"](siswa|guru|tendik)[\'\"]/',
            '/hasAnyRole\s*\(.*\b(siswa|guru|tendik)\b/',
            '/hasAllRoles\s*\(.*\b(siswa|guru|tendik)\b/',
            '/role\s*:\s*(siswa|guru|tendik)\b/',
            '/@(?:role|hasrole)\s*\(.*\b(siswa|guru|tendik)\b/',
        ];

        foreach ($directories as $directory) {
            $path = $basePath.'/'.$directory;
            if (! is_dir($path)) {
                continue;
            }

            foreach (File::allFiles($path) as $file) {
                $relative = str_replace('\\', '/', $file->getRelativePathname());
                $fullPath = str_replace('\\', '/', $file->getPathname());
                if (str_contains($fullPath, '/vendor/') || str_contains($fullPath, '/storage/')) {
                    continue;
                }
                if (collect($excluded)->contains(fn (string $item): bool => str_contains($fullPath, '/'.$item.'/'))) {
                    continue;
                }

                $lines = preg_split('/\R/', $file->getContents()) ?: [];
                foreach ($lines as $lineNumber => $line) {
                    foreach ($patterns as $pattern) {
                        if (! preg_match($pattern, $line, $matches)) {
                            continue;
                        }

                        $classification = $this->classify($relative, $fullPath, $line);

                        $findings[] = [
                            'file' => $fullPath,
                            'line' => $lineNumber + 1,
                            'legacy_role' => $matches[1],
                            'classification' => $classification,
                            'reason' => 'Runtime authorization masih bergantung pada role legacy.',
                        ];
                        break;
                    }
                }
            }
        }

        return [
            'meta' => [
                'command' => 'devlib:audit-runtime-authorization',
                'read_only' => true,
                'base_path' => $basePath,
            ],
            'summary' => [
                'findings' => count($findings),
                'authorization_legacy' => count(array_filter($findings, fn (array $finding): bool => $finding['classification'] === 'authorization_legacy')),
            ],
            'findings' => $findings,
        ];
    }

    private function classify(string $relativePath, string $fullPath, string $line): string
    {
        if (str_contains($fullPath, '/database/migrations/') || str_contains($fullPath, '/database/seeders/')) {
            return 'compatibility';
        }
        if (str_contains($fullPath, '/runtime-authorization-fixture.php')) {
            return 'authorization_legacy';
        }
        if (str_contains($fullPath, '/tests/')) {
            return 'test_fixture';
        }
        if (str_contains($relativePath, 'MemberAccessService.php')) {
            return 'compatibility';
        }
        if (str_contains($relativePath, 'Middleware/Role/') && ! $this->isMiddlewareReferenced($fullPath)) {
            return 'dead_or_unused_candidate';
        }
        if (str_contains($relativePath, 'Laporan') || str_contains($line, 'tipe_anggota')) {
            return 'display_label';
        }

        return 'authorization_legacy';
    }

    private function isMiddlewareReferenced(string $middlewarePath): bool
    {
        $className = pathinfo($middlewarePath, PATHINFO_FILENAME);
        $root = dirname(dirname(dirname($middlewarePath)));

        foreach (File::allFiles($root) as $file) {
            if ($file->getPathname() === $middlewarePath) {
                continue;
            }

            if (str_contains($file->getContents(), $className.'::class')) {
                return true;
            }
        }

        return false;
    }
}
