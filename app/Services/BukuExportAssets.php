<?php

namespace App\Services;

use App\Exports\BukuExport;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class BukuExportAssets
{
    public function create(array $filters = []): string
    {
        $path = tempnam(sys_get_temp_dir(), 'celms-cover-');
        $zip = new ZipArchive;
        if ($path === false || $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw ValidationException::withMessages(['export' => 'Tidak dapat menyiapkan ZIP lampiran.']);
        }
        $total = 0;
        $added = [];
        $open = true;
        try {
            $zip->addEmptyDir('covers');
            foreach ((new BukuExport($filters))->query()->lazyById(100) as $book) {
                foreach (['cover_image', 'file_digital'] as $field) {
                    if (! $book->$field) {
                        continue;
                    }
                    $name = preg_replace('#^public/#', '', ltrim($book->$field, '/'));
                    if (isset($added[$name])) {
                        continue;
                    }
                    if (preg_match('~(^/|\\\\|:|(^|/)\.{1,2}(/|$)|[\x00-\x1F])~', $name)
                        || ! in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'pdf'], true)
                        || ! Storage::disk('public')->exists($name)) {
                        throw ValidationException::withMessages(['export' => 'Lampiran tidak tersedia atau path tidak valid untuk buku: '.$book->judul]);
                    }
                    $size = Storage::disk('public')->size($name);
                    $limit = $field === 'cover_image' ? 2 * 1024 * 1024 : 15 * 1024 * 1024;
                    $total += $size;
                    if ($size > $limit || $total > 100 * 1024 * 1024 || count($added) >= 1999) {
                        throw ValidationException::withMessages(['export' => 'Lampiran melebihi batas impor. Ekspor per kategori atau rak.']);
                    }
                    if (! $zip->addFile(Storage::disk('public')->path($name), $name)) {
                        throw ValidationException::withMessages(['export' => 'Lampiran tidak dapat dibaca: '.$name]);
                    }
                    $added[$name] = true;
                }
            }
            if (! $zip->close()) {
                throw ValidationException::withMessages(['export' => 'Gagal menyelesaikan ZIP lampiran.']);
            }
            $open = false;
            if (filesize($path) > 50 * 1024 * 1024) {
                throw ValidationException::withMessages(['export' => 'ZIP melebihi 50 MB. Ekspor per kategori atau rak.']);
            }

            return $path;
        } catch (\Throwable $exception) {
            if ($open) {
                @$zip->close();
            }
            @unlink($path);
            throw $exception;
        }
    }
}
