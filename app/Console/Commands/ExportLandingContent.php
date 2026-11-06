<?php

namespace App\Console\Commands;

use App\Services\LandingContentPackage;
use Illuminate\Console\Command;
use Throwable;

class ExportLandingContent extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'landing:export-content {--output= : File ZIP tujuan} {--key= : Private key penandatangan di luar proyek} {--description= : Catatan perubahan konten}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Buat paket konten beranda bertanda tangan tanpa akun atau transaksi';

    /**
     * Execute the console command.
     */
    public function handle(LandingContentPackage $service): int
    {
        $output = (string) $this->option('output');
        $key = realpath((string) $this->option('key'));
        $root = realpath(base_path());
        $parent = $output !== '' ? realpath(dirname($output)) : false;
        if (! $parent || ! $key || ! $root || str_starts_with(strtolower($key), strtolower($root.DIRECTORY_SEPARATOR)) || $parent === $root || str_starts_with(strtolower($parent), strtolower($root.DIRECTORY_SEPARATOR))) {
            $this->error('File tujuan harus di folder yang sudah ada dan private key harus di luar proyek.');

            return self::FAILURE;
        }
        try {
            $result = $service->export($output, $key, (string) $this->option('description'));
            $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
