<?php

namespace Database\Factories;

use App\Models\Buku;
use App\Models\Eksemplar;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Eksemplar>
 */
class EksemplarFactory extends Factory
{
    protected $model = Eksemplar::class;

    public function definition(): array
    {
        return [
            'buku_id' => Buku::factory(),
            'nomor_barcode' => fake()->unique()->numerify('BC##########'),
            'tanggal_pengadaan' => fake()->date(),
            'asal_pengadaan' => fake()->randomElement(['Pembelian', 'Hibah', 'Sumbangan']),
            'harga' => fake()->randomFloat(2, 20000, 200000),
            'kondisi' => 'baik',
            'status_sirkulasi' => 'tersedia',
        ];
    }

    public function dipinjam(): static
    {
        return $this->state(fn () => ['status_sirkulasi' => 'dipinjam']);
    }
}
