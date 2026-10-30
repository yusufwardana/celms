<?php

namespace App\Policies;

use App\Models\Eksemplar;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class EksemplarPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('koleksi.buku.view');
    }

    public function view(User $user, Eksemplar $eksemplar): bool
    {
        return $user->can('koleksi.buku.view');
    }

    public function create(User $user): bool
    {
        return $user->can('koleksi.buku.create');
    }

    public function update(User $user, Eksemplar $eksemplar): bool
    {
        return $user->can('koleksi.buku.edit');
    }

    public function delete(User $user, Eksemplar $eksemplar): bool
    {
        return $user->can('koleksi.buku.delete');
    }
}
