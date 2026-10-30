<?php

namespace App\Policies;

use App\Models\Penerbit;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PenerbitPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('koleksi.penerbit.view');
    }

    public function view(User $user, Penerbit $penerbit): bool
    {
        return $user->can('koleksi.penerbit.view');
    }

    public function create(User $user): bool
    {
        return $user->can('koleksi.penerbit.create');
    }

    public function update(User $user, Penerbit $penerbit): bool
    {
        return $user->can('koleksi.penerbit.edit');
    }

    public function delete(User $user, Penerbit $penerbit): bool
    {
        return $user->can('koleksi.penerbit.delete');
    }
}