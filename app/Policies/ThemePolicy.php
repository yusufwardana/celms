<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * ThemePolicy
 *
 * Otorisasi akses ke modul Theme Manager berdasarkan permission menu.
 */
class ThemePolicy
{
    use HandlesAuthorization;

    /**
     * Boleh melihat halaman Theme Manager.
     */
    public function view(User $user): bool
    {
        return $user->can('sistem.theme.view');
    }

    /**
     * Boleh memperbarui / menyimpan tema, upload aset, custom CSS/JS.
     */
    public function update(User $user): bool
    {
        return $user->can('sistem.theme.edit');
    }

    /**
     * Boleh melakukan aksi destruktif (reset, import yang menimpa tema).
     */
    public function manage(User $user): bool
    {
        return $user->can('sistem.theme.edit');
    }
}
