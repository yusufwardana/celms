<?php

namespace App\Policies;

use App\Models\RakLokasi;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class RakLokasiPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('koleksi.rak.view');
    }

    public function view(User $user, RakLokasi $rak): bool
    {
        return $user->can('koleksi.rak.view');
    }

    public function create(User $user): bool
    {
        return $user->can('koleksi.rak.create');
    }

    public function update(User $user, RakLokasi $rak): bool
    {
        return $user->can('koleksi.rak.edit');
    }

    public function delete(User $user, RakLokasi $rak): bool
    {
        return $user->can('koleksi.rak.delete');
    }
}
