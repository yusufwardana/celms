<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

/**
 * UserPolicy
 *
 * Defense-in-depth untuk modul User. Routes sudah dilindungi
 * permission:sistem.user.view (read) dan permission per aksi
 * di routes/modules/system.php. Policy ini
 * memetakan permission yang sama agar pengecekan via $this->authorize()
 * atau @can konsisten.
 *
 * PENTING (BUG-803): Policy ini TIDAK menggantikan
 * UserController::guardSuperAdminAssignment(). Pencegahan eskalasi
 * (non-super_admin tidak boleh assign role super_admin) tetap ditegakkan
 * di controller. Super Admin lolos otomatis via Gate::before.
 */
class UserPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('sistem.user.view');
    }

    public function view(User $user, User $model): bool
    {
        return $user->can('sistem.user.view');
    }

    public function create(User $user): bool
    {
        return $user->can('sistem.user.create') || $user->can('sistem.user.manage');
    }

    public function update(User $user, User $model): bool
    {
        return $user->can('sistem.user.edit') || $user->can('sistem.user.manage');
    }

    public function delete(User $user, User $model): bool
    {
        return $user->can('sistem.user.delete') || $user->can('sistem.user.manage');
    }
}
