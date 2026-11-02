<?php

namespace App\Services;

use App\Models\Buku;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SpreadsheetCatalogRebuilder
{
    public const SOURCE_URL = 'https://docs.google.com/spreadsheets/d/1OZE1R4xvFQoWTUekyXVx8SDjKH_5e4YFumyQkqLO9gY/export?format=csv&gid=1353490518';

    public const MAX_SOURCE_BYTES = 2_000_000;

    public function preview(): array
    {
        return $this->previewFromCsv($this->fetchSource());
    }

    public function previewFromCsv(string $csv): array
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $csv);
        rewind($handle);
        try {
            $headers = fgetcsv($handle);
            $expected = ['No', 'Judul Buku', 'Pengarang', 'Penerbit', 'Tahun', 'Total Eksemplar'];
            if ($headers !== $expected) {
                throw ValidationException::withMessages(['source' => 'Struktur kolom spreadsheet berubah. Preview dibatalkan.']);
            }

            $groups = [];
            $errors = [];
            $sourceRows = 0;
            $allCopies = 0;

            while (($values = fgetcsv($handle)) !== false) {
                $sourceRows++;
                if (count($values) !== count($headers)) {
                    $errors[] = 'Baris spreadsheet '.($sourceRows + 1).' memiliki jumlah kolom tidak sesuai.';

                    continue;
                }

                $row = array_combine($headers, $values);
                $title = $this->normalizeTitle($row['Judul Buku'] ?? '');
                if ($title === '') {
                    continue;
                }

                $copiesValue = trim($row['Total Eksemplar'] ?? '');
                if (! preg_match('/^\d+$/D', $copiesValue) || (int) $copiesValue < 1 || (int) $copiesValue > 1000) {
                    $errors[] = 'Baris spreadsheet '.($sourceRows + 1).' memiliki jumlah eksemplar tidak valid.';

                    continue;
                }

                $author = trim($row['Pengarang'] ?? '');
                $publisher = trim($row['Penerbit'] ?? '');
                $year = trim($row['Tahun'] ?? '');
                $missingMetadata = [];
                if ($author === '' && $publisher === '' && $year === '') {
                    $author = null;
                    $publisher = null;
                    $year = null;
                    $missingMetadata = ['pengarang', 'penerbit', 'tahun terbit'];
                } else {
                    if ($author === '') {
                        $missingMetadata[] = 'pengarang';
                    }
                    if ($publisher === '') {
                        $missingMetadata[] = 'penerbit';
                    }
                    if ($year === '') {
                        $missingMetadata[] = 'tahun terbit';
                    } elseif (! preg_match('/^\d{4}$/D', $year) || (int) $year < 1901 || (int) $year > (int) now()->format('Y') + 1) {
                        $errors[] = 'Baris spreadsheet '.($sourceRows + 1).' memiliki tahun terbit tidak valid.';

                        continue;
                    }
                }

                $key = $this->titleKey($title);
                if (! isset($groups[$key])) {
                    $groups[$key] = [
                        'judul' => $title,
                        'pengarang' => $author,
                        'penerbit' => $publisher,
                        'tahun_terbit' => $year === null ? null : (int) $year,
                        'jumlah_eksemplar' => 0,
                        'baris_sumber' => [],
                        'metadata_kosong' => $missingMetadata,
                        'format_diperbaiki' => trim($row['Judul Buku']) !== $title,
                    ];
                } elseif ($this->hasMetadataConflict($groups[$key], $author, $publisher, $year)) {
                    $errors[] = 'Judul “'.$title.'” muncul dengan metadata berbeda pada baris '.implode(', ', [...$groups[$key]['baris_sumber'], $sourceRows + 1]).'.';

                    continue;
                }

                $groups[$key]['pengarang'] ??= $author;
                $groups[$key]['penerbit'] ??= $publisher;
                $groups[$key]['tahun_terbit'] ??= $year === '' || $year === null ? null : (int) $year;
                $groups[$key]['metadata_kosong'] = array_values(array_intersect($groups[$key]['metadata_kosong'], $missingMetadata));

                $groups[$key]['jumlah_eksemplar'] += (int) $copiesValue;
                $groups[$key]['baris_sumber'][] = $sourceRows + 1;
                $groups[$key]['format_diperbaiki'] = $groups[$key]['format_diperbaiki'] || trim($row['Judul Buku']) !== $title;
                $allCopies += (int) $copiesValue;
            }

            $books = array_values($groups);
            foreach ($books as $book) {
                if ($book['jumlah_eksemplar'] > 20000) {
                    $errors[] = 'Judul “'.$book['judul'].'” memiliki jumlah eksemplar gabungan melebihi batas 20.000.';
                }
            }
            if ($sourceRows === 0 || count($books) > 1000 || $allCopies > 20000) {
                $errors[] = 'Sumber harus memuat 1–1000 judul unik dan maksimal 20.000 eksemplar.';
            }

            $activeLoans = DetailPeminjaman::query()
                ->where(function ($query): void {
                    $query->where('status', 'dipinjam')
                        ->orWhereHas('peminjaman', fn ($loanQuery) => $loanQuery->whereIn('status', ['waiting_approval', 'approved', 'ready_for_pickup', 'borrowed', 'overdue', 'dipinjam', 'terlambat']));
                })
                ->where(function ($query): void {
                    $query->whereHas('eksemplar', fn ($copyQuery) => $copyQuery->where('status_sirkulasi', 'dipinjam'))
                        ->orWhereHas('requestedEksemplar', fn ($copyQuery) => $copyQuery->whereIn('status_sirkulasi', ['tersedia', 'dipinjam']));
                })
                ->count();

            return [
                'rows' => $books,
                'source_rows' => $sourceRows,
                'books' => count($books),
                'copies' => $allCopies,
                'duplicate_rows_merged' => $sourceRows - count($books),
                'formatted_titles' => count(array_filter($books, fn (array $book): bool => $book['format_diperbaiki'])),
                'missing_metadata' => count(array_filter($books, fn (array $book): bool => $book['metadata_kosong'] !== [])),
                'active_loans' => $activeLoans,
                'errors' => $errors,
            ];
        } finally {
            fclose($handle);
        }
    }

    /** @return array{books:int,copies:int} */
    public function rebuild(): array
    {
        $preview = $this->preview();
        if ($preview['errors'] !== []) {
            throw ValidationException::withMessages(['source' => $preview['errors']]);
        }
        if ($preview['active_loans'] > 0) {
            throw ValidationException::withMessages(['source' => 'Katalog belum diganti karena masih ada eksemplar yang sedang dipinjam. Selesaikan transaksi aktif terlebih dahulu.']);
        }

        return DB::transaction(function () use ($preview): array {
            $bookIds = Buku::query()->lockForUpdate()->pluck('id');
            if ($bookIds->isNotEmpty()) {
                $copyIds = Eksemplar::query()->whereIn('buku_id', $bookIds)->lockForUpdate()->pluck('id');
                $activeLoans = DetailPeminjaman::query()
                    ->where(function ($query): void {
                        $query->where('status', 'dipinjam')
                            ->orWhereHas('peminjaman', fn ($loanQuery) => $loanQuery->whereIn('status', ['waiting_approval', 'approved', 'ready_for_pickup', 'borrowed', 'overdue', 'dipinjam', 'terlambat']));
                    })
                    ->where(function ($query) use ($bookIds, $copyIds): void {
                        $query->whereIn('buku_id', $bookIds)
                            ->orWhereIn('eksemplar_id', $copyIds)
                            ->orWhereIn('requested_eksemplar_id', $copyIds);
                    })
                    ->lockForUpdate()
                    ->count();
                $activeReservations = DB::table('reservasi')->whereIn('buku_id', $bookIds)->whereIn('status', ['menunggu', 'tersedia'])->lockForUpdate()->count();
                if ($activeLoans > 0 || $activeReservations > 0 || Eksemplar::query()->whereIn('buku_id', $bookIds)->where('status_sirkulasi', 'dipinjam')->exists()) {
                    throw ValidationException::withMessages(['source' => 'Katalog belum diganti karena transaksi peminjaman atau reservasi aktif terdeteksi.']);
                }

                if ($copyIds->isEmpty()) {
                    Eksemplar::query()->whereIn('buku_id', $bookIds)->delete();
                } else {
                    $referencedCopies = DetailPeminjaman::withTrashed()
                        ->where(function ($query) use ($copyIds): void {
                            $query->whereIn('eksemplar_id', $copyIds)
                                ->orWhereIn('requested_eksemplar_id', $copyIds);
                        })
                        ->get(['eksemplar_id', 'requested_eksemplar_id'])
                        ->flatMap(fn (DetailPeminjaman $detail) => [$detail->eksemplar_id, $detail->requested_eksemplar_id])
                        ->filter()
                        ->unique()
                        ->values();

                    if ($referencedCopies->isNotEmpty()) {
                        Eksemplar::whereIn('id', $referencedCopies)->update(['status_sirkulasi' => 'weeding']);
                    }
                    Eksemplar::query()->whereIn('buku_id', $bookIds)->whereNotIn('id', $referencedCopies->isEmpty() ? [-1] : $referencedCopies)->delete();
                }
                DB::table('buku_kategori')->whereIn('buku_id', $bookIds)->delete();
                DB::table('reservasi')->whereIn('buku_id', $bookIds)->update(['status' => 'batal', 'deleted_at' => now(), 'updated_at' => now()]);
                DB::table('log_bacaan')->whereIn('buku_id', $bookIds)->update(['buku_id' => null, 'updated_at' => now()]);
            }

            Buku::query()->whereIn('id', $bookIds)->delete();

            $copiesCreated = 0;
            foreach ($preview['rows'] as $row) {
                $buku = Buku::create([
                    'isbn' => null,
                    'judul' => $row['judul'],
                    'pengarang' => $row['pengarang'],
                    'penerbit' => $row['penerbit'],
                    'tahun_terbit' => $row['tahun_terbit'],
                    'bahasa' => 'Indonesia',
                ]);

                $copies = [];
                for ($copyIndex = 1; $copyIndex <= $row['jumlah_eksemplar']; $copyIndex++) {
                    $copies[] = [
                        'buku_id' => $buku->id,
                        'nomor_barcode' => 'SHEET-'.Str::upper((string) Str::ulid()),
                        'tanggal_pengadaan' => now()->toDateString(),
                        'asal_pengadaan' => 'Rebuild spreadsheet '.$row['baris_sumber'][0],
                        'kondisi' => 'baik',
                        'status_sirkulasi' => 'tersedia',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
                foreach (array_chunk($copies, 500) as $copyBatch) {
                    Eksemplar::insert($copyBatch);
                }
                $copiesCreated += count($copies);
            }

            return ['books' => count($preview['rows']), 'copies' => $copiesCreated];
        }, 3);
    }

    /**
     * Normalize title casing, spacing, and common abbreviations without editing source wording.
     */
    private function normalizeTitle(string $title): string
    {
        $title = str_replace('_', ' ', $title);
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));
        if ($title === '') {
            return '';
        }

        $title = mb_convert_case(mb_strtolower($title, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
        $minorWords = ['dan', 'dari', 'di', 'ke', 'dengan', 'untuk', 'yang', 'pada', 'oleh', 'dalam', 'terhadap', 'serta', 'atau', 'tentang', 'atas', 'sebagai'];
        $parts = preg_split('/(\s+)/u', $title, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$title];
        $wordIndex = 0;
        $previousText = '';
        foreach ($parts as $index => $part) {
            if (preg_match('/\p{L}/u', $part) !== 1) {
                $previousText .= $part;

                continue;
            }
            $word = mb_strtolower(trim($part, '.,:;!?()[]{}'), 'UTF-8');
            if ($wordIndex > 0 && preg_match('/[:—–-]\s*$/u', $previousText) !== 1 && in_array($word, $minorWords, true)) {
                $parts[$index] = mb_strtolower($part, 'UTF-8');
            }
            $previousText .= $parts[$index];
            $wordIndex++;
        }
        $title = implode('', $parts);

        $acronyms = ['OSN', 'SMA', 'SMK', 'MA', 'KTSP', 'TOEFL', 'UTBK', 'PJOK', 'PPKn', 'IPA', 'IPS', 'MMT', 'PNL', 'CW', 'BG', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
        foreach ($acronyms as $acronym) {
            $title = preg_replace('/(?<!\p{L})'.preg_quote($acronym, '/').'(?!\p{L})/iu', $acronym, $title) ?? $title;
        }

        return $title;
    }

    private function titleKey(string $title): string
    {
        $title = mb_strtolower($title, 'UTF-8');
        $title = (string) preg_replace('/[\p{P}\p{S}\s]+/u', '', $title);

        return $title;
    }

    /** @return resource */
    private function fetchSource(): string
    {
        $context = stream_context_create(['http' => ['timeout' => 20, 'follow_location' => 1, 'header' => "User-Agent: CELMS-Catalog-Rebuilder\r\n"]]);
        $csv = @file_get_contents(self::SOURCE_URL, false, $context, 0, self::MAX_SOURCE_BYTES + 1);
        if ($csv === false) {
            throw ValidationException::withMessages(['source' => 'Spreadsheet tidak dapat diakses. Pastikan akses tautannya tetap publik.']);
        }
        if (strlen($csv) === 0 || strlen($csv) > self::MAX_SOURCE_BYTES) {
            throw ValidationException::withMessages(['source' => 'Ukuran spreadsheet kosong atau melewati batas aman.']);
        }

        return $csv;
    }

    private function hasMetadataConflict(array $existing, ?string $author, ?string $publisher, ?string $year): bool
    {
        foreach ([
            'pengarang' => $author,
            'penerbit' => $publisher,
        ] as $field => $incoming) {
            if ($existing[$field] !== null && $incoming !== '' && $existing[$field] !== $incoming) {
                return true;
            }
        }

        return $existing['tahun_terbit'] !== null && $year !== '' && $year !== null && $existing['tahun_terbit'] !== (int) $year;
    }
}
