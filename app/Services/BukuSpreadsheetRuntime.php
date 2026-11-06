<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class BukuSpreadsheetRuntime
{
    public function run(callable $operation): mixed
    {
        $originalMemory = (string) ini_get('memory_limit');
        $originalTimeout = (int) ini_get('max_execution_time');
        $requestedMemory = (string) config('catalog.spreadsheet_memory_limit', '512M');
        $requestedTimeout = (int) config('catalog.spreadsheet_timeout', 600);
        $memoryChanged = false;
        $timeoutChanged = false;
        try {
            if ($this->bytes($originalMemory) < $this->bytes($requestedMemory)) {
                if (@ini_set('memory_limit', $requestedMemory) === false) {
                    throw ValidationException::withMessages(['file' => 'Batas memori server belum cukup untuk koleksi besar. Sesuaikan memory_limit PHP.']);
                }
                $memoryChanged = true;
            }
            if ($originalTimeout > 0 && $originalTimeout < $requestedTimeout) {
                $timeoutChanged = set_time_limit($requestedTimeout);
                if (! $timeoutChanged) {
                    throw ValidationException::withMessages(['file' => 'Server tidak dapat menyesuaikan batas waktu spreadsheet.']);
                }
            }

            return $operation();
        } finally {
            if ($timeoutChanged) {
                set_time_limit($originalTimeout);
            }
            if ($memoryChanged) {
                gc_collect_cycles();
                gc_mem_caches();
                if (memory_get_usage(true) < $this->bytes($originalMemory)) {
                    ini_set('memory_limit', $originalMemory);
                }
            }
        }
    }

    private function bytes(string $value): int
    {
        if ($value === '-1') {
            return PHP_INT_MAX;
        }
        if (! preg_match('/^(\d+)([KMG]?)$/i', trim($value), $matches)) {
            throw ValidationException::withMessages(['file' => 'Konfigurasi batas memori spreadsheet tidak valid.']);
        }

        return (int) $matches[1] * 1024 ** (match (strtoupper($matches[2])) {
            'K' => 1, 'M' => 2, 'G' => 3, default => 0,
        });
    }
}
