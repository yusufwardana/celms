<?php

namespace Database\Factories;

use App\Models\Buku;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Buku>
 */
class BukuFactory extends Factory
{
    protected $model = Buku::class;

    public function definition(): array
    {
        return [
            'isbn' => fake()->unique()->isbn13(),
            'judul' => fake()->sentence(3),
            'pengarang' => fake()->name(),
            'penerbit' => fake()->company(),
            'tahun_terbit' => fake()->year(),
            'edisi' => null,
            'halaman' => fake()->numberBetween(100, 500),
            'bahasa' => 'Indonesia',
            'deskripsi' => fake()->paragraph(),
            'cover_image' => null,
            'rak_lokasi_id' => null,
        ];
    }
}
