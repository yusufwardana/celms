<?php

namespace App\Policies;

use App\Models\Penulis;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class PenulisPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('koleksi.penulis.view');
    }

    public function view(User $user, Penulis $penulis): bool
    {
        return $user->can('koleksi.penulis.view');
    }

    public function create(User $user): bool
    {
        return $user->can('koleksi.penulis.create');
    }

    public function update(User $user, Penulis $penulis): bool
    {
        return $user->can('koleksi.penulis.edit');
    }

    public function delete(User $user, Penulis $penulis): bool
    {
        return $user->can('koleksi.penulis.delete');
    }
}