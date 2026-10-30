<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\SystemUpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use ZipArchive;

class SystemUpdaterVerificationTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private string $publicKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'\\devlib-updater-'.bin2hex(random_bytes(8));
        File::makeDirectory($this->root, 0755, true);

        [$privateKey, $publicKey] = $this->createKeyPair();
        File::copy($privateKey, $this->root.'/private.pem');
        $this->publicKey = trim(File::get($publicKey));
        config([
            'version.update_public_key' => $this->publicKey,
            'version.max_package_bytes' => 1024 * 1024,
            'version.max_extracted_bytes' => 1024 * 1024,
            'version.max_entries' => 20,
        ]);
    }

    protected function tearDown(): void
    {
        config(['version.filesystem_copy' => null, 'version.artisan_runner' => null]);
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_signed_package_is_verified_with_external_signer(): void
    {
        $zip = $this->package(['app/VerificationFixture.php' => '<?php return true;']);
        $preview = app(SystemUpdateService::class)->preview($zip);

        $this->assertSame(['app/VerificationFixture.php'], $preview['files']);
    }

    public function test_partial_copy_failure_restores_files_and_records_failure(): void
    {
        $sandbox = $this->root.'/application';
        File::makeDirectory($sandbox.'/app', 0755, true);
        File::put($sandbox.'/app/Old.php', 'old-baseline');
        File::put($sandbox.'/app/Unrelated.php', 'unrelated-baseline');

        $events = [];
        $copyCount = 0;
        config([
            'version.application_root' => $sandbox,
            'version.storage_root' => $this->root.'/storage',
            'version.update_root' => $this->root.'/storage/updates',
            'version.backup_root' => $this->root.'/storage/updates/backups',
            'version.temp_root' => $this->root.'/storage/updates/temp',
            'version.artisan_runner' => static function (): void {},
            'version.filesystem_copy' => static function (string $source, string $target, string $relative) use (&$events, &$copyCount): bool {
                $copyCount++;
                if ($copyCount === 3) {
                    $events[] = ['event' => 'throw', 'path' => $relative];
                    throw new \RuntimeException('Deterministic copy fault for test fixture.');
                }

                $events[] = ['event' => 'copy', 'path' => $relative];

                return copy($source, $target);
            },
        ]);

        $zip = $this->package([
            'app/Old.php' => 'new-value',
            'app/New.php' => 'new-file',
            'app/Fail.php' => 'failure-payload',
        ]);
        $baselineOldHash = hash_file('sha256', $sandbox.'/app/Old.php');
        $baselineUnrelatedHash = hash_file('sha256', $sandbox.'/app/Unrelated.php');
        $user = User::factory()->create();

        try {
            app(SystemUpdateService::class)->install($user, $zip);
            $this->fail('Expected deterministic copy failure.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Deterministic copy fault', $exception->getMessage());
        }

        $this->assertSame('copy', $events[0]['event']);
        $this->assertSame('copy', $events[1]['event']);
        $this->assertSame('throw', $events[2]['event']);
        $this->assertSame($baselineOldHash, hash_file('sha256', $sandbox.'/app/Old.php'));
        $this->assertFileDoesNotExist($sandbox.'/app/New.php');
        $this->assertSame($baselineUnrelatedHash, hash_file('sha256', $sandbox.'/app/Unrelated.php'));
        $this->assertDatabaseHas('system_updates', ['status' => 'failed']);
        $this->assertNotEmpty(glob($this->root.'/storage/updates/backups/*'));
    }

    public function test_missing_or_invalid_signature_is_rejected(): void
    {
        $missing = $this->package(['app/VerificationFixture.php' => 'x'], false);
        $this->assertPreviewRejected($missing, 'Signature paket wajib');

        $invalid = $this->package(['app/VerificationFixture.php' => 'x']);
        $manifest = $this->readManifest($invalid);
        $manifest['signature'] = base64_encode('invalid');
        $invalid = $this->rewriteManifest($invalid, $manifest);
        $this->assertPreviewRejected($invalid, 'Signature paket tidak cocok');
    }

    public function test_wrong_key_and_changed_manifest_are_rejected(): void
    {
        $zip = $this->package(['app/VerificationFixture.php' => 'x']);
        $manifest = $this->readManifest($zip);
        $manifest['description'] = 'changed';
        $changed = $this->rewriteManifest($zip, $manifest);
        $this->assertPreviewRejected($changed, 'Signature paket tidak cocok');

        [, $otherPublic] = $this->createKeyPair();
        config(['version.update_public_key' => trim(File::get($otherPublic))]);
        $this->assertPreviewRejected($zip, 'Signature paket tidak cocok');
    }

    public function test_checksum_and_file_manifest_tampering_are_rejected_after_valid_signing(): void
    {
        $zip = $this->package(['app/VerificationFixture.php' => 'x']);
        $manifest = $this->readManifest($zip);
        $manifest['files']['app/VerificationFixture.php'] = str_repeat('0', 64);
        $wrongChecksum = $this->signedPackageWithManifest($manifest, ['app/VerificationFixture.php' => 'x']);
        $this->assertPreviewRejected($wrongChecksum, 'Checksum tidak cocok');

        $missingFiles = $this->readManifest($zip);
        unset($missingFiles['files']);
        $this->assertPreviewRejected($this->signedPackageWithManifest($missingFiles, ['app/VerificationFixture.php' => 'x']), 'checksum files');

        $missingPayload = $this->readManifest($zip);
        $missingPayload['files']['app/Missing.php'] = hash('sha256', 'missing');
        $this->assertPreviewRejected($this->signedPackageWithManifest($missingPayload, ['app/VerificationFixture.php' => 'x']), 'Daftar file paket');

        $extraPayload = $this->readManifest($zip);
        $extraPayload['files']['app/Extra.php'] = hash('sha256', 'extra');
        $this->assertPreviewRejected($this->signedPackageWithManifest($extraPayload, [
            'app/VerificationFixture.php' => 'x',
            'app/Extra.php' => 'extra',
        ]), 'Daftar file paket');
    }

    public function test_traversal_absolute_duplicate_and_entry_limits_are_rejected(): void
    {
        $base = $this->readManifest($this->package(['app/VerificationFixture.php' => 'x']));
        foreach ([
            ['path' => '../escape.php', 'message' => 'Paket mengandung path traversal'],
            ['path' => '/absolute.php', 'message' => 'Paket mengandung path traversal'],
        ] as $case) {
            $path = $case['path'];
            $message = $case['message'];
            $manifest = $base;
            $manifest['files'] = [$path => hash('sha256', 'x')];
            $this->assertPreviewRejected($this->signedPackageWithManifest($manifest, [$path => 'x']), $message);
        }

        $manifest = $base;
        $manifest['files']['app/VerificationFixture.php'] = hash('sha256', 'x');
        $duplicateZip = $this->signedPackageWithManifest($manifest, ['app/VerificationFixture.php' => 'x'], true);
        $this->assertPreviewRejected($duplicateZip, 'entri duplikat');

        config(['version.max_entries' => 1]);
        $this->assertPreviewRejected($this->package(['app/VerificationFixture.php' => 'x']), 'terlalu banyak entry');
    }

    public function test_unconfigured_key_and_extraction_limit_are_rejected(): void
    {
        $zip = $this->package(['app/VerificationFixture.php' => 'x']);
        config(['version.update_public_key' => null]);
        $this->assertPreviewRejected($zip, 'Public key updater belum dikonfigurasi');

        config(['version.update_public_key' => $this->publicKey, 'version.max_extracted_bytes' => 1]);
        $this->assertPreviewRejected($zip, 'Ukuran hasil ekstraksi');
    }

    public function test_symlink_entry_and_package_byte_limit_are_rejected(): void
    {
        $zip = $this->package(['app/VerificationFixture.php' => 'x']);
        $manifest = $this->readManifest($this->package(['app/VerificationFixture.php' => 'x']));
        $manifest['files']['app/link.php'] = hash('sha256', 'target');
        $signed = $this->signedPackageWithManifest($manifest, [
            'app/VerificationFixture.php' => 'x',
            'app/link.php' => 'target',
        ]);
        $symlinkZip = $this->root.'/symlink.zip';
        $archive = new ZipArchive;
        $this->assertTrue($archive->open($symlinkZip, ZipArchive::CREATE) === true);
        $source = new ZipArchive;
        $this->assertTrue($source->open($signed) === true);
        for ($i = 0; $i < $source->numFiles; $i++) {
            $archive->addFromString($source->getNameIndex($i), $source->getFromIndex($i));
        }
        $source->close();
        $archive->setExternalAttributesName('app/link.php', ZipArchive::OPSYS_UNIX, 0120000 << 16, 0);
        $archive->close();
        $this->assertPreviewRejected($symlinkZip, 'symlink');

        config(['version.max_package_bytes' => 100]);
        $this->assertPreviewRejected($zip, 'Ukuran paket update');
    }

    /** @param array<string,string> $files */
    private function package(array $files, bool $sign = true, bool $duplicate = false): string
    {
        $manifest = [
            'name' => SystemUpdateService::APP_NAME,
            'version' => '1.3.0',
            'previous_version' => '1.1',
            'requires_php' => '>=8.3',
            'migrations' => false,
            'files' => array_map(static fn (string $contents): string => hash('sha256', $contents), $files),
        ];

        if ($sign) {
            return $this->signedPackageWithManifest($manifest, $files, $duplicate);
        }

        return $this->zipManifest($manifest, $files, $duplicate);
    }

    /** @param array<string,string> $files */
    private function signedPackageWithManifest(array $manifest, array $files, bool $duplicate = false): string
    {
        unset($manifest['signature']);
        $sort = static function (array $value) use (&$sort): array {
            if (! array_is_list($value)) {
                ksort($value);
            }
            foreach ($value as &$item) {
                if (is_array($item)) {
                    $item = $sort($item);
                }
            }

            return $value;
        };
        $manifestPath = $this->root.'/manifest-'.bin2hex(random_bytes(4)).'.json';
        File::put($manifestPath, json_encode($sort($manifest), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $signaturePath = $manifestPath.'.sig';
        $openssl = (new ExecutableFinder)->find('openssl');
        $this->assertNotNull($openssl, 'OpenSSL CLI must be available on PATH.');
        (new Process([$openssl, 'dgst', '-sha256', '-sign', $this->root.'/private.pem', '-out', $signaturePath, $manifestPath]))->mustRun();
        $manifest['signature'] = base64_encode(File::get($signaturePath));

        return $this->zipManifest($manifest, $files, $duplicate);
    }

    /** @param array<string,string> $manifest @param array<string,string> $files */
    private function zipManifest(array $manifest, array $files, bool $duplicate = false): string
    {
        $path = $this->root.'/package-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('update.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
            if ($duplicate) {
                $zip->addFromString($name, $contents);
            }
        }
        $zip->close();

        return $path;
    }

    /** @return array{string,string} */
    private function createKeyPair(): array
    {
        $privatePath = $this->root.'/private-'.bin2hex(random_bytes(4)).'.pem';
        $publicPath = $this->root.'/public-'.bin2hex(random_bytes(4)).'.pem';
        $openssl = (new ExecutableFinder)->find('openssl');
        $this->assertNotNull($openssl, 'OpenSSL CLI must be available on PATH.');

        $generate = new Process([$openssl, 'genrsa', '-out', $privatePath, '2048']);
        $generate->mustRun();
        $export = new Process([$openssl, 'rsa', '-in', $privatePath, '-pubout', '-out', $publicPath]);
        $export->mustRun();

        return [$privatePath, $publicPath];
    }

    /** @return array<string,mixed> */
    private function readManifest(string $zipPath): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);
        $manifest = json_decode($zip->getFromName('update.json'), true, 512, JSON_THROW_ON_ERROR);
        $zip->close();

        return $manifest;
    }

    /** @param array<string,mixed> $manifest */
    private function rewriteManifest(string $zipPath, array $manifest): string
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name !== 'update.json') {
                $files[$name] = $zip->getFromIndex($i);
            }
        }
        $zip->close();

        return $this->zipManifest($manifest, $files);
    }

    private function assertPreviewRejected(string $zip, string $message): void
    {
        try {
            app(SystemUpdateService::class)->preview($zip);
            $this->fail('Paket seharusnya ditolak: '.$message);
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }
}
