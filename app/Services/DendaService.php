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
     *
     * Dikunci dengan row lock agar dua request bersamaan tidak mencatat
     * pembayaran ganda pada record yang sama.
     */
    public function bayar(Denda $denda, int $userId): Denda
    {
        return DB::transaction(function () use ($denda, $userId): Denda {
            $locked = Denda::query()->lockForUpdate()->findOrFail($denda->getKey());

            if ($locked->status_pembayaran !== 'belum_lunas') {
                throw new \RuntimeException('Denda ini sudah diproses sebelumnya.');
            }

            $before = [
                'status_pembayaran' => $locked->status_pembayaran,
                'tanggal_bayar' => null,
                'alasan_waive' => $locked->alasan_waive,
            ];

            $locked->update([
                'status_pembayaran' => 'lunas',
                'tanggal_bayar' => Carbon::now(),
                'user_id' => $userId,
            ]);

            ActivityLogger::log('denda_bayar', Denda::class, $locked->getKey(), $before, [
                'status_pembayaran' => 'lunas',
                'tanggal_bayar' => $locked->tanggal_bayar?->toDateTimeString(),
                'total_denda' => (float) $locked->total_denda,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Waive (bebaskan) denda dengan alasan.
     */
    public function waive(Denda $denda, int $userId, string $alasan): Denda
    {
        return DB::transaction(function () use ($denda, $userId, $alasan): Denda {
            $locked = Denda::query()->lockForUpdate()->findOrFail($denda->getKey());

            if ($locked->status_pembayaran !== 'belum_lunas') {
                throw new \RuntimeException('Denda ini sudah diproses sebelumnya.');
            }

            $before = [
                'status_pembayaran' => $locked->status_pembayaran,
                'alasan_waive' => $locked->alasan_waive,
            ];

            $locked->update([
                'status_pembayaran' => 'waived',
                'tanggal_bayar' => Carbon::now(),
                'user_id' => $userId,
                'alasan_waive' => $alasan,
            ]);

            ActivityLogger::log('denda_waive', Denda::class, $locked->getKey(), $before, [
                'status_pembayaran' => 'waived',
                'alasan_waive' => $alasan,
                'total_denda' => (float) $locked->total_denda,
            ]);

            return $locked->fresh();
        });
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
