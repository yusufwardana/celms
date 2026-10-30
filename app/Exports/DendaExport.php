<?php

namespace App\Exports;

use App\Services\DendaService;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

class DendaExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithTitle
{
    public function __construct(
        private ?string $status = null,
        private ?string $dari = null,
        private ?string $sampai = null,
    ) {}

    public function query(): Builder
    {
        return app(DendaService::class)->exportQuery($this->status, $this->dari, $this->sampai);
    }

    public function headings(): array
    {
        return [
            'ID',
            'Nama Anggota',
            'No. Anggota',
            'Judul Buku',
            'No. Transaksi',
            'Hari Terlambat',
            'Tarif/Hari',
            'Total Denda',
            'Status',
            'Tanggal Denda',
            'Tanggal Bayar',
            'Diproses Oleh',
            'Alasan Waive',
        ];
    }

    public function map($denda): array
    {
        return [
            $denda->id,
            $denda->anggota->user->name ?? '-',
            $denda->anggota->nomor_anggota ?? '-',
            $denda->detailPeminjaman->eksemplar->buku->judul ?? '-',
            $denda->detailPeminjaman->peminjaman->nomor_transaksi ?? '-',
            $denda->jumlah_hari_terlambat,
            $denda->tarif_per_hari,
            $denda->total_denda,
            $denda->status_pembayaran,
            $denda->created_at?->format('d/m/Y H:i'),
            $denda->tanggal_bayar?->format('d/m/Y H:i'),
            $denda->pustakawan->name ?? '-',
            $denda->alasan_waive ?? '-',
        ];
    }

    public function title(): string
    {
        return 'Data Denda';
    }
}
