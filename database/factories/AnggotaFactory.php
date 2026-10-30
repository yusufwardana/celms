<?php

namespace Database\Factories;

use App\Models\Anggota;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AnggotaFactory extends Factory
{
    protected $model = Anggota::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'nomor_anggota' => fake()->unique()->numerify('ANG-####'),
            'tipe_anggota' => fake()->randomElement(['siswa', 'guru', 'tendik']),
            'no_identitas' => fake()->unique()->numerify('##########'),
            'jenis_kelamin' => fake()->randomElement(['L', 'P']),
            'tempat_lahir' => fake()->city(),
            'tanggal_lahir' => fake()->date('Y-m-d', '-15 years'),
            'alamat' => fake()->address(),
            'no_telepon' => fake()->phoneNumber(),
            'status' => 'aktif',
            'masa_berlaku_sampai' => now()->addYear()->toDateString(),
        ];
    }

    public function nonAktif(): static
    {
        return $this->state(fn () => ['status' => 'non-aktif']);
    }

    public function blacklist(): static
    {
        return $this->state(fn () => ['status' => 'blacklist']);
    }
}
