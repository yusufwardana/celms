<?php

namespace App\Services;

use App\Models\Buku;
use App\Models\Eksemplar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Service untuk manajemen stok fisik eksemplar buku.
 */
class EksemplarService
{
    public function datatableQuery(Request $request, Buku $buku): Builder
    {
        $query = Eksemplar::query()
            ->where('buku_id', $buku->id);

        if ($request->filled('search') && $request->filled('search.value')) {
            $search = $request->input('search.value');
            $query->where(function (Builder $q) use ($search) {
                $q->where('nomor_barcode', 'like', "%{$search}%")
                    ->orWhere('asal_pengadaan', 'like', "%{$search}%")
                    ->orWhere('kondisi', 'like', "%{$search}%")
                    ->orWhere('status_sirkulasi', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status_sirkulasi')) {
            $query->where('status_sirkulasi', $request->input('status_sirkulasi'));
        }

        if ($request->filled('kondisi')) {
            $query->where('kondisi', $request->input('kondisi'));
        }

        return $query;
    }

    public function getAllForSelect(Buku $buku): Collection
    {
        return $buku->eksemplar()
            ->select('id', 'nomor_barcode', 'status_sirkulasi')
            ->orderBy('nomor_barcode')
            ->get();
    }

    public function store(Buku $buku, array $data): Eksemplar
    {
        return DB::transaction(function () use ($buku, $data) {
            // Kolom tanggal_pengadaan & asal_pengadaan NOT NULL di skema; fallback saat form kosong.
            $data['tanggal_pengadaan'] ??= now()->toDateString();
            $data['asal_pengadaan'] ??= 'Tidak diketahui';

            $eksemplar = $buku->eksemplar()->create($data);

            return $eksemplar;
        });
    }

    public function update(Eksemplar $eksemplar, array $data): Eksemplar
    {
        return DB::transaction(function () use ($eksemplar, $data) {
            $eksemplar->update($data);

            return $eksemplar->fresh();
        });
    }

    public function delete(Eksemplar $eksemplar): void
    {
        DB::transaction(function () use ($eksemplar) {
            $eksemplar->delete();
        });
    }
}
