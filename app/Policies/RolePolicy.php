<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Spatie\Permission\Models\Role;

/**
 * RolePolicy
 *
 * Defense-in-depth untuk modul Role. Routes sudah dilindungi
 * permission sistem.role.view/create/edit/delete di routes/modules/system.php.
 *
 * Proteksi role super_admin (tidak dapat diubah/dihapus) tetap ditegakkan di
 * RoleController::update() dan destroy(). Super Admin lolos otomatis via
 * Gate::before.
 */
class RolePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('sistem.role.view');
    }

    public function view(User $user, Role $role): bool
    {
        return $user->can('sistem.role.view');
    }

    public function create(User $user): bool
    {
        return $user->can('sistem.role.create') || $user->can('sistem.role.manage');
    }

    public function update(User $user, Role $role): bool
    {
        return $user->can('sistem.role.edit') || $user->can('sistem.role.manage');
    }

    public function delete(User $user, Role $role): bool
    {
        return $user->can('sistem.role.delete') || $user->can('sistem.role.manage');
    }
}
