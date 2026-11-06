<?php

namespace App\Exports;

use App\Models\Eksemplar;
use App\Services\BukuImportService;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class EksemplarExport extends StringValueBinder implements FromQuery, WithCustomValueBinder, WithHeadings, WithMapping, WithTitle
{
    public function __construct(private readonly array $filters = []) {}

    public function query(): Builder
    {
        return Eksemplar::query()->with('buku')->whereIn('buku_id', (new BukuExport($this->filters))->query()->select('buku.id')->reorder())->orderBy('eksemplar.id');
    }

    public function headings(): array
    {
        return BukuImportService::COPY_HEADERS;
    }

    public function map(mixed $copy): array
    {
        return [$copy->buku->kode_koleksi, $copy->nomor_barcode, $copy->tanggal_pengadaan?->format('Y-m-d'), $copy->asal_pengadaan, $copy->harga, $copy->kondisi, $copy->status_sirkulasi];
    }

    public function title(): string
    {
        return 'eksemplar';
    }
}
