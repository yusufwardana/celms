<?php

namespace App\Services;

use App\Models\Buku;
use App\Models\Eksemplar;
use App\Models\Kategori;
use App\Models\RakLokasi;
use Illuminate\Http\File;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Throwable;

class BukuImportService
{
    public const MAX_COPIES = 20000;

    public const HEADERS = ['judul', 'pengarang', 'penerbit', 'isbn', 'tahun_terbit', 'bahasa', 'deskripsi', 'edisi', 'halaman', 'kode_ddc', 'kode_rak', 'is_digital', 'cover_image', 'file_digital', 'jumlah_eksemplar', 'barcode_eksemplar', 'tanggal_pengadaan', 'asal_pengadaan', 'harga', 'kondisi'];

    public function preview(string $path, array $assets = []): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $workbook = $reader->load($path);
        try {
            $sheet = $workbook->getSheet(0);
            if ($sheet->getHighestDataRow() > 1001 || Coordinate::columnIndexFromString($sheet->getHighestDataColumn()) > 26) {
                throw ValidationException::withMessages(['file' => 'Maksimal 1000 baris dan 26 kolom.']);
            }
            $values = $sheet->toArray(null, false, false, false);
            $headers = array_map(fn ($value) => strtolower(trim((string) $value)), array_shift($values));
            if (! in_array('judul', $headers, true) || count($headers) !== count(array_unique($headers))) {
                throw ValidationException::withMessages(['file' => 'Header judul wajib ada dan header tidak boleh duplikat.']);
            }

            return $this->validateRows(array_map(fn (array $row) => array_combine($headers, $row), $values), $assets);
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    public function validateRows(array $rows, array $assets = []): array
    {
        $errors = [];
        $normalized = [];
        $seen = ['isbn' => [], 'barcode' => []];
        foreach ($rows as $index => $row) {
            $row = array_map(fn ($value) => is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null, Arr::only($row, self::HEADERS));
            if (! array_filter($row, fn ($value) => $value !== null)) {
                continue;
            }
            $row = array_replace([
                'pengarang' => '-', 'penerbit' => '-', 'tahun_terbit' => now()->year, 'bahasa' => 'Indonesia',
                'jumlah_eksemplar' => 0, 'is_digital' => 0, 'kondisi' => 'baik',
                'tanggal_pengadaan' => now()->toDateString(), 'asal_pengadaan' => 'Tidak diketahui',
            ], array_filter($row, fn ($value) => $value !== null));
            $validator = Validator::make($row, [
                'judul' => 'required|string|max:255', 'pengarang' => 'required|string|max:255',
                'penerbit' => 'required|string|max:150', 'isbn' => ['nullable', 'max:20', Rule::unique('buku', 'isbn')],
                'tahun_terbit' => 'required|integer|between:1901,2155', 'bahasa' => 'required|max:50',
                'edisi' => 'nullable|max:50', 'halaman' => 'nullable|integer|min:1|max:2147483647',
                'jumlah_eksemplar' => 'required|integer|between:0,1000', 'is_digital' => 'required|boolean',
                'tanggal_pengadaan' => 'required|date_format:Y-m-d', 'asal_pengadaan' => 'required|max:100',
                'harga' => 'nullable|numeric|between:0,9999999999.99|decimal:0,2',
                'kondisi' => 'required|in:baik,rusak_ringan,rusak_berat,hilang',
            ]);
            foreach ($validator->errors()->all() as $error) {
                $errors[] = 'Baris '.($index + 2).': '.$error;
            }
            if (! empty($row['isbn'])) {
                $this->checkDuplicate($row['isbn'], 'isbn', $seen, $errors, $index);
            }
            $row = $this->resolveRelations($row, $errors, $index);
            $row['barcodes'] = $this->split($row['barcode_eksemplar'] ?? '');
            if ($row['barcodes'] && count($row['barcodes']) !== (int) $row['jumlah_eksemplar']) {
                $errors[] = 'Baris '.($index + 2).': jumlah barcode harus sama dengan jumlah_eksemplar.';
            }
            foreach ($row['barcodes'] as $barcode) {
                $this->checkDuplicate($barcode, 'barcode', $seen, $errors, $index);
                if (strlen($barcode) > 50 || ! preg_match('/^[\x20-\x7E]+$/D', $barcode) || Eksemplar::withTrashed()->where('nomor_barcode', $barcode)->exists()) {
                    $errors[] = 'Baris '.($index + 2).': barcode tidak valid atau sudah terdaftar: '.$barcode;
                }
            }
            foreach (['cover_image', 'file_digital'] as $field) {
                if (! empty($row[$field])) {
                    if (! isset($assets[$row[$field]])) {
                        $errors[] = 'Baris '.($index + 2).': '.$field.' tidak ditemukan dalam ZIP.';
                    } else {
                        $file = new File(Storage::disk('local')->path($assets[$row[$field]]));
                        $rules = $field === 'cover_image' ? 'required|image|mimes:jpg,jpeg,png|max:2048' : 'required|file|mimes:pdf|max:15360';
                        foreach (Validator::make([$field => $file], [$field => $rules])->errors()->all() as $error) {
                            $errors[] = 'Baris '.($index + 2).': '.$error;
                        }
                    }
                }
            }
            if (! empty($row['file_digital']) && ! (bool) $row['is_digital']) {
                $errors[] = 'Baris '.($index + 2).': file_digital memerlukan is_digital=1.';
            }
            $normalized[] = $row;
        }
        if (! $normalized || count($normalized) > 1000 || array_sum(array_map(fn ($row) => (int) $row['jumlah_eksemplar'], $normalized)) > self::MAX_COPIES) {
            $errors[] = 'Import harus berisi 1–1000 judul dan maksimal '.self::MAX_COPIES.' eksemplar.';
        }

        return ['rows' => $normalized, 'errors' => $errors];
    }

    private function resolveRelations(array $row, array &$errors, int $index): array
    {
        $row['kategori_ids'] = [];
        foreach ($this->split($row['kode_ddc'] ?? '') as $code) {
            $matches = Kategori::where('kode_ddc', $code)->get();
            if ($matches->count() !== 1) {
                $errors[] = 'Baris '.($index + 2).': kode_ddc tidak ditemukan atau ambigu: '.$code;
            } else {
                $row['kategori_ids'][] = $matches->first()->id;
            }
        }
        $row['kategori_ids'] = array_unique($row['kategori_ids']);
        $row['rak_lokasi_id'] = null;
        if (! empty($row['kode_rak'])) {
            $matches = RakLokasi::where('kode_rak', $row['kode_rak'])->get();
            if ($matches->count() !== 1) {
                $errors[] = 'Baris '.($index + 2).': kode_rak tidak ditemukan atau ambigu.';
            } else {
                $row['rak_lokasi_id'] = $matches->first()->id;
            }
        }

        return $row;
    }

    private function split(string $value): array
    {
        return $value === '' ? [] : array_map('trim', explode(';', $value));
    }

    private function checkDuplicate(string $value, string $field, array &$seen, array &$errors, int $index): void
    {
        $key = Str::lower($value);
        if (isset($seen[$field][$key])) {
            $errors[] = 'Baris '.($index + 2).': '.$field.' duplikat dalam spreadsheet.';
        }
        $seen[$field][$key] = true;
    }

    public function import(array $rows, array $assets = []): array
    {
        $createdFiles = [];
        try {
            return DB::transaction(function () use ($rows, $assets, &$createdFiles) {
                $preview = $this->validateRows($rows, $assets);
                if ($preview['errors']) {
                    throw ValidationException::withMessages(['file' => $preview['errors']]);
                }
                $copies = 0;
                foreach ($preview['rows'] as $row) {
                    $data = Arr::only($row, ['judul', 'pengarang', 'penerbit', 'isbn', 'tahun_terbit', 'bahasa', 'deskripsi', 'edisi', 'halaman', 'rak_lokasi_id', 'is_digital']);
                    foreach (['cover_image' => 'covers', 'file_digital' => 'ebooks'] as $field => $directory) {
                        if (! empty($row[$field])) {
                            $source = $assets[$row[$field]];
                            $file = new File(Storage::disk('local')->path($source));
                            $rules = $field === 'cover_image' ? 'required|image|mimes:jpg,jpeg,png|max:2048' : 'required|file|mimes:pdf|max:15360';
                            Validator::make([$field => $file], [$field => $rules])->validate();
                            $target = $directory.'/'.Str::uuid().'.'.$file->extension();
                            $createdFiles[] = $target;
                            if (! Storage::disk('public')->put($target, $file->getContent())) {
                                throw new RuntimeException('Gagal menyimpan lampiran import.');
                            }
                            $data[$field] = $target;
                        }
                    }
                    $buku = Buku::create($data);
                    $buku->kategori()->sync($row['kategori_ids']);
                    for ($i = 0; $i < (int) $row['jumlah_eksemplar']; $i++) {
                        $barcode = $row['barcodes'][$i] ?? 'EKS-'.Str::upper((string) Str::ulid());
                        $buku->eksemplar()->create(array_merge(Arr::only($row, ['tanggal_pengadaan', 'asal_pengadaan', 'harga', 'kondisi']), ['nomor_barcode' => $barcode, 'status_sirkulasi' => 'tersedia']));
                        $copies++;
                    }
                }

                return ['books' => count($preview['rows']), 'copies' => $copies];
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($createdFiles);
            throw $exception;
        }
    }
}
