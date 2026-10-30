<?php

namespace App\Services;

use App\Models\Backup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

class RestoreService
{
    public function listAvailableBackups(): Collection
    {
        return Backup::query()
            ->where('tipe', 'database')
            ->where('status', 'completed')
            ->latest()
            ->get();
    }

    /**
     * @return array{valid: bool, message: string, metadata: array<string, mixed>, zip_sha256: string|null}
     */
    public function validateBackup(Backup $backup): array
    {
        try {
            $archivePath = $this->archivePath($backup);
            if (! File::isFile($archivePath)) {
                throw new RuntimeException('File backup tidak ditemukan.');
            }

            $zip = new ZipArchive;
            if ($zip->open($archivePath) !== true) {
                throw new RuntimeException('Arsip backup tidak dapat dibuka.');
            }

            $metadataContent = $zip->getFromName('backup.json');
            if ($metadataContent === false) {
                throw new RuntimeException('Metadata backup tidak ditemukan.');
            }

            $metadata = json_decode($metadataContent, true, 512, JSON_THROW_ON_ERROR);
            if (($metadata['format'] ?? null) !== 'devlib-database-backup-v1') {
                throw new RuntimeException('Format backup tidak didukung.');
            }

            $sqlFile = $metadata['sql_file'] ?? null;
            if (! is_string($sqlFile) || $sqlFile === '' || basename($sqlFile) !== $sqlFile || ! str_ends_with($sqlFile, '.sql')) {
                throw new RuntimeException('Nama file SQL backup tidak valid.');
            }

            $sqlContent = $zip->getFromName($sqlFile);
            if ($sqlContent === false || ! hash_equals((string) ($metadata['sql_sha256'] ?? ''), hash('sha256', $sqlContent))) {
                throw new RuntimeException('Checksum SQL backup tidak cocok.');
            }

            $entries = [];
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $entry = $zip->getNameIndex($index);
                if (is_string($entry)) {
                    $entries[] = $entry;
                }
            }
            $zip->close();

            sort($entries);
            $expectedEntries = [$sqlFile, 'backup.json'];
            sort($expectedEntries);
            if ($entries !== $expectedEntries) {
                throw new RuntimeException('Isi arsip backup tidak valid.');
            }

            return [
                'valid' => true,
                'message' => 'Backup valid dan siap dipulihkan.',
                'metadata' => $metadata,
                'zip_sha256' => hash_file('sha256', $archivePath),
            ];
        } catch (\Throwable $exception) {
            return [
                'valid' => false,
                'message' => $exception->getMessage(),
                'metadata' => [],
                'zip_sha256' => null,
            ];
        }
    }

    public function restore(Backup $backup): void
    {
        $validation = $this->validateBackup($backup);
        if (! $validation['valid']) {
            throw new RuntimeException($validation['message']);
        }

        $archivePath = $this->archivePath($backup);
        $zip = new ZipArchive;
        $zip->open($archivePath);
        $sql = $zip->getFromName($validation['metadata']['sql_file']);
        $zip->close();

        if (! is_string($sql) || $sql === '') {
            throw new RuntimeException('Isi SQL backup kosong.');
        }

        if (DB::getDriverName() !== 'mysql') {
            throw new RuntimeException('Restore database hanya didukung untuk MySQL.');
        }

        DB::unprepared($sql);
    }

    private function archivePath(Backup $backup): string
    {
        $filename = basename($backup->nama_file);
        if ($filename !== $backup->nama_file || ! preg_match('/^backup_db_[A-Za-z0-9_.-]+\.zip$/', $filename)) {
            throw new RuntimeException('Nama file backup tidak valid.');
        }

        return storage_path('app/backups/'.$filename);
    }
}
