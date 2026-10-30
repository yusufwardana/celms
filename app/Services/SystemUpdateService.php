<?php

namespace App\Services;

use App\Models\SystemUpdate;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * SystemUpdateService
 *
 * Bertanggung jawab atas seluruh logic penerimaan & pemasangan paket update
 * ZIP. Controller hanya melakukan orchestration/request handling.
 *
 * Paket update wajib memiliki signature Ed25519/SHA-256/RSA yang diverifikasi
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
        'composer.json', 'composer.lock', 'public/storage/',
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

            if (count($files) === 0) {
                throw new \RuntimeException('Paket update tidak mengandung file aplikasi yang valid.');
            }

            return [
                'manifest' => $manifest,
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
    public function install(User $user, string $zipPath): SystemUpdate
    {
        $lock = Cache::lock(self::LOCK_KEY, self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw new \RuntimeException('Update sedang diproses oleh administrator lain.');
        }

        $update = null;
        $maintenance = false;
        $backupPath = null;
        $previewFiles = [];
        $migrationStarted = false;
        $maintenanceOwned = false;
        $fileRollbackSucceeded = false;

        try {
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
                'package_name' => basename($zipPath),
                'status' => 'installing',
                'installed_by' => $user->id,
                'installed_at' => now(),
                'metadata' => ['current_version' => $this->currentVersion()],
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
                'metadata' => array_merge($update->metadata ?? [], ['files' => $previewFiles, 'health' => $this->healthCheck()]),
            ]);

            return $update->fresh();
        } catch (\Throwable $e) {
            if ($update) {
                $log = mb_substr($e->getMessage(), 0, 2000);

                if (! empty($migrationStarted)) {
                    $log .= ' | Beberapa file mungkin sudah diterapkan. DB rollback BELUM tersedia — '
                        .'pulihkan manual dari backup: '.($update->backup_path ?? 'n/a');
                }

                $rollbackLog = '';
                if (is_string($backupPath) && is_dir($backupPath)) {
                    try {
                        $this->restoreFiles($backupPath, $previewFiles);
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
            $lock->release();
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
        $backupDir = rtrim($backupRoot, '/').'/backup-'.date('Y-m-d').'-v'.$this->currentVersion();

        foreach ($files as $name) {
            $source = $this->applicationRoot().'/'.$name;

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
        foreach ($files as $relative) {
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

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($backupDir, \FilesystemIterator::SKIP_DOTS)
        );

        $restored = 0;

        $restoredFiles = [];
        $restoredCount = 0;
        foreach ($iterator as $file) {
            if ($file->isDir()) {
                continue;
            }

            $relative = ltrim(substr($file->getPathname(), strlen(rtrim($backupDir, '/\\')) + 1), '/\\');

            if ($relative === '' || $this->isPathTraversal($relative) || $this->isForbidden($relative)) {
                throw new \RuntimeException('Backup berisi path tidak aman: '.$relative);
            }

            $target = $this->applicationRoot().'/'.$relative;

            if (! is_dir(dirname($target)) && ! @mkdir(dirname($target), 0755, true) && ! is_dir(dirname($target))) {
                throw new \RuntimeException('Gagal menyiapkan direktori rollback untuk: '.$relative);
            }

            if (! @copy($file->getPathname(), $target)) {
                throw new \RuntimeException('Rollback gagal untuk: '.$relative);
            }

            $restoredCount++;
            $restoredFiles[] = $relative;
        }

        foreach (($update->metadata['files'] ?? []) as $relative) {
            if (! in_array($relative, $restoredFiles, true)) {
                $target = $this->applicationRoot().'/'.$relative;
                if (is_file($target) && ! @unlink($target)) {
                    throw new \RuntimeException('Rollback file baru gagal dihapus: '.$relative);
                }
            }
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
            'healthy' => $ok,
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
