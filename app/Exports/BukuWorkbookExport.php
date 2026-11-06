<?php

namespace App\Exports;

use App\Services\BukuImportService;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class BukuWorkbookExport implements Export, WithMultipleSheets
{
    public function __construct(private readonly array $filters = []) {}

    public function sheets(): array
    {
        $query = (new BukuExport($this->filters))->query();
        if ((clone $query)->count() > 1000) {
            throw ValidationException::withMessages(['export' => 'Maksimal 1000 judul per ekspor. Gunakan filter kategori atau rak.']);
        }
        $books = $query->get();
        if ($books->sum('eksemplar_count') > BukuImportService::MAX_COPIES || $books->contains(fn ($book) => $book->eksemplar_count > 1000)) {
            throw ValidationException::withMessages(['export' => 'Koleksi melebihi batas impor (1000 judul, 1000 eksemplar per judul, atau 20000 eksemplar total). Gunakan filter kategori atau rak.']);
        }

        return [new BukuExport($this->filters), new EksemplarExport($this->filters)];
    }
}
