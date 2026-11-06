<?php

namespace App\Services;

use App\Models\SystemUpdate;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * SystemUpdateService
 *
 * Bertanggung jawab atas seluruh logic penerimaan & pemasangan paket update
 * ZIP. Controller hanya melakukan orchestration/request handling.
 *
 * Paket update wajib memiliki signature RSA/SHA-256 yang diverifikasi
 * terhadap public key konfigurasi aplikasi. Public key tidak pernah dipercaya
 * dari dalam paket. Manifest dan checksum file ditandatangani sebagai satu
 * canonical payload; update tanpa key atau signature ditolak.
 */
class SystemUpdateService
{
    public const LOCK_KEY = 'smangun-system-update-lock';

    public const LOCK_SECONDS = 600;

    public const SIGNATURE_ALGORITHM = OPENSSL_ALGO_SHA256;

    public function applicationRoot(): string
    {
        return rtrim((string) (config('version.application_root') ?: base_path()), '/\\');
    }

    public function storageRoot(): string
    {
        return rtrim((string) (config('version.storage_root') ?: storage_path()), '/\\');
    }

    public function updatesRoot(): string
    {
        return rtrim((string) (config('version.update_root') ?: $this->storageRoot().'/app/updates'), '/\\');
    }

    public function backupRoot(): string
    {
        return rtrim((string) (config('version.backup_root') ?: $this->updatesRoot().'/backups'), '/\\');
    }

    public function tempRoot(): string
    {
        return rtrim((string) (config('version.temp_root') ?: $this->updatesRoot().'/temp'), '/\\');
    }

    private function runArtisan(string $command, array $parameters = []): void
    {
        $runner = config('version.artisan_runner');
        if (is_callable($runner)) {
            $exitCode = $runner($command, $parameters);

            if (is_int($exitCode) && $exitCode !== 0) {
                throw new \RuntimeException('Perintah Artisan gagal: '.$command.' (exit '.$exitCode.').');
            }

            return;
        }

        $exitCode = Artisan::call($command, $parameters);
        if ($exitCode !== 0) {
            throw new \RuntimeException('Perintah Artisan gagal: '.$command.' (exit '.$exitCode.').');
        }
    }

    /** Nama aplikasi yang wajib cocok pada update.json. */
    public const APP_NAME = 'SMANGUNLIB';

    /** Direktori aplikasi yang boleh diubah oleh paket update. */
    public const ALLOWED_ROOTS = [
        'app/', 'bootstrap/', 'config/', 'database/', 'public/', 'resources/', 'routes/',
    ];

    /** File yang TIDAK PERNAH boleh ada dalam paket update. */
    public const FORBIDDEN_PATHS = [
        '.env', '.env.example', 'storage/', 'vendor/', '.git/', '.gitignore',
        'phpunit.xml', 'phpunit.mysql.xml',
        'composer.json', 'composer.lock', 'public/storage/', 'bootstrap/cache/', 'public/php.ini', 'public/user.ini',
        'app/Services/InstallerService.php',
        'app/Http/Controllers/InstallerController.php',
        'routes/installer.php',
        'app/Http/Middleware/RedirectIfInstalled.php',
        'app/Http/Middleware/CheckIfInstalled.php',
        'public/installer-bootstrap.php',
    ];

    // ---------------------------------------------------------------- CORE

    public function currentVersion(): string
    {
        $path = $this->releaseStatePath();
        if (is_file($path)) {
            $release = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($release) || ! is_string($release['version'] ?? null) || $this->normalizeApplicationVersion($release['version']) === null) {
                throw new \RuntimeException('Identitas versi terpasang tidak valid.');
            }

            return $release['version'];
        }

        return (string) config('version.app', '1.0.0');
    }

    /**
     * Validasi paket + inspeksi ZIP, tanpa mengubah file aplikasi.
     * Mengembalikan data untuk layar preview.
     *
     * @return array<string,mixed>
     */
    public function preview(string $zipPath): array
    {
        $zip = $this->openZip($zipPath);

        try {
            $manifest = $this->readManifest($zip);
            $this->validateManifest($manifest);
            $entries = $this->inspectEntries($zip);
            $files = $this->filterAllowedFiles($entries);
            $this->verifyChecksums($zip, $manifest, $files);
            $this->verifySignature($manifest);
            $this->verifyBaseline($manifest);

            if (count($files) === 0) {
                throw new \RuntimeException('Paket update tidak mengandung file aplikasi yang valid.');
            }

            return [
                'manifest' => $manifest,
                'package_sha256' => hash_file('sha256', $zipPath),
                'package_name' => basename($zipPath),
                'package_size' => $this->formatBytes(filesize($zipPath)),
                'files' => $files,
                'file_count' => count($files),
                'current_version' => $this->currentVersion(),
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * Pasang paket update. Urutan sesuai spesifikasi:
     * lock -> validasi -> backup -> extract -> copy -> migrate -> clear cache -> record.
     */
    public function install(User $user, string $zipPath, ?string $expectedChecksum = null): SystemUpdate
    {
        $lock = $this->acquireInstallLock();
        $releaseBefore = is_file($this->releaseStatePath()) ? file_get_contents($this->releaseStatePath()) : null;
        $releaseWritten = false;
        $originalZipPath = $zipPath;

        $update = null;
        $maintenance = false;
        $backupPath = null;
        $previewFiles = [];
        $migrationStarted = false;
        $maintenanceOwned = false;
        $fileRollbackSucceeded = false;

        try {
            $archive = $this->openZip($zipPath);
            $archive->close();
            $frozenZip = $this->updatesRoot().'/pending-'.Str::uuid().'.zip';
            if (! copy($zipPath, $frozenZip)) {
                throw new \RuntimeException('Gagal menyiapkan salinan paket.');
            }
            $zipPath = $frozenZip;
            if ($expectedChecksum !== null && ! hash_equals($expectedChecksum, hash_file('sha256', $zipPath))) {
                throw new \RuntimeException('Paket berubah sejak preview. Unggah ulang paket.');
            }
            // Catat history sedini mungkin agar kegagalan validasi tetap tercatat.
            $zip = $this->openZip($zipPath);
            try {
                $manifest = $this->readManifest($zip);
            } finally {
                $zip->close();
            }

            $update = SystemUpdate::create([
                'versi_baru' => $manifest['version'] ?? 'unknown',
                'versi_lama' => $this->currentVersion(),
                'version' => $manifest['version'] ?? 'unknown',
                'previous_version' => $manifest['previous_version'] ?? null,
                'description' => $manifest['description'] ?? null,
                'package_name' => basename($originalZipPath),
                'status' => 'installing',
                'installed_by' => $user->id,
                'installed_at' => now(),
                'metadata' => ['current_version' => $this->currentVersion(), 'release_state_before' => $releaseBefore],
            ]);

            $preview = $this->preview($zipPath);
            $manifest = $preview['manifest'];
            $previewFiles = $preview['files'];

            // 1. Backup file yang akan ditimpa. Gagal = STOP.
            $backupPath = $this->createBackup($previewFiles);

            if (($manifest['migrations'] ?? false) === true) {
                $databaseBackup = config('version.database_backup_path');
                if (! $this->isRestorableBackupArtifact($databaseBackup)) {
                    throw new \RuntimeException(
                        'Update dengan migrasi membutuhkan artifact backup database DEVLIB yang dapat diverifikasi.'
                    );
                }
            }

            // 2. Extract aman ke temp direktori updater (bukan project root).
            $tempDir = $this->extract($zipPath);

            // 3. Pertahankan maintenance sepanjang copy, migrasi, dan cache.
            // Jangan mengambil kepemilikan bila aplikasi sudah maintenance.
            if (! app()->maintenanceMode()->active()) {
                $this->runArtisan('down');
                $maintenance = true;
                $maintenanceOwned = true;
            }

            // 4. Copy file aplikasi yang diizinkan.
            $this->applyFiles($tempDir, $preview['files']);

            // 5. Jalankan migrasi jika diminta.
            if (($manifest['migrations'] ?? false) === true) {
                $migrationStarted = true;
                $this->runArtisan('migrate', ['--force' => true]);
            }

            $health = $this->healthCheck();
            if (! $health['healthy']) {
                throw new \RuntimeException('Pemeriksaan kesehatan aplikasi gagal.');
            }
            $this->writeReleaseState(json_encode([
                'version' => $manifest['version'],
                'build' => $manifest['candidate_sha256'] ?? null,
                'installed_at' => now()->toIso8601String(),
            ], JSON_THROW_ON_ERROR));
            $releaseWritten = true;

            // 6. Bersihkan cache config/route/view.
            $this->runArtisan('optimize:clear');

            if ($maintenanceOwned) {
                $this->runArtisan('up');
                $maintenance = false;
                $maintenanceOwned = false;
            }

            $update->update([
                'status' => 'success',
                'backup_path' => $backupPath,
                'metadata' => array_merge($update->metadata ?? [], ['files' => $previewFiles, 'health' => $health, 'migrations' => $manifest['migrations'] ?? false]),
            ]);

            return $update->fresh();
        } catch (\Throwable $e) {
            if ($update) {
                $log = mb_substr($e->getMessage(), 0, 2000);

                if (! empty($migrationStarted)) {
                    $databaseBackupPath = config('version.database_backup_path');
                    $log .= ' | Beberapa file mungkin sudah diterapkan. DB rollback BELUM otomatis — '
                        .'pulihkan database secara manual dari artifact: '.(is_string($databaseBackupPath) ? $databaseBackupPath : 'UPDATE_DATABASE_BACKUP_PATH belum tersedia');
                }

                $rollbackLog = '';
                if (is_string($backupPath) && is_dir($backupPath)) {
                    try {
                        $this->restoreFiles($backupPath, $previewFiles);
                        if ($releaseWritten) {
                            $this->writeReleaseState($releaseBefore);
                        }
                        $this->runArtisan('optimize:clear');
                        $fileRollbackSucceeded = true;
                        $rollbackLog = $migrationStarted
                            ? ' File rollback berhasil; pemulihan database tetap diperlukan.'
                            : ' File rollback otomatis berhasil.';
                    } catch (\Throwable $rollbackException) {
                        $rollbackLog = ' File rollback gagal; backup dipertahankan untuk pemulihan manual.';
                        $log .= ' | Rollback exception: '.get_class($rollbackException);
                    }
                }

                $update->update([
                    'status' => 'failed',
                    'log' => mb_substr($log.$rollbackLog, 0, 2000),
                    'backup_path' => $backupPath,
                ]);

                if (! $migrationStarted && $fileRollbackSucceeded && $maintenanceOwned) {
                    $this->runArtisan('up');
                    $maintenance = false;
                    $maintenanceOwned = false;
                }
            }

            throw $e;
        } finally {
            $this->cleanupTemp($zipPath);
            if ($originalZipPath !== $zipPath) {
                @unlink($originalZipPath);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function isRestorableBackupArtifact(mixed $backupPath): bool
    {
        if (! is_string($backupPath) || ! is_file($backupPath) || filesize($backupPath) === 0) {
            return false;
        }

        $zip = new ZipArchive;
        if ($zip->open($backupPath) !== true) {
            return false;
        }

        try {
            $metadataRaw = $zip->getFromName('backup.json');
            $metadata = is_string($metadataRaw) ? json_decode($metadataRaw, true) : null;
            $sqlFile = is_array($metadata) ? ($metadata['sql_file'] ?? null) : null;
            $expectedHash = is_array($metadata) ? ($metadata['sql_sha256'] ?? null) : null;
            $database = is_array($metadata) ? ($metadata['database'] ?? null) : null;

            if (! is_array($metadata)
                || ($metadata['format'] ?? null) !== 'devlib-database-backup-v1'
                || ! is_string($sqlFile)
                || ! is_string($expectedHash)
                || ! preg_match('/^[a-f0-9]{64}$/i', $expectedHash)
                || ! is_string($database)
                || (config('version.database_backup_database') !== null
                    && $database !== config('version.database_backup_database'))) {
                return false;
            }

            $sql = $zip->getFromName($sqlFile);

            return is_string($sql) && hash_equals($expectedHash, hash('sha256', $sql));
        } finally {
            $zip->close();
        }
    }

    public function history(int $perPage = 15)
    {
        return SystemUpdate::query()
            ->with('user:id,name')
            ->latest('id')
            ->paginate($perPage);
    }

    public function show(int $id): SystemUpdate
    {
        return SystemUpdate::query()->with('user:id,name')->findOrFail($id);
    }

    private function releaseStatePath(): string
    {
        return $this->storageRoot().'/app/installed-release.json';
    }

    private function writeReleaseState(?string $contents): void
    {
        $path = $this->releaseStatePath();
        if ($contents === null) {
            if (is_file($path) && ! unlink($path)) {
                throw new \RuntimeException('Gagal memulihkan identitas versi.');
            }

            return;
        }
        if (! is_dir(dirname($path)) && ! mkdir(dirname($path), 0755, true) && ! is_dir(dirname($path))) {
            throw new \RuntimeException('Gagal membuat direktori identitas versi.');
        }
        $temporary = $path.'.'.Str::uuid().'.tmp';
        if (file_put_contents($temporary, $contents, LOCK_EX) === false || ! rename($temporary, $path)) {
            @unlink($temporary);
            throw new \RuntimeException('Gagal menyimpan identitas versi.');
        }
    }

    /** @return resource */
    private function acquireInstallLock()
    {
        $root = $this->updatesRoot();
        if (! is_dir($root) && ! mkdir($root, 0755, true) && ! is_dir($root)) {
            throw new \RuntimeException('Direktori updater tidak dapat ditulis.');
        }
        $handle = fopen($root.'/install.lock', 'c');
        if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            throw new \RuntimeException('Update sedang diproses oleh administrator lain.');
        }

        return $handle;
    }

    private function assertSafeTarget(string $relative): void
    {
        if ($this->isPathTraversal($relative) || str_contains($relative, '\\') || $this->isForbidden($relative)
            || ! preg_match('~^(app|bootstrap|config|database|public|resources|routes)/[A-Za-z0-9_./@ -]+$~D', $relative)
            || in_array('.', explode('/', $relative), true)) {
            throw new \RuntimeException('Path target tidak aman: '.$relative);
        }
        $root = realpath($this->applicationRoot());
        if ($root === false) {
            throw new \RuntimeException('Direktori aplikasi tidak ditemukan.');
        }
        $target = $this->applicationRoot();
        foreach (explode('/', $relative) as $component) {
            if ($component === '' || str_starts_with($component, '.')) {
                throw new \RuntimeException('Path target tidak aman.');
            }
            $target .= DIRECTORY_SEPARATOR.$component;
            if (is_link($target)) {
                throw new \RuntimeException('Symlink target ditolak: '.$relative);
            }
            $resolved = realpath($target);
            if ($resolved !== false && ! str_starts_with($resolved, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
                throw new \RuntimeException('Target berada di luar aplikasi.');
            }
        }
    }

    /** @param array<string, mixed> $manifest */
    private function verifyBaseline(array $manifest): void
    {
        if (! isset($manifest['format_version'])) {
            return;
        }
        if ($manifest['format_version'] !== 2 || ! is_array($manifest['baseline_files'] ?? null)
            || ! is_array($manifest['before'] ?? null) || ! is_string($manifest['previous_version'] ?? null)
            || ($manifest['baseline_files'] ?? []) === []
            || ($manifest['baseline_sha256'] ?? null) !== hash('sha256', $this->canonicalJson($manifest['baseline_files']))) {
            throw new \RuntimeException('Manifest baseline tidak valid.');
        }
        foreach ($manifest['baseline_files'] as $relative => $expected) {
            // Installer files can be baseline evidence, but can never be package targets.
            if (! is_string($relative) || ! preg_match('~^(app|bootstrap|config|database|public|resources|routes)/[A-Za-z0-9_./@ -]+$~D', $relative)
                || $this->isPathTraversal($relative) || str_contains($relative, '\\')
                || ! is_string($expected) || ! preg_match('/^[a-f0-9]{64}$/D', $expected)) {
                throw new \RuntimeException('Path/hash baseline tidak valid.');
            }
            $target = $this->applicationRoot().'/'.$relative;
            $resolved = realpath($target);
            $root = realpath($this->applicationRoot());
            if ($resolved === false || $root === false || ! str_starts_with($resolved, $root.DIRECTORY_SEPARATOR)
                || ! is_file($target) || ! hash_equals($expected, hash_file('sha256', $target))) {
                throw new \RuntimeException('File hosting berbeda dari baseline: '.$relative);
            }
        }
        foreach ($manifest['files'] as $relative => $checksum) {
            $this->assertSafeTarget($relative);
            if (! array_key_exists($relative, $manifest['before']) || $manifest['before'][$relative] !== ($manifest['baseline_files'][$relative] ?? null)) {
                throw new \RuntimeException('Hash sebelum perubahan tidak cocok dengan baseline.');
            }
            if ($manifest['before'][$relative] === null && file_exists($this->applicationRoot().'/'.$relative)) {
                throw new \RuntimeException('File baru sudah ada di hosting: '.$relative);
            }
        }
        foreach (['composer.json', 'composer.lock'] as $dependency) {
            $expected = $manifest['baseline_dependencies'][$dependency] ?? null;
            $file = $this->applicationRoot().'/'.$dependency;
            $actual = is_file($file) ? hash_file('sha256', $file) : null;
            if ($actual !== $expected) {
                throw new \RuntimeException('Dependensi hosting berbeda dari baseline.');
            }
        }
    }

    // ------------------------------------------------------------- VALIDATE

    private function openZip(string $zipPath): ZipArchive
    {
        if (! is_file($zipPath)) {
            throw new \RuntimeException('Berkas paket update tidak ditemukan.');
        }

        $packageSize = filesize($zipPath);
        if ($packageSize === false || $packageSize <= 0 || $packageSize > config('version.max_package_bytes')) {
            throw new \RuntimeException('Ukuran paket update melebihi batas yang diizinkan.');
        }

        if (strtolower(pathinfo($zipPath, PATHINFO_EXTENSION)) !== 'zip') {
            throw new \RuntimeException('Berkas bukan ZIP.');
        }

        $zip = new ZipArchive;
        $status = $zip->open($zipPath);

        if ($status !== true) {
            throw new \RuntimeException('Paket ZIP corrupt atau tidak dapat dibaca.');
        }

        return $zip;
    }

    /** @return array<string,mixed> */
    private function readManifest(ZipArchive $zip): array
    {
        $raw = $zip->getFromName('update.json');

        if ($raw === false) {
            throw new \RuntimeException('update.json tidak ditemukan di dalam paket.');
        }

        $manifest = json_decode($raw, true);

        if (! is_array($manifest)) {
            throw new \RuntimeException('update.json tidak valid (bukan JSON yang benar).');
        }

        return $manifest;
    }

    /** @param  array<string,mixed>  $m */
    private function validateManifest(array $m): void
    {
        $name = $m['name'] ?? null;
        $version = $m['version'] ?? null;
        $previous = $m['previous_version'] ?? null;

        if ($name !== self::APP_NAME) {
            throw new \RuntimeException('Nama paket tidak sesuai (harus "'.self::APP_NAME.'").');
        }

        if (empty($m['signature']) || ! is_string($m['signature'])) {
            throw new \RuntimeException('Signature paket wajib ada di update.json.');
        }

        if (! is_string($version) || ! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            throw new \RuntimeException('Versi paket tidak valid.');
        }

        $current = $this->currentVersion();
        $currentNormalized = $this->normalizeApplicationVersion($current);

        if ($currentNormalized === null) {
            throw new \RuntimeException('Versi aplikasi saat ini tidak valid.');
        }

        if (version_compare($currentNormalized, $version, '>=')) {
            throw new \RuntimeException('Versi paket harus lebih baru dari versi saat ini ('.$current.').');
        }

        // previous_version wajib cocok dengan versi yang berjalan saat ini.
        $previousNormalized = $previous === null || ! is_string($previous)
            ? null
            : $this->normalizeApplicationVersion($previous);

        if ($previous !== null && ($previousNormalized === null || $previousNormalized !== $currentNormalized)) {
            throw new \RuntimeException(
                'previous_version ('.$previous.') tidak cocok dengan versi saat ini ('.$current.').'
            );
        }

        if (isset($m['requires_php'])) {
            $required = $m['requires_php'];
            if (is_string($required) && ! $this->checkPhpConstraint($required)) {
                throw new \RuntimeException('Paket tidak kompatibel dengan PHP '.PHP_VERSION.' (membutuhkan '.$required.').');
            }
        }

        $migrationFlag = $m['migrations'] ?? false;
        $fileHashes = $m['files'] ?? [];
        $beforeHashes = $m['before'] ?? [];
        if (! is_bool($migrationFlag) || ! is_array($fileHashes) || ! is_array($beforeHashes)) {
            throw new \RuntimeException('Metadata migrasi paket tidak valid.');
        }

        $migrationFiles = array_filter(
            array_keys($fileHashes),
            static fn (mixed $path): bool => is_string($path) && str_starts_with($path, 'database/migrations/')
        );
        if ($migrationFlag !== (count($migrationFiles) > 0)) {
            throw new \RuntimeException('Penanda migrasi paket tidak cocok dengan isi file.');
        }

        foreach ($migrationFiles as $migrationFile) {
            if (! preg_match('~^database/migrations/\d{4}_\d{2}_\d{2}_\d{6}_[A-Za-z0-9_]+\.php$~D', $migrationFile)
                || ($beforeHashes[$migrationFile] ?? null) !== null) {
                throw new \RuntimeException('Paket hanya boleh menambahkan file migrasi Laravel baru.');
            }
        }
    }

    private function normalizeApplicationVersion(string $version): ?string
    {
        $version = trim(str_ireplace('V', '', $version));

        if (! preg_match('/^(\d+)\.(\d+)(?:\.(\d+))$/', $version, $matches)) {
            if (! preg_match('/^(\d+)\.(\d+)$/', $version, $matches)) {
                return null;
            }

            return $matches[1].'.'.$matches[2].'.0';
        }

        return $matches[1].'.'.$matches[2].'.'.$matches[3];
    }

    /**
     * Verify the signed manifest metadata. `signature` is excluded from the
     * payload to avoid circular signing; every other manifest field is signed.
     */
    private function verifySignature(array $manifest): void
    {
        $publicKey = config('version.update_public_key');
        $publicKeyFile = $this->storageRoot().'/app/update-public.pem';
        if ((! is_string($publicKey) || trim($publicKey) === '') && is_file($publicKeyFile)) {
            $publicKey = file_get_contents($publicKeyFile);
        }
        if (! is_string($publicKey) || trim($publicKey) === '') {
            throw new \RuntimeException('Public key updater belum dikonfigurasi pada aplikasi.');
        }

        $signature = base64_decode((string) $manifest['signature'], true);
        if ($signature === false || $signature === '') {
            throw new \RuntimeException('Signature paket tidak valid.');
        }

        $payload = $manifest;
        unset($payload['signature']);
        $payload = $this->canonicalJson($payload);

        $verified = openssl_verify($payload, $signature, $publicKey, self::SIGNATURE_ALGORITHM);
        if ($verified !== 1) {
            throw new \RuntimeException('Signature paket tidak cocok dengan public key tepercaya.');
        }
    }

    private function canonicalJson(mixed $value): string
    {
        if (is_array($value)) {
            if (array_is_list($value)) {
                $value = array_map(fn (mixed $item): mixed => json_decode($this->canonicalJson($item), true), $value);
            } else {
                ksort($value);
                foreach ($value as $key => $item) {
                    $value[$key] = json_decode($this->canonicalJson($item), true);
                }
            }
        }

        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<int,string> daftar nama entri (dinormalisasi, tanpa folder) */
    private function inspectEntries(ZipArchive $zip): array
    {
        $entries = [];
        $seen = [];

        if ($zip->numFiles > config('version.max_entries')) {
            throw new \RuntimeException('Paket memiliki terlalu banyak entry.');
        }

        $extractedBytes = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);

            // Windows entry bisa memakai backslash — normalisasi dulu.
            $name = str_replace('\\', '/', $name);

            if ($this->isPathTraversal($name)) {
                throw new \RuntimeException('Paket mengandung path traversal terlarang: '.$name);
            }

            if ($this->isForbidden($name)) {
                throw new \RuntimeException('Paket mengandung file terlarang: '.$name);
            }

            // Hanya file (bukan direktori).
            if (substr($name, -1) === '/') {
                continue;
            }

            $stat = $zip->statIndex($i);
            $uncompressedSize = (int) ($stat['size'] ?? 0);
            $extractedBytes += $uncompressedSize;
            if ($extractedBytes > config('version.max_extracted_bytes')) {
                throw new \RuntimeException('Ukuran hasil ekstraksi paket melebihi batas.');
            }

            $mode = ((int) ($stat['external_attributes'] ?? 0) >> 16) & 0xF000;
            if ($mode === 0xA000) {
                throw new \RuntimeException('Paket tidak boleh mengandung symlink.');
            }

            if (isset($seen[$name])) {
                throw new \RuntimeException('Paket mengandung entri duplikat: '.$name);
            }
            $seen[$name] = true;
            $entries[] = $name;
        }

        return $entries;
    }

    /** @param  array<int,string>  $entries  @return array<int,string> */
    private function filterAllowedFiles(array $entries): array
    {
        $files = [];

        foreach ($entries as $name) {
            // update.json adalah SATU-SATUNYA root-level file yang diizinkan dan
            // dikonsumsi sebagai manifest, bukan runtime application file.
            if ($name === 'update.json') {
                continue;
            }

            // Root-level selain update.json TIDAK diizinkan (tanpa wildcard).
            if (! str_contains($name, '/')) {
                throw new \RuntimeException('Paket berisi file di luar area aplikasi: '.$name);
            }

            $allowed = false;

            foreach (self::ALLOWED_ROOTS as $root) {
                $root = rtrim($root, '/');

                if ($name === $root || str_starts_with($name, $root.'/')) {
                    $allowed = true;
                    break;
                }
            }

            if (! $allowed) {
                throw new \RuntimeException('Paket berisi file di luar area aplikasi: '.$name);
            }

            $files[] = $name;
        }

        return $files;
    }

    private function isPathTraversal(string $name): bool
    {
        if (str_contains($name, "\0")) {
            return true;
        }

        if (str_starts_with($name, '/')) {
            return true;
        }

        if (preg_match('/^[A-Za-z]:\//', $name)) {
            return true;
        }

        $parts = explode('/', $name);

        if (in_array('..', $parts, true)) {
            return true;
        }

        return false;
    }

    /**
     * Integritas SHA-256. Jika manifest memuat peta `files` (path => sha256):
     * WAJIB semua file paket tercantum dan checksum cocok. Bila `files` tidak
     * ada, verifikasi dilewati (paket older-format tetap diterima) — kondisi ini
     * didokumentasikan, bukan diklaim sebagai verifikasi penuh.
     *
     * @param  array<int,string>  $files
     */
    private function verifyChecksums(ZipArchive $zip, array $manifest, array $files): void
    {
        $map = $manifest['files'] ?? null;
        if (! is_array($map) || $map === []) {
            throw new \RuntimeException('Manifest wajib memiliki daftar checksum files.');
        }

        $normalizedFiles = array_values($files);
        $manifestFiles = array_keys($map);
        sort($normalizedFiles);
        sort($manifestFiles);
        if ($normalizedFiles !== $manifestFiles) {
            throw new \RuntimeException('Daftar file paket tidak sama dengan daftar file pada manifest.');
        }

        foreach ($files as $name) {
            $expected = $map[$name] ?? null;

            if (! is_string($expected) || ! preg_match('/^[a-f0-9]{64}$/i', $expected)) {
                throw new \RuntimeException('File tidak tercantum di manifest: '.$name);
            }

            $index = $zip->locateName($name);

            if ($index === false) {
                throw new \RuntimeException('File di manifest tidak ditemukan di paket: '.$name);
            }

            $actual = hash('sha256', $zip->getFromIndex($index));

            if (! hash_equals($expected, $actual)) {
                throw new \RuntimeException('Checksum tidak cocok untuk: '.$name);
            }
        }
    }

    private function isForbidden(string $name): bool
    {
        foreach (self::FORBIDDEN_PATHS as $forbidden) {
            $forbidden = str_replace('\\', '/', $forbidden);

            if ($name === $forbidden || str_starts_with($name, $forbidden)) {
                return true;
            }
        }

        return false;
    }

    // ---------------------------------------------------------------- BACKUP

    /** @param  array<int,string>  $files  @return string path backup */
    private function createBackup(array $files): string
    {
        $backupRoot = $this->backupRoot();
        $backupDir = rtrim($backupRoot, '/').'/backup-'.Str::uuid();
        if (! is_dir($backupDir) && ! @mkdir($backupDir, 0755, true) && ! is_dir($backupDir)) {
            throw new \RuntimeException('Gagal membuat direktori backup.');
        }

        $index = [];
        foreach ($files as $name) {
            $this->assertSafeTarget($name);
            $source = $this->applicationRoot().'/'.$name;

            $index[$name] = is_file($source) ? hash_file('sha256', $source) : null;
            if (! is_file($source)) {
                continue;
            }

            $target = $backupDir.'/'.$name;

            if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0755, true) && ! is_dir(dirname($target))) {
                throw new \RuntimeException('Gagal membuat direktori backup.');
            }

            if (! @copy($source, $target)) {
                throw new \RuntimeException('Backup gagal untuk file: '.$name.'. Update dibatalkan.');
            }
        }

        if (file_put_contents($backupDir.'/.backup-index.json', json_encode($index, JSON_THROW_ON_ERROR), LOCK_EX) === false) {
            throw new \RuntimeException('Gagal menyimpan indeks backup.');
        }

        return $backupDir;
    }

    // --------------------------------------------------------------- EXTRACT

    private function extract(string $zipPath): string
    {
        $tempRoot = $this->tempRoot();
        $tempDir = rtrim($tempRoot, '/').'/'.Str::uuid();

        $zip = $this->openZip($zipPath);

        try {
            // Extract seluruhnya ke temp (entry sudah divalidasi di inspectEntries).
            if (! $zip->extractTo($tempDir)) {
                throw new \RuntimeException('Gagal mengekstrak paket update.');
            }
        } finally {
            $zip->close();
        }

        return $tempDir;
    }

    /** @param  array<int,string>  $files */
    private function applyFiles(string $tempDir, array $files): void
    {
        foreach ($files as $name) {
            $this->assertSafeTarget($name);
            $source = $tempDir.'/'.$name;
            $target = $this->applicationRoot().'/'.$name;

            if (! is_file($source)) {
                continue;
            }

            if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0755, true) && ! is_dir(dirname($target))) {
                throw new \RuntimeException('Gagal membuat direktori target untuk: '.$name);
            }

            $copy = config('version.filesystem_copy');
            $copied = is_callable($copy)
                ? $copy($source, $target, $name)
                : @copy($source, $target);

            if (! $copied) {
                throw new \RuntimeException('Gagal menyalin file: '.$name);
            }
        }
    }

    /** @param array<int,string> $files */
    private function restoreFiles(string $backupDir, array $files): void
    {
        $indexPath = $backupDir.'/.backup-index.json';
        $index = is_file($indexPath) ? json_decode((string) file_get_contents($indexPath), true, 512, JSON_THROW_ON_ERROR) : null;
        foreach ($files as $relative) {
            if ($index !== null && (! array_key_exists($relative, $index)
                || ($index[$relative] !== null && (! is_file($backupDir.'/'.$relative)
                    || ! hash_equals($index[$relative], hash_file('sha256', $backupDir.'/'.$relative)))))) {
                throw new \RuntimeException('Backup hilang atau berubah: '.$relative);
            }
        }
        foreach ($files as $relative) {
            $this->assertSafeTarget($relative);
            $source = $backupDir.'/'.$relative;
            $target = $this->applicationRoot().'/'.$relative;

            if (is_file($source)) {
                if (! @copy($source, $target)) {
                    throw new \RuntimeException('Rollback file gagal: '.$relative);
                }
            } elseif (is_file($target) && ! @unlink($target)) {
                throw new \RuntimeException('Rollback file baru gagal dihapus: '.$relative);
            }
        }
    }

    // -------------------------------------------------------------- ROLLBACK

    /**
     * Pulihkan file dari backup update terakhir. Hanya memulihkan FILE (mengembalikan
     * isi sebelum update); DB rollback TIDAK tersedia dan tidak dipura-pura.
     */
    public function rollback(SystemUpdate $update): void
    {
        $backupDir = $update->backup_path;

        if (! $backupDir || ! is_dir($backupDir)) {
            throw new \RuntimeException('Backup tidak ditemukan untuk update ini.');
        }

        if (($update->metadata['migrations'] ?? false) === true) {
            throw new \RuntimeException('Update migrasi membutuhkan pemulihan database terpisah.');
        }
        if ($update->id !== SystemUpdate::query()->where('status', 'success')->max('id') || isset($update->metadata['rolled_back_at'])) {
            throw new \RuntimeException('Hanya update sukses terakhir yang dapat dipulihkan satu kali.');
        }
        $lock = $this->acquireInstallLock();
        try {
            if (is_string($this->currentVersion()) && $this->normalizeApplicationVersion($this->currentVersion()) !== $this->normalizeApplicationVersion($update->version)) {
                throw new \RuntimeException('Versi berjalan tidak cocok dengan update yang akan dipulihkan.');
            }
            $files = $update->metadata['files'] ?? [];
            $this->restoreFiles($backupDir, $files);
            $this->writeReleaseState($update->metadata['release_state_before'] ?? null);
            $this->runArtisan('optimize:clear');
            $restoredCount = count($files);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }

        $log = trim((string) $update->log);
        $log = $log === '' ? '' : $log."\n";
        $log .= 'Rollback file dijalankan: '.$restoredCount.' file dipulihkan dari '.$backupDir;

        $update->update([
            'log' => mb_substr($log, 0, 2000),
            'metadata' => array_merge($update->metadata ?? [], ['rolled_back_at' => now()->toDateTimeString()]),
        ]);
    }

    // -------------------------------------------------------------- HEALTH

    /** @return array<string,mixed> */
    private function healthCheck(): array
    {
        $ok = true;

        try {
            DB::connection()->getPdo();
            $db = true;
        } catch (\Throwable $e) {
            $db = false;
            $ok = false;
        }

        return [
            'database' => $db,
            'storage_writable' => is_writable($this->storageRoot()),
            'bootstrap_writable' => is_writable($this->applicationRoot().'/bootstrap/cache'),
            'healthy' => $ok && is_writable($this->storageRoot()) && is_writable($this->applicationRoot().'/bootstrap/cache'),
        ];
    }

    // ------------------------------------------------------------- UTILITIES

    private function normalizeVersion(string $version): array
    {
        $parts = array_map('intval', explode('.', $version));
        $parts = array_pad($parts, 3, 0);

        return [$parts[0], $parts[1], $parts[2]];
    }

    /** @return array<int,int> normalisasi constraint ">=8.3", "~8.3.0", dst. */
    private function parseConstraint(string $constraint): array
    {
        $constraint = trim($constraint);
        $constraint = preg_replace('/^[<>=~^]+/', '', $constraint);

        return $this->normalizeVersion($constraint ?: '0.0.0');
    }

    private function checkPhpConstraint(string $constraint): bool
    {
        $current = $this->normalizeVersion(PHP_VERSION);

        foreach (explode('|', $constraint) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            $op = '>=';
            if (preg_match('/^(>=|<=|>|<|==|!=|\^|~)/', $part, $m)) {
                $op = $m[1];
            }

            $required = $this->parseConstraint($part);

            $cmp = version_compare(implode('.', $current), implode('.', $required));

            $pass = match ($op) {
                '>=' => $cmp >= 0,
                '>' => $cmp > 0,
                '<=' => $cmp <= 0,
                '<' => $cmp < 0,
                '==' => $cmp === 0,
                '!=' => $cmp !== 0,
                '^', '~' => $cmp >= 0 && $current[0] === $required[0],
                default => $cmp >= 0,
            };

            if ($pass) {
                return true;
            }
        }

        return false;
    }

    private function formatBytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));

        return round($bytes, $precision).' '.$units[$pow];
    }

    private function cleanupTemp(string $zipPath): void
    {
        @unlink($zipPath);

        $tempRoot = $this->tempRoot();

        foreach (glob(rtrim($tempRoot, '/').'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $this->deleteDirectory($dir);
        }
    }

    private function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = scandir($dir) ?: [];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir.'/'.$item;

            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}
