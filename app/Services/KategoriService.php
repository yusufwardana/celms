<?php

namespace App\Services;

use App\Models\Kategori;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Yajra\DataTables\Facades\DataTables;

class KategoriService
{
    /**
     * Query builder untuk DataTables.
     */
    public function query(): Builder
    {
        return Kategori::query()
            ->withCount('buku')
            ->orderBy('kode_ddc');
    }

    /**
     * DataTables response dengan kolom jumlah buku & aksi.
     */
    public function getDatatable()
    {
        return DataTables::of($this->query())
            ->addIndexColumn()
            ->addColumn('jumlah_buku', fn (Kategori $kategori) => $kategori->buku_count)
            ->addColumn('action', function (Kategori $kategori): string {
                $buttons = user_can('koleksi.kategori.edit')
                    ? sprintf('<button type="button" class="btn btn-sm btn-warning btn-edit" data-id="%d" data-kode="%s" data-nama="%s"><i class="fa-solid fa-pen"></i></button> ', $kategori->id, e($kategori->kode_ddc), e($kategori->nama_kategori))
                    : '';
                $buttons .= user_can('koleksi.kategori.delete')
                    ? sprintf('<button type="button" class="btn btn-sm btn-danger btn-delete" data-id="%d" data-nama="%s"><i class="fa-solid fa-trash"></i></button>', $kategori->id, e($kategori->nama_kategori))
                    : '';

                return $buttons ?: '<span class="text-muted">—</span>';
            })
            ->rawColumns(['action'])
            ->make(true);
    }

    /**
     * Simpan kategori baru.
     */
    public function store(array $data): Kategori
    {
        return DB::transaction(function () use ($data) {
            return Kategori::create([
                'kode_ddc' => $data['kode_ddc'],
                'nama_kategori' => $data['nama_kategori'],
            ]);
        });
    }

    /**
     * Update kategori.
     */
    public function update(Kategori $kategori, array $data): Kategori
    {
        return DB::transaction(function () use ($kategori, $data) {
            $kategori->update([
                'kode_ddc' => $data['kode_ddc'],
                'nama_kategori' => $data['nama_kategori'],
            ]);

            return $kategori->fresh();
        });
    }

    /**
     * Soft-delete kategori. Gagal jika masih terikat buku.
     */
    public function delete(Kategori $kategori): void
    {
        $count = $kategori->buku()->count();

        if ($count > 0) {
            throw new RuntimeException(
                "Kategori tidak dapat dihapus karena masih digunakan oleh {$count} buku."
            );
        }

        DB::transaction(function () use ($kategori) {
            $kategori->delete();
        });
    }
}
