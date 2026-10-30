<?php

namespace App\Services;

use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\Reservasi;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReservasiService
{
    public function fulfill(Reservasi $reservasi, User $admin): Peminjaman
    {
        $peminjaman = DB::transaction(function () use ($reservasi, $admin): Peminjaman {
            $reservasi = Reservasi::query()->lockForUpdate()->findOrFail($reservasi->id);
            $existing = Peminjaman::query()->where('reservasi_id', $reservasi->id)->first();

            if ($existing) {
                return $existing->fresh(['detailPeminjaman']);
            }

            if ($reservasi->status !== 'menunggu') {
                throw new \RuntimeException('Hanya reservasi berstatus menunggu yang dapat dipenuhi.');
            }

            $eksemplar = Eksemplar::query()
                ->where('buku_id', $reservasi->buku_id)
                ->where('status_sirkulasi', 'tersedia')
                ->lockForUpdate()
                ->first();

            if (! $eksemplar) {
                throw new \RuntimeException('Tidak ada eksemplar tersedia untuk reservasi ini.');
            }

            $peminjaman = Peminjaman::create([
                'nomor_transaksi' => 'RES-'.date('Ymd').'-'.strtoupper(uniqid()),
                'reservasi_id' => $reservasi->id,
                'anggota_id' => $reservasi->anggota_id,
                'user_id' => null,
                'requested_by' => $reservasi->anggota?->user_id,
                'tanggal_pinjam' => null,
                'due_date' => null,
                'status' => Peminjaman::STATUS_READY_FOR_PICKUP,
                'perpanjangan_count' => 0,
                'requested_at' => $reservasi->tanggal_reservasi,
                'ready_at' => Carbon::now(),
                'processed_by' => $admin->id,
            ]);

            DetailPeminjaman::create([
                'peminjaman_id' => $peminjaman->id,
                'buku_id' => $reservasi->buku_id,
                'eksemplar_id' => null,
                'requested_eksemplar_id' => $eksemplar->id,
                'status' => 'dipesan',
            ]);

            $eksemplar->update(['status_sirkulasi' => 'dipesan']);
            $reservasi->update(['status' => 'tersedia']);

            return $peminjaman->fresh(['detailPeminjaman']);
        });

        ActivityLogger::log('reservasi_fulfill', Peminjaman::class, $peminjaman->getKey(), [
            'reservasi_status' => 'menunggu',
        ], [
            'reservasi_status' => 'tersedia',
            'peminjaman_status' => $peminjaman->status,
        ]);

        return $peminjaman;
    }

    public function cancel(Reservasi $reservasi): void
    {
        $previousStatus = null;

        DB::transaction(function () use ($reservasi, &$previousStatus): void {
            $reservasi = Reservasi::query()->lockForUpdate()->findOrFail($reservasi->id);
            $previousStatus = $reservasi->status;

            if (! in_array($reservasi->status, ['menunggu', 'tersedia'], true)) {
                throw new \RuntimeException('Hanya reservasi menunggu/tersedia yang dapat dibatalkan.');
            }

            $peminjaman = $reservasi->peminjaman()->with('detailPeminjaman')->lockForUpdate()->first();
            if ($peminjaman) {
                foreach ($peminjaman->detailPeminjaman as $detail) {
                    if ($detail->requested_eksemplar_id) {
                        Eksemplar::query()
                            ->whereKey($detail->requested_eksemplar_id)
                            ->where('status_sirkulasi', 'dipesan')
                            ->update(['status_sirkulasi' => 'tersedia']);
                    }

                    $detail->update([
                        'requested_eksemplar_id' => null,
                        'status' => 'requested',
                    ]);
                }

                $peminjaman->update(['status' => Peminjaman::STATUS_CANCELLED]);
            }

            $reservasi->update(['status' => 'batal']);
        });

        ActivityLogger::log('reservasi_cancel', Reservasi::class, $reservasi->getKey(), [
            'status' => $previousStatus,
        ], [
            'status' => 'batal',
        ]);
    }
}
