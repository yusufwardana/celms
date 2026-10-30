<?php

namespace Database\Factories;

use App\Models\Anggota;
use App\Models\Peminjaman;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class PeminjamanFactory extends Factory
{
    protected $model = Peminjaman::class;

    public function definition(): array
    {
        return [
            'nomor_transaksi' => 'TRX-'.fake()->unique()->numerify('########'),
            'anggota_id' => Anggota::factory(),
            'user_id' => User::factory(),
            'requested_by' => null,
            'tanggal_pinjam' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => Peminjaman::STATUS_BORROWED,
            'keterangan' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'status' => Peminjaman::STATUS_DRAFT,
            'tanggal_pinjam' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
        ]);
    }

    public function waitingApproval(): static
    {
        return $this->state(fn () => [
            'status' => Peminjaman::STATUS_WAITING_APPROVAL,
            'requested_at' => now(),
        ]);
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'status' => Peminjaman::STATUS_APPROVED,
            'requested_at' => now()->subHour(),
            'approved_at' => now(),
        ]);
    }

    public function readyForPickup(): static
    {
        return $this->state(fn () => [
            'status' => Peminjaman::STATUS_READY_FOR_PICKUP,
            'requested_at' => now()->subHours(2),
            'approved_at' => now()->subHour(),
            'ready_at' => now(),
        ]);
    }

    public function borrowed(): static
    {
        return $this->state(fn () => [
            'status' => Peminjaman::STATUS_BORROWED,
            'tanggal_pinjam' => now(),
            'due_date' => now()->addDays(7),
            'borrowed_at' => now(),
        ]);
    }

    public function returned(): static
    {
        return $this->state(fn () => [
            'status' => Peminjaman::STATUS_RETURNED,
            'tanggal_pinjam' => now()->subWeek(),
            'due_date' => now(),
        ]);
    }

    public function overdue(): static
    {
        return $this->state(fn () => [
            'status' => Peminjaman::STATUS_OVERDUE,
            'tanggal_pinjam' => now()->subWeeks(2),
            'due_date' => now()->subWeek(),
            'borrowed_at' => now()->subWeeks(2),
        ]);
    }
}
