<?php

namespace App\Services;

use Illuminate\Http\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class BukuImportAssets
{
    public function unpack(string $path, string $directory): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['archive' => 'ZIP tidak dapat dibaca.']);
        }
        $assets = [];
        $total = 0;
        try {
            if ($zip->numFiles > 2000) {
                $this->invalid('Maksimal 2000 entri ZIP.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = $stat['name'];
                if (preg_match('~(^/|\\\\|:|[\x00-\x1F]|(^|/)\.{1,2}(/|$))~', $name)) {
                    $this->invalid('Path ZIP tidak aman: '.$name);
                }
                $zip->getExternalAttributesIndex($i, $system, $attributes);
                if (($attributes >> 16 & 0170000) === 0120000) {
                    $this->invalid('Symlink tidak diizinkan.');
                }
                if (str_ends_with($name, '/')) {
                    continue;
                }
                $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                $limit = $extension === 'pdf' ? 15 * 1024 * 1024 : 2 * 1024 * 1024;
                $total += $stat['size'];
                if (! in_array($extension, ['jpg', 'jpeg', 'png', 'pdf'], true) || $stat['size'] > $limit || $total > 100 * 1024 * 1024 || isset($assets[$name])) {
                    $this->invalid('ZIP berisi tipe/ukuran tidak valid, path duplikat, atau total melebihi 100 MB.');
                }
                $content = $zip->getFromIndex($i, $limit + 1);
                if ($content === false || strlen($content) !== $stat['size']) {
                    $this->invalid('Entri ZIP tidak dapat dibaca.');
                }
                $target = $directory.'/assets/'.Str::uuid().'.'.$extension;
                if (! Storage::disk('local')->put($target, $content)) {
                    $this->invalid('Gagal menyimpan lampiran sementara.');
                }
                $file = new File(Storage::disk('local')->path($target));
                Validator::make(['archive' => $file], ['archive' => $extension === 'pdf' ? 'file|mimes:pdf|max:15360' : 'image|mimes:jpg,jpeg,png|max:2048'])->validate();
                $assets[$name] = $target;
            }

            return $assets;
        } finally {
            $zip->close();
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['archive' => $message]);
    }
}
