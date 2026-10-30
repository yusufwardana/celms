<?php

namespace App\Policies;

use App\Models\Peminjaman;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PeminjamanPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        // Staff dengan permission bisa melihat dashboard peminjaman.
        if ($user->can('sirkulasi.peminjaman.view')) {
            return true;
        }

        // Any authenticated user with an anggota record can view their own history.
        return $user->anggota !== null;
    }

    /**
     * Determine whether the user can view the specific model.
     */
    public function view(User $user, Peminjaman $peminjaman): bool
    {
        // Staff dengan permission bisa melihat semua
        if ($user->can('sirkulasi.peminjaman.view')) {
            return true;
        }

        // Anggota hanya bisa melihat transaksinya sendiri
        return $user->anggota && $user->anggota->id === $peminjaman->anggota_id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('sirkulasi.peminjaman.create');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Peminjaman $peminjaman): bool
    {
        return $user->can('sirkulasi.peminjaman.edit');
    }

    // Marketplace workflow permissions

    // Siswa can submit a borrowing request.
    public function submitRequest(User $user): bool
    {
        return $user->anggota !== null
            && $user->can('permohonan.katalog.create');
    }

    // Siswa can cancel their own request before approval.
    public function cancel(User $user, Peminjaman $peminjaman): bool
    {
        if (! $user->anggota || $user->anggota->id !== $peminjaman->anggota_id) {
            return false;
        }

        return $peminjaman->can_be_cancelled;
    }

    // Staff can approve/reject a waiting request.
    public function approve(User $user, Peminjaman $peminjaman): bool
    {
        return $user->can('sirkulasi.peminjaman.approve')
            && $peminjaman->status === Peminjaman::STATUS_WAITING_APPROVAL;
    }

    public function reject(User $user, Peminjaman $peminjaman): bool
    {
        return $this->approve($user, $peminjaman);
    }

    // Staff marks an approved request as ready for pickup.
    public function readyForPickup(User $user, Peminjaman $peminjaman): bool
    {
        return $user->can('sirkulasi.peminjaman.approve')
            && $peminjaman->status === Peminjaman::STATUS_APPROVED;
    }

    // Staff hands over the physical books to the siswa.
    public function handover(User $user, Peminjaman $peminjaman): bool
    {
        return $user->can('sirkulasi.peminjaman.approve')
            && in_array($peminjaman->status, [
                Peminjaman::STATUS_READY_FOR_PICKUP,
                Peminjaman::STATUS_APPROVED,
            ]);
    }
}
