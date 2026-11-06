<?php

namespace App\Exports;

use App\Models\Buku;
use App\Services\BukuImportService;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class BukuExport extends StringValueBinder implements FromQuery, WithCustomValueBinder, WithHeadings, WithMapping, WithTitle
{
    use Exportable;

    public function __construct(protected array $filters = []) {}

    public function query(): Builder
    {
        $query = Buku::query()->with(['kategori', 'rakLokasi'])->withCount('eksemplar');

        if (! empty($this->filters['rak_lokasi_id'])) {
            $query->where('rak_lokasi_id', $this->filters['rak_lokasi_id']);
        }
        if (! empty($this->filters['kategori_id'])) {
            $query->whereHas('kategori', function ($q) {
                $q->where('kategori.id', $this->filters['kategori_id']);
            });
        }

        return $query->orderBy('buku.id');
    }

    public function map(mixed $buku): array
    {
        $data = $buku->only(['kode_koleksi', 'judul', 'pengarang', 'penerbit', 'isbn', 'tahun_terbit', 'bahasa', 'deskripsi', 'edisi', 'halaman']);
        $data += [
            'kode_ddc' => $buku->kategori->pluck('kode_ddc')->implode(';'),
            'kode_rak' => $buku->rakLokasi?->kode_rak,
            'is_digital' => $buku->is_digital ? '1' : '0',
            'cover_image' => $buku->cover_image ? preg_replace('#^public/#', '', ltrim($buku->cover_image, '/')) : null,
            'file_digital' => $buku->file_digital ? preg_replace('#^public/#', '', ltrim($buku->file_digital, '/')) : null,
            'jumlah_eksemplar' => $buku->eksemplar_count ?? $buku->eksemplar->count(),
        ];

        return array_map(fn (string $header) => $data[$header] ?? null, $this->headings());
    }

    public function headings(): array
    {
        return BukuImportService::HEADERS;
    }

    public function title(): string
    {
        return 'buku';
    }
}
