<?php

namespace Database\Factories;

use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use Illuminate\Database\Eloquent\Factories\Factory;

class DetailPeminjamanFactory extends Factory
{
    protected $model = DetailPeminjaman::class;

    public function definition(): array
    {
        return [
            'peminjaman_id' => Peminjaman::factory(),
            'eksemplar_id' => Eksemplar::factory(),
            'status' => 'dipinjam',
            'tanggal_kembali' => null,
            'kondisi_kembali' => null,
        ];
    }
}
