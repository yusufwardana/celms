<?php

namespace App\Policies;

use App\Models\Inventaris;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class InventarisPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('koleksi.inventaris.view');
    }

    public function view(User $user, Inventaris $inventaris): bool
    {
        return $user->can('koleksi.inventaris.view');
    }

    public function create(User $user): bool
    {
        return $user->can('koleksi.inventaris.create');
    }

    public function update(User $user, Inventaris $inventaris): bool
    {
        return $user->can('koleksi.inventaris.edit');
    }

    public function delete(User $user, Inventaris $inventaris): bool
    {
        return $user->can('koleksi.inventaris.delete');
    }
}