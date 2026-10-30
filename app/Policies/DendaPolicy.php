<?php

namespace App\Policies;

use App\Models\Denda;
use App\Models\User;

class DendaPolicy
{
    /**
     * Lihat daftar denda.
     */
    public function view(User $user): bool
    {
        return $user->hasPermissionTo('sirkulasi.denda.view');
    }

    /**
     * Lihat detail denda.
     */
    public function viewDetail(User $user, Denda $denda): bool
    {
        if ($user->hasPermissionTo('sirkulasi.denda.view')) {
            return true;
        }

        return $user->anggota?->id === $denda->anggota_id;
    }

    /**
     * Bayar atau waive denda.
     */
    public function approve(User $user, Denda $denda): bool
    {
        return $user->hasPermissionTo('sirkulasi.denda.approve');
    }

    /**
     * Export data denda.
     */
    public function exportExcel(User $user): bool
    {
        return $user->hasPermissionTo('sirkulasi.denda.export_excel')
            || $user->hasPermissionTo('sirkulasi.denda.print');
    }
}
