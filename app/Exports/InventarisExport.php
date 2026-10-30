<?php

namespace App\Exports;

use App\Models\Inventaris;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class InventarisExport implements FromQuery, WithHeadings, WithMapping
{
    use Exportable;

    public function query(): Builder
    {
        return Inventaris::query();
    }

    public function map($inventaris): array
    {
        return [
            $inventaris->nomor_inventaris,
            $inventaris->nama_barang,
            $inventaris->kategori_barang,
            $inventaris->jumlah,
            $inventaris->kondisi,
            $inventaris->tahun_pengadaan ?? '-',
            $inventaris->sumber_dana ?? '-',
            $inventaris->keterangan ?? '-',
        ];
    }

    public function headings(): array
    {
        return [
            'Nomor Inventaris',
            'Nama Barang',
            'Kategori Barang',
            'Jumlah',
            'Kondisi',
            'Tahun Pengadaan',
            'Sumber Dana',
            'Keterangan',
        ];
    }
}
