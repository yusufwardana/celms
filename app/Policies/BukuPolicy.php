<?php

namespace App\Policies;

use App\Models\Buku;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * BukuPolicy
 *
 * Master data Buku memakai authorization berbasis Policy (`can:` middleware
 * pada routes/modules/koleksi.php). Permission mengikuti konvensi menu
 * koleksi.buku.* dari MenuPermissionSeeder. Export/print TIDAK termasuk di
 * sini — sudah dipisah sebagai menu:koleksi.buku.export_pdf / export_excel /
 * print (BUG-501/502) dan tidak boleh digabung ke CRUD.
 *
 * Super Admin lolos otomatis via Gate::before di AppServiceProvider.
 */
class BukuPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('koleksi.buku.view');
    }

    public function view(User $user, Buku $buku): bool
    {
        return $user->can('koleksi.buku.view');
    }

    public function create(User $user): bool
    {
        return $user->can('koleksi.buku.create');
    }

    public function update(User $user, Buku $buku): bool
    {
        return $user->can('koleksi.buku.edit');
    }

    public function delete(User $user, Buku $buku): bool
    {
        return $user->can('koleksi.buku.delete');
    }
}
