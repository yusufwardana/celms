<?php

namespace App\Services;

use App\Models\Denda;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DendaService
{
    /**
     * Query builder untuk DataTables dengan eager loading.
     */
    public function query(): Builder
    {
        return Denda::with([
            'anggota.user',
            'detailPeminjaman.eksemplar.buku',
            'detailPeminjaman.peminjaman',
            'pustakawan',
        ]);
    }

    /**
     * Ambil statistik ringkasan denda.
     */
    public function getStatistik(): array
    {
        return [
            'total_denda' => Denda::sum('total_denda'),
            'belum_lunas' => Denda::where('status_pembayaran', 'belum_lunas')->sum('total_denda'),
            'lunas_bulan_ini' => Denda::where('status_pembayaran', 'lunas')
                ->whereMonth('tanggal_bayar', Carbon::now()->month)
                ->whereYear('tanggal_bayar', Carbon::now()->year)
                ->sum('total_denda'),
            'waived' => Denda::where('status_pembayaran', 'waived')->sum('total_denda'),
            'jumlah_belum_lunas' => Denda::where('status_pembayaran', 'belum_lunas')->count(),
        ];
    }

    /**
     * Proses pembayaran denda.
     */
    public function bayar(Denda $denda, int $userId): Denda
    {
        if ($denda->status_pembayaran !== 'belum_lunas') {
            throw new \RuntimeException('Denda ini sudah diproses sebelumnya.');
        }

        DB::beginTransaction();
        try {
            $denda->update([
                'status_pembayaran' => 'lunas',
                'tanggal_bayar' => Carbon::now(),
                'user_id' => $userId,
            ]);

            DB::commit();

            return $denda->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Waive (bebaskan) denda dengan alasan.
     */
    public function waive(Denda $denda, int $userId, string $alasan): Denda
    {
        if ($denda->status_pembayaran !== 'belum_lunas') {
            throw new \RuntimeException('Denda ini sudah diproses sebelumnya.');
        }

        DB::beginTransaction();
        try {
            $denda->update([
                'status_pembayaran' => 'waived',
                'tanggal_bayar' => Carbon::now(),
                'user_id' => $userId,
                'alasan_waive' => $alasan,
            ]);

            DB::commit();

            return $denda->fresh();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Query untuk export Excel.
     */
    public function exportQuery(?string $status = null, ?string $dari = null, ?string $sampai = null): Builder
    {
        $query = $this->query();

        if ($status) {
            $query->where('status_pembayaran', $status);
        }
        if ($dari) {
            $query->whereDate('created_at', '>=', $dari);
        }
        if ($sampai) {
            $query->whereDate('created_at', '<=', $sampai);
        }

        return $query->orderByDesc('created_at');
    }
}
