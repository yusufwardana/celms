<?php

namespace App\Console\Commands;

use App\Services\RuntimeAuthorizationScanner;
use Illuminate\Console\Command;

class AuditRuntimeAuthorization extends Command
{
    protected $signature = 'devlib:audit-runtime-authorization
        {--json : Tampilkan laporan JSON}
        {--output= : Simpan laporan JSON ke file baru}
        {--force : Izinkan menimpa file laporan}';

    protected $description = 'Audit read-only referensi authorization role legacy';

    public function handle(RuntimeAuthorizationScanner $scanner): int
    {
        $report = $scanner->scan(base_path());
        $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        if ($output = $this->option('output')) {
            if (is_file($output) && ! $this->option('force')) {
                $this->error('File output sudah ada. Gunakan --force untuk menimpanya.');

                return self::FAILURE;
            }
            if (! is_dir(dirname($output))) {
                mkdir(dirname($output), 0750, true);
            }
            file_put_contents($output, $json.PHP_EOL, LOCK_EX);
        }

        $this->option('json') ? $this->line($json) : $this->table(
            ['Metric', 'Value'],
            collect($report['summary'])->map(fn (int $value, string $key): array => [$key, $value])->all()
        );

        return $report['summary']['authorization_legacy'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
