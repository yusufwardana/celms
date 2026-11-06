<?php

namespace App\Services;

use App\Models\Buku;
use App\Models\Eksemplar;
use App\Models\Kategori;
use App\Models\RakLokasi;
use Illuminate\Http\File;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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

    public const HEADERS = ['judul', 'pengarang', 'penerbit', 'isbn', 'tahun_terbit', 'bahasa', 'deskripsi', 'edisi', 'halaman', 'kode_ddc', 'kode_rak', 'is_digital', 'cover_image', 'file_digital', 'jumlah_eksemplar', 'barcode_eksemplar', 'tanggal_pengadaan', 'asal_pengadaan', 'harga', 'kondisi', 'kode_koleksi'];

    public const COPY_HEADERS = ['kode_koleksi', 'nomor_barcode', 'tanggal_pengadaan', 'asal_pengadaan', 'harga', 'kondisi', 'status_sirkulasi'];

    private const BOOK_FIELDS = ['kode_koleksi', 'judul', 'pengarang', 'penerbit', 'isbn', 'tahun_terbit', 'bahasa', 'deskripsi', 'edisi', 'halaman', 'is_digital', 'rak_lokasi_id'];

    public function __construct(private readonly BukuSpreadsheetRuntime $runtime) {}

    public function preview(string $path, array $assets = []): array
    {
        return $this->runtime->run(fn (): array => $this->readWorkbook($path, $assets));
    }

    private function readWorkbook(string $path, array $assets): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(true);
        $workbook = $reader->load($path);
        try {
            $sheet = $workbook->getSheetByName('buku') ?? $workbook->getSheet(0);
            if ($sheet->getHighestDataRow() > 1001 || Coordinate::columnIndexFromString($sheet->getHighestDataColumn()) > 26) {
                throw ValidationException::withMessages(['file' => 'Maksimal 1000 baris dan 26 kolom buku.']);
            }
            $values = $sheet->toArray(null, false, false, false);
            $headers = array_map(fn ($value) => strtolower(trim((string) $value)), array_shift($values));
            if (! in_array('judul', $headers, true) || count($headers) !== count(array_unique($headers))) {
                throw ValidationException::withMessages(['file' => 'Header judul wajib ada dan header tidak boleh duplikat.']);
            }
            $rows = array_map(fn (array $row) => array_combine($headers, $row), $values);
            $copySheet = $workbook->getSheetByName('eksemplar');
            if ($copySheet !== null) {
                if ($copySheet->getHighestDataRow() > self::MAX_COPIES + 1 || Coordinate::columnIndexFromString($copySheet->getHighestDataColumn()) > count(self::COPY_HEADERS)) {
                    throw ValidationException::withMessages(['file' => 'Lembar eksemplar melebihi batas 20000 baris atau kolom tidak valid.']);
                }
                $copyValues = $copySheet->toArray(null, false, false, false);
                $copyHeaders = array_map(fn ($value) => strtolower(trim((string) $value)), array_shift($copyValues));
                if ($copyHeaders !== self::COPY_HEADERS) {
                    throw ValidationException::withMessages(['file' => 'Header lembar eksemplar tidak sesuai format ekspor.']);
                }
                $byCode = [];
                foreach ($copyValues as $values) {
                    if (! array_filter($values, fn ($value) => $value !== null && $value !== '')) {
                        continue;
                    }
                    $copy = array_combine($copyHeaders, $values);
                    $byCode[strtolower(trim((string) $copy['kode_koleksi']))][] = $copy;
                }
                $codes = [];
                foreach ($rows as &$row) {
                    $code = strtolower(trim((string) ($row['kode_koleksi'] ?? '')));
                    if ($code === '' && ! empty($row['judul'])) {
                        throw ValidationException::withMessages(['file' => 'Workbook dengan lembar eksemplar wajib memiliki kode_koleksi pada setiap buku.']);
                    }
                    $codes[] = $code;
                    $row['copies'] = $byCode[$code] ?? [];
                    $row['copy_sheet'] = true;
                }
                unset($row);
                if (array_diff(array_keys($byCode), $codes)) {
                    throw ValidationException::withMessages(['file' => 'Ada eksemplar yang kode_koleksinya tidak tercantum di lembar buku.']);
                }
            }

            return $this->validateRows($rows, $assets);
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    public function validateRows(array $rows, array $assets = []): array
    {
        $errors = [];
        $warnings = [];
        $normalized = [];
        $identityRows = [];
        $seen = ['isbn' => [], 'barcode' => [], 'identitas' => [], 'kode_koleksi' => []];
        $books = Buku::with('kategori')->get();
        $owners = Eksemplar::withTrashed()->get()->keyBy(fn ($copy) => Str::lower($copy->nomor_barcode));
        foreach ($rows as $index => $source) {
            $row = $this->normalizeScalars(Arr::only($source, self::HEADERS));
            if (! array_filter($row, fn ($value) => $value !== null)) {
                continue;
            }
            $existing = ! empty($row['kode_koleksi']) ? Buku::withTrashed()->where('kode_koleksi', $row['kode_koleksi'])->first() : null;
            if ($existing?->trashed()) {
                $errors[] = 'Baris '.($index + 2).': kode_koleksi berada di arsip. Pulihkan melalui admin terlebih dahulu.';
            }
            $defaults = array_fill_keys(['pengarang', 'penerbit', 'tahun_terbit', 'isbn', 'edisi', 'halaman', 'deskripsi', 'kode_koleksi'], null);
            $defaults += ['bahasa' => 'Indonesia', 'jumlah_eksemplar' => 0, 'is_digital' => 0, 'kondisi' => 'baik', 'tanggal_pengadaan' => now()->toDateString(), 'asal_pengadaan' => 'Tidak diketahui'];
            $row = array_replace($defaults, $existing?->only(self::BOOK_FIELDS) ?? [], $row);
            foreach (['pengarang', 'penerbit', 'tahun_terbit'] as $field) {
                if (($row[$field] ?? null) === '-') {
                    $row[$field] = null;
                }
            }
            $row['judul'] = preg_replace('/\s+/u', ' ', trim((string) ($row['judul'] ?? '')));
            foreach (['jumlah_eksemplar' => 0, 'is_digital' => 0, 'kondisi' => 'baik', 'tanggal_pengadaan' => now()->toDateString(), 'asal_pengadaan' => 'Tidak diketahui', 'bahasa' => 'Indonesia'] as $field => $default) {
                $row[$field] ??= $default;
            }
            $isbnRule = Rule::unique('buku', 'isbn');
            if ($existing !== null && ! $existing->trashed()) {
                $isbnRule->ignore($existing);
            }
            $validator = Validator::make($row, [
                'kode_koleksi' => 'nullable|uuid', 'judul' => 'required|string|max:255',
                'pengarang' => 'nullable|string|max:255', 'penerbit' => 'nullable|string|max:150',
                'isbn' => ['nullable', 'string', 'max:20', $isbnRule],
                'tahun_terbit' => 'nullable|integer|between:1901,2155', 'bahasa' => 'required|string|max:50',
                'deskripsi' => 'nullable|string', 'edisi' => 'nullable|string|max:50', 'halaman' => 'nullable|integer|min:1|max:2147483647',
                'jumlah_eksemplar' => 'required|integer|between:0,1000', 'is_digital' => 'required|boolean',
                'tanggal_pengadaan' => 'required|date_format:Y-m-d', 'asal_pengadaan' => 'required|string|max:100',
                'harga' => 'nullable|numeric|between:0,9999999999.99|decimal:0,2', 'kondisi' => 'required|in:baik,rusak_ringan,rusak_berat,hilang',
            ]);
            foreach ($validator->errors()->all() as $error) {
                $errors[] = 'Baris '.($index + 2).': '.$error;
            }
            foreach (['isbn', 'kode_koleksi'] as $field) {
                if (! empty($row[$field])) {
                    $this->checkDuplicate($row[$field], $field, $seen, $errors, $index);
                }
            }
            if (empty($row['isbn'])) {
                $identity = $this->identity($row);
                $this->checkDuplicate($identity, 'identitas', $seen, $errors, $index);
                foreach ($identityRows as $previous) {
                    if ($this->ambiguousIdentity($previous, $row)) {
                        $errors[] = 'Baris '.($index + 2).': judul yang sama memiliki metadata belum lengkap dalam spreadsheet. Tinjau identitas atau edisinya terlebih dahulu.';
                        break;
                    }
                }
                $identityRows[] = $row;
                if ($books->contains(fn (Buku $book) => $book->id !== $existing?->id && ($this->identity($book->toArray()) === $identity || $this->ambiguousTitle($book, $row)))) {
                    $errors[] = 'Baris '.($index + 2).': identitas buku sudah terdaftar. Gunakan kode_koleksi dari hasil ekspor untuk memperbarui.';
                }
            }
            $row = $this->resolveRelations($row, $errors, $index, $existing);
            $barcodes = $this->split($row['barcode_eksemplar'] ?? '');
            $copies = $source['copies'] ?? null;
            $hasCopySheet = $source['copy_sheet'] ?? ($copies !== null);
            $row['copy_sheet'] = $hasCopySheet;
            if ($copies === null) {
                if ($barcodes && count($barcodes) !== (int) $row['jumlah_eksemplar']) {
                    $errors[] = 'Baris '.($index + 2).': jumlah barcode harus sama dengan jumlah_eksemplar.';
                }
                if ($existing && (int) $row['jumlah_eksemplar'] > 0 && count($barcodes) !== (int) $row['jumlah_eksemplar']) {
                    $errors[] = 'Baris '.($index + 2).': pembaruan stok wajib memakai barcode atau lembar eksemplar dari ekspor.';
                }
                $copies = [];
                for ($i = 0; $i < min(max((int) $row['jumlah_eksemplar'], 0), 1000); $i++) {
                    $copies[] = Arr::only($row, ['tanggal_pengadaan', 'asal_pengadaan', 'harga', 'kondisi']) + ['nomor_barcode' => $barcodes[$i] ?? null, 'status_sirkulasi' => 'tersedia'];
                }
            }
            if (! is_array($copies) || count($copies) !== (int) $row['jumlah_eksemplar']) {
                $errors[] = 'Baris '.($index + 2).': rincian eksemplar tidak cocok dengan jumlah_eksemplar.';
                $copies = [];
            }
            $row['copies'] = [];
            foreach ($copies as $copySource) {
                $copy = $this->normalizeScalars(Arr::only((array) $copySource, array_slice(self::COPY_HEADERS, 1)));
                $copy += ['nomor_barcode' => null, 'harga' => null];
                $validation = Validator::make($copy, [
                    'nomor_barcode' => ($hasCopySheet || $existing !== null ? 'required' : 'nullable').'|string|max:50|regex:/^[\x20-\x7E]+$/D',
                    'tanggal_pengadaan' => 'required|date_format:Y-m-d', 'asal_pengadaan' => 'required|string|max:100',
                    'harga' => 'nullable|numeric|between:0,9999999999.99|decimal:0,2',
                    'kondisi' => 'required|in:baik,rusak_ringan,rusak_berat,hilang', 'status_sirkulasi' => 'required|in:tersedia,dipinjam,weeding',
                ]);
                foreach ($validation->errors()->all() as $error) {
                    $errors[] = 'Baris '.($index + 2).', eksemplar: '.$error;
                }
                $owner = $copy['nomor_barcode'] ? $owners->get(Str::lower($copy['nomor_barcode'])) : null;
                if ($copy['nomor_barcode']) {
                    $this->checkDuplicate($copy['nomor_barcode'], 'barcode', $seen, $errors, $index);
                    if ($owner && ($owner->deleted_at !== null || $owner->buku_id !== $existing?->id)) {
                        $errors[] = 'Baris '.($index + 2).': barcode sudah terdaftar pada buku lain atau arsip: '.$copy['nomor_barcode'];
                    }
                }
                if ($owner === null && ($copy['status_sirkulasi'] ?? null) === 'dipinjam') {
                    $errors[] = 'Baris '.($index + 2).': eksemplar sedang dipinjam tidak dapat dipindahkan tanpa transaksi.';
                }
                if ($owner && $hasCopySheet && $owner->status_sirkulasi === 'dipinjam' && $this->copyHasChanges($owner, $copy)) {
                    $errors[] = 'Baris '.($index + 2).': rincian eksemplar yang sedang dipinjam harus diselesaikan terlebih dahulu: '.$copy['nomor_barcode'];
                }
                $row['copies'][] = $copy;
            }
            $row['barcodes'] = array_column($row['copies'], 'nomor_barcode');
            foreach (['cover_image', 'file_digital'] as $field) {
                if (! empty($row[$field])) {
                    if (isset($assets[$row[$field]])) {
                        $this->validateAsset($assets[$row[$field]], $field);
                    } elseif (! $existing || $this->assetPath($existing->$field) !== $row[$field] || ! Storage::disk('public')->exists($row[$field])) {
                        $errors[] = 'Baris '.($index + 2).': '.$field.' tidak ditemukan dalam ZIP.';
                    }
                }
            }
            if (! empty($row['file_digital']) && ! (bool) $row['is_digital']) {
                $errors[] = 'Baris '.($index + 2).': file_digital memerlukan is_digital=1.';
            }
            $missing = array_filter(['pengarang', 'penerbit', 'tahun_terbit'], fn ($field) => $row[$field] === null);
            if ($missing) {
                $warnings[] = 'Baris '.($index + 2).': '.implode(', ', $missing).' belum dicatat; tetap dikosongkan.';
            }
            $row['action'] = $existing ? ($this->hasChanges($existing, $row, $assets, $owners->all()) ? 'update' : 'skip') : 'create';
            $normalized[] = $row;
        }
        if (! $normalized || count($normalized) > 1000 || array_sum(array_column($normalized, 'jumlah_eksemplar')) > self::MAX_COPIES) {
            $errors[] = 'Import harus berisi 1–1000 judul dan maksimal '.self::MAX_COPIES.' eksemplar.';
        }

        return ['rows' => $normalized, 'errors' => $errors, 'warnings' => $warnings];
    }

    private function normalizeScalars(array $row): array
    {
        return array_map(fn ($value) => is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null, $row);
    }

    private function identity(array $row): string
    {
        return json_encode(array_map(fn ($field) => $this->identityValue($row[$field] ?? null), ['judul', 'pengarang', 'penerbit', 'tahun_terbit', 'edisi']), JSON_THROW_ON_ERROR);
    }

    private function identityValue(mixed $value): string
    {
        return $value === '-' ? '' : Str::lower(preg_replace('/\s+/u', ' ', trim((string) $value)));
    }

    private function ambiguousTitle(Buku $book, array $row): bool
    {
        return $this->ambiguousIdentity($book->toArray(), $row);
    }

    private function ambiguousIdentity(array $existing, array $row): bool
    {
        if ($this->identityValue($existing['judul']) !== $this->identityValue($row['judul']) || $this->identityValue($existing['edisi']) !== $this->identityValue($row['edisi'])) {
            return false;
        }

        foreach (['pengarang', 'penerbit', 'tahun_terbit'] as $field) {
            if ($this->identityValue($existing[$field]) === '' || $this->identityValue($row[$field]) === '') {
                return true;
            }
        }

        return false;
    }

    private function resolveRelations(array $row, array &$errors, int $index, ?Buku $existing): array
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
        if (! array_key_exists('kode_ddc', $row) && $existing) {
            $row['kategori_ids'] = $existing->kategori->modelKeys();
        }
        $row['kategori_ids'] = array_values(array_unique($row['kategori_ids']));
        $row['rak_lokasi_id'] = array_key_exists('kode_rak', $row) ? null : $existing?->rak_lokasi_id;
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

    private function split(?string $value): array
    {
        return empty($value) ? [] : array_map('trim', explode(';', $value));
    }

    private function checkDuplicate(string $value, string $field, array &$seen, array &$errors, int $index): void
    {
        $key = Str::lower($value);
        if (isset($seen[$field][$key])) {
            $errors[] = 'Baris '.($index + 2).': '.$field.' duplikat dalam spreadsheet.';
        }
        $seen[$field][$key] = true;
    }

    private function assetPath(?string $path): ?string
    {
        return $path ? preg_replace('#^public/#', '', ltrim($path, '/')) : null;
    }

    private function validateAsset(string $path, string $field): void
    {
        $file = new File(Storage::disk('local')->path($path));
        Validator::make([$field => $file], [$field => $field === 'cover_image' ? 'required|image|mimes:jpg,jpeg,png|max:2048' : 'required|file|mimes:pdf|max:15360'])->validate();
    }

    private function assetMatches(Buku $book, string $field, string $source): bool
    {
        $current = $this->assetPath($book->$field);

        return $current && Storage::disk('public')->exists($current)
            && hash_file('sha256', Storage::disk('public')->path($current)) === hash_file('sha256', Storage::disk('local')->path($source));
    }

    private function hasChanges(Buku $book, array $row, array $assets, array $owners): bool
    {
        foreach (self::BOOK_FIELDS as $field) {
            if (($row[$field] ?? null) != $book->$field) {
                return true;
            }
        }
        $categories = $book->kategori->modelKeys();
        $incoming = $row['kategori_ids'];
        sort($categories);
        sort($incoming);
        if ($categories !== $incoming) {
            return true;
        }
        foreach ($row['copies'] as $copy) {
            if (! $copy['nomor_barcode'] || ! isset($owners[Str::lower($copy['nomor_barcode'])])) {
                return true;
            }
            if ($row['copy_sheet'] && $this->copyHasChanges($owners[Str::lower($copy['nomor_barcode'])], $copy)) {
                return true;
            }
        }
        foreach (['cover_image', 'file_digital'] as $field) {
            if (! empty($row[$field]) && isset($assets[$row[$field]]) && ! $this->assetMatches($book, $field, $assets[$row[$field]])) {
                return true;
            }
        }

        return false;
    }

    private function copyHasChanges(Eksemplar $copy, array $incoming): bool
    {
        foreach (['tanggal_pengadaan', 'asal_pengadaan', 'harga', 'kondisi'] as $field) {
            $current = $field === 'tanggal_pengadaan' ? $copy->tanggal_pengadaan?->format('Y-m-d') : $copy->$field;
            if (($incoming[$field] ?? null) != $current) {
                return true;
            }
        }

        return false;
    }

    public function import(array $rows, array $assets = []): array
    {
        return $this->runtime->run(fn (): array => $this->persist($rows, $assets));
    }

    private function persist(array $rows, array $assets): array
    {
        $lockPath = Storage::disk('local')->path('buku-import.lock');
        if (! is_dir(dirname($lockPath)) && ! mkdir(dirname($lockPath), 0755, true)) {
            throw ValidationException::withMessages(['file' => 'Tidak dapat menyiapkan kunci import.']);
        }
        $lock = fopen($lockPath, 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw ValidationException::withMessages(['file' => 'Import koleksi lain sedang berjalan. Coba kembali setelah selesai.']);
        }
        $createdFiles = [];
        try {
            return DB::transaction(function () use ($rows, $assets, &$createdFiles): array {
                $preview = $this->validateRows($rows, $assets);
                if ($preview['errors']) {
                    throw ValidationException::withMessages(['file' => $preview['errors']]);
                }
                $result = ['books' => 0, 'copies' => 0, 'updated' => 0, 'skipped' => 0];
                foreach ($preview['rows'] as $row) {
                    if ($row['action'] === 'skip') {
                        $result['skipped']++;

                        continue;
                    }
                    $book = $row['kode_koleksi'] ? Buku::where('kode_koleksi', $row['kode_koleksi'])->lockForUpdate()->first() : null;
                    $data = Arr::only($row, self::BOOK_FIELDS);
                    if (empty($data['kode_koleksi'])) {
                        unset($data['kode_koleksi']);
                    }
                    foreach (['cover_image' => 'covers', 'file_digital' => 'ebooks'] as $field => $directory) {
                        if (! empty($row[$field]) && isset($assets[$row[$field]]) && (! $book || ! $this->assetMatches($book, $field, $assets[$row[$field]]))) {
                            $source = $assets[$row[$field]];
                            $this->validateAsset($source, $field);
                            $file = new File(Storage::disk('local')->path($source));
                            $target = $directory.'/'.Str::uuid().'.'.$file->extension();
                            $createdFiles[] = $target;
                            if (! Storage::disk('public')->put($target, $file->getContent())) {
                                throw new RuntimeException('Gagal menyimpan lampiran import.');
                            }
                            $data[$field] = $target;
                        }
                    }
                    if ($book) {
                        if (auth()->check()) {
                            Gate::authorize('update', $book);
                        }
                        $book->update($data);
                        $result['updated']++;
                    } else {
                        $book = Buku::create($data);
                        $result['books']++;
                    }
                    $book->kategori()->sync($row['kategori_ids']);
                    foreach ($row['copies'] as $copy) {
                        $existingCopy = $copy['nomor_barcode'] ? $book->eksemplar()->where('nomor_barcode', $copy['nomor_barcode'])->lockForUpdate()->first() : null;
                        if ($existingCopy) {
                            if ($row['copy_sheet']) {
                                $existingCopy->update(Arr::only($copy, ['tanggal_pengadaan', 'asal_pengadaan', 'harga', 'kondisi']));
                            }

                            continue;
                        }
                        $copy['nomor_barcode'] ??= 'EKS-'.Str::upper((string) Str::ulid());
                        $book->eksemplar()->create($copy);
                        $result['copies']++;
                    }
                }

                return $result;
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($createdFiles);
            throw $exception;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
