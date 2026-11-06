<?php

namespace App\Services;

use App\Models\Backup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use ZipArchive;

class BackupService
{
    protected $backupDir;

    public function __construct()
    {
        $this->backupDir = config('backup.path', storage_path('app/backups'));
        if (! File::exists($this->backupDir)) {
            File::makeDirectory($this->backupDir, 0755, true);
        }
    }

    public function backupDatabase()
    {
        $filename = 'backup_db_'.date('Ymd_His').'.sql';
        $path = $this->backupDir.'/'.$filename;

        // Native PDO Backup implementation (simplified for cPanel compatibility)
        $tables = DB::select('SHOW TABLES');
        $dbName = (string) config('database.connections.mysql.database', env('DB_DATABASE'));

        $sql = "-- Database Backup\n-- Date: ".date('Y-m-d H:i:s')."\n\nSET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach ($tables as $table) {
            $tableName = array_values(get_object_vars($table))[0] ?? null;
            if (! is_string($tableName) || $tableName === '') {
                throw new \RuntimeException('Nama tabel backup tidak valid.');
            }
            $sql .= "DROP TABLE IF EXISTS `$tableName`;\n";
            $createTable = DB::select("SHOW CREATE TABLE `$tableName`")[0]->{'Create Table'};
            $sql .= $createTable.";\n\n";

            $rows = DB::table($tableName)->get();
            foreach ($rows as $row) {
                $values = array_map(function ($value) {
                    if (is_null($value)) {
                        return 'NULL';
                    }

                    return "'".addslashes($value)."'";
                }, (array) $row);
                $sql .= "INSERT INTO `$tableName` VALUES (".implode(',', $values).");\n";
            }
            $sql .= "\n\n";
        }

        $sql .= "\nSET FOREIGN_KEY_CHECKS=1;\n";
        if (File::put($path, $sql) !== strlen($sql)) {
            throw new \RuntimeException('SQL backup tidak dapat disimpan sepenuhnya.');
        }

        $sqlHash = hash_file('sha256', $path);
        $metadata = json_encode([
            'format' => 'devlib-database-backup-v1',
            'database' => $dbName,
            'created_at' => now()->toIso8601String(),
            'app_version' => config('version.app'),
            'sql_file' => $filename,
            'sql_sha256' => $sqlHash,
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);

        // Zip the SQL and verifiable metadata.
        $zipFile = str_replace('.sql', '.zip', $path);
        $zip = new ZipArchive;
        if ($zip->open($zipFile, ZipArchive::CREATE) === true) {
            if (! $zip->addFile($path, $filename) || ! $zip->addFromString('backup.json', $metadata)) {
                $zip->close();
                throw new \RuntimeException('Isi ZIP backup tidak dapat ditulis.');
            }
            if (! $zip->close()) {
                throw new \RuntimeException('ZIP backup tidak dapat diselesaikan.');
            }
            File::delete($path); // Delete raw SQL

            return [
                'path' => $zipFile,
                'name' => basename($zipFile),
                'size_mb' => round(filesize($zipFile) / 1024 / 1024, 2),
                'database' => $dbName,
                'sha256' => hash_file('sha256', $zipFile),
                'metadata' => json_decode($metadata, true, 512, JSON_THROW_ON_ERROR),
            ];
        }

        throw new \Exception('Gagal membuat ZIP Database Backup');
    }

    public function backupStorage()
    {
        $filename = 'backup_storage_'.date('Ymd_His').'.zip';
        $path = $this->backupDir.'/'.$filename;

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
            $storagePath = storage_path('app');
            // Menghindari rekursi backup dirinya sendiri
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($storagePath), \RecursiveIteratorIterator::LEAVES_ONLY);

            foreach ($files as $name => $file) {
                if (! $file->isDir() && strpos($file->getRealPath(), 'backups') === false) {
                    $filePath = $file->getRealPath();
                    $relativePath = substr($filePath, strlen($storagePath) + 1);
                    $zip->addFile($filePath, $relativePath);
                }
            }
            $zip->close();

            return [
                'path' => $path,
                'name' => $filename,
                'size_mb' => round(filesize($path) / 1024 / 1024, 2),
            ];
        }
        throw new \Exception('Gagal membuat ZIP Storage Backup');
    }
}
