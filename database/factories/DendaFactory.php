<?php

namespace Database\Factories;

use App\Models\Anggota;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use Illuminate\Database\Eloquent\Factories\Factory;

class DendaFactory extends Factory
{
    protected $model = Denda::class;

    public function definition(): array
    {
        $hari = fake()->numberBetween(1, 14);
        $tarif = 500;

        return [
            'detail_peminjaman_id' => DetailPeminjaman::factory(),
            'anggota_id' => Anggota::factory(),
            'jumlah_hari_terlambat' => $hari,
            'tarif_per_hari' => $tarif,
            'total_denda' => $hari * $tarif,
            'status_pembayaran' => 'belum_lunas',
            'tanggal_bayar' => null,
            'user_id' => null,
            'alasan_waive' => null,
        ];
    }

    public function lunas(): static
    {
        return $this->state(fn () => [
            'status_pembayaran' => 'lunas',
            'tanggal_bayar' => now(),
        ]);
    }

    public function waived(): static
    {
        return $this->state(fn () => [
            'status_pembayaran' => 'waived',
            'alasan_waive' => 'Dispensasi',
        ]);
    }
}
