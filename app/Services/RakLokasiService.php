<?php

namespace App\Services;

use App\Models\RakLokasi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Yajra\DataTables\Facades\DataTables;

class RakLokasiService
{
    /**
     * Query builder untuk DataTables.
     */
    public function query(): Builder
    {
        return RakLokasi::query()
            ->withCount('buku')
            ->orderBy('kode_rak');
    }

    /**
     * DataTables response dengan kolom deskripsi, jumlah buku & aksi.
     */
    public function getDatatable()
    {
        return DataTables::of($this->query())
            ->addIndexColumn()
            ->addColumn('deskripsi_short', fn (RakLokasi $rak) => Str::limit($rak->deskripsi, 50))
            ->addColumn('jumlah_buku', fn (RakLokasi $rak) => $rak->buku_count)
            ->addColumn('action', function (RakLokasi $rak): string {
                $buttons = user_can('koleksi.rak.edit')
                    ? sprintf('<button type="button" class="btn btn-sm btn-warning btn-edit" data-id="%d" data-kode="%s" data-nama="%s" data-deskripsi="%s"><i class="fa-solid fa-pen"></i></button> ', $rak->id, e($rak->kode_rak), e($rak->nama_lokasi), e($rak->deskripsi))
                    : '';
                $buttons .= user_can('koleksi.rak.delete')
                    ? sprintf('<button type="button" class="btn btn-sm btn-danger btn-delete" data-id="%d" data-nama="%s"><i class="fa-solid fa-trash"></i></button>', $rak->id, e($rak->nama_lokasi))
                    : '';

                return $buttons ?: '<span class="text-muted">—</span>';
            })
            ->rawColumns(['action'])
            ->make(true);
    }

    /**
     * Simpan rak lokasi baru.
     */
    public function store(array $data): RakLokasi
    {
        return DB::transaction(function () use ($data) {
            return RakLokasi::create([
                'kode_rak' => $data['kode_rak'],
                'nama_lokasi' => $data['nama_lokasi'],
                'deskripsi' => $data['deskripsi'] ?? null,
            ]);
        });
    }

    /**
     * Update rak lokasi.
     */
    public function update(RakLokasi $rak, array $data): RakLokasi
    {
        return DB::transaction(function () use ($rak, $data) {
            $rak->update([
                'kode_rak' => $data['kode_rak'],
                'nama_lokasi' => $data['nama_lokasi'],
                'deskripsi' => $data['deskripsi'] ?? null,
            ]);

            return $rak->fresh();
        });
    }

    /**
     * Soft-delete rak. Gagal jika masih terikat buku.
     */
    public function delete(RakLokasi $rak): void
    {
        $count = $rak->buku()->count();

        if ($count > 0) {
            throw new RuntimeException(
                "Rak tidak dapat dihapus karena masih digunakan oleh {$count} buku."
            );
        }

        DB::transaction(function () use ($rak) {
            $rak->delete();
        });
    }
}
