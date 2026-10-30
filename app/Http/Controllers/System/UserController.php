<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index()
    {
        $users = User::with('roles')->withTrashed()->paginate(15);

        return view('system.users.index', compact('users'));
    }

    public function create()
    {
        $roles = Role::orderBy('name')->get();

        return view('system.users.create', compact('roles'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', 'exists:roles,id'],
        ]);

        $this->guardSuperAdminAssignment($data['role']);
        $role = Role::findOrFail($data['role']);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        $user->syncRoles([$role]);

        return redirect()->route('system.users.index')
            ->with('success', 'User berhasil dibuat.');
    }

    public function edit(int $id)
    {
        $user = User::withTrashed()->findOrFail($id);
        $roles = Role::orderBy('name')->get();

        return view('system.users.edit', compact('user', 'roles'));
    }

    public function update(Request $request, int $id)
    {
        $user = User::withTrashed()->findOrFail($id);

        $data = $request->validate(
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
                'role' => ['required', 'exists:roles,id'],
                'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            ],
            [
                'password.min' => 'Password baru minimal 8 karakter.',
                'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
            ],
        );

        $updateData = [
            'name' => $data['name'],
            'email' => $data['email'],
        ];

        if (! empty($data['password'])) {
            $updateData['password'] = Hash::make($data['password']);
        }

        $this->guardSuperAdminAssignment($data['role']);
        $role = Role::findOrFail($data['role']);

        if ($user->hasRole('super_admin')
            && $role->name !== 'super_admin'
            && User::role('super_admin')->whereKeyNot($user->id)->count() === 0) {
            return back()->with('error', 'Tidak dapat menurunkan super admin terakhir.');
        }

        $user->update($updateData);

        if (! empty($data['password'])) {
            // BUG-16-001: rotate remember_token (not mass-assignable) so existing
            // remember-me cookies are invalidated when the password changes.
            $user->setRememberToken(Str::random(60));
            $user->save();
        }

        $user->syncRoles([$role]);

        return redirect()->route('system.users.index')
            ->with('success', ! empty($data['password'])
                ? 'Password user berhasil diperbarui.'
                : 'Data user berhasil diperbarui.');
    }

    /**
     * Cegah eskalasi hak akses: hanya super_admin yang boleh memberikan
     * role super_admin ke akun mana pun (BUG-803).
     */
    private function guardSuperAdminAssignment(int|string $roleId): void
    {
        $role = Role::find($roleId);

        if ($role !== null && $role->name === 'super_admin' && ! auth()->user()->hasRole('super_admin')) {
            abort(403, 'Hanya Super Admin yang dapat memberikan role Super Admin.');
        }
    }

    public function destroy(int $id)
    {
        $user = User::findOrFail($id);

        if ($user->id === auth()->id()) {
            return back()->with('error', 'Tidak dapat menghapus akun sendiri.');
        }

        if ($user->hasRole('super_admin') && User::role('super_admin')->count() <= 1) {
            return back()->with('error', 'Tidak dapat menghapus super admin terakhir.');
        }

        $user->delete();

        return redirect()->route('system.users.index')
            ->with('success', 'User berhasil dihapus.');
    }

    public function resetPassword(Request $request, int $id)
    {
        $user = User::withTrashed()->findOrFail($id);

        $data = $request->validate(
            ['password' => ['required', 'string', 'min:8', 'confirmed']],
            [
                'password.min' => 'Password baru minimal 8 karakter.',
                'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
            ],
        );

        $user->update(['password' => Hash::make($data['password'])]);

        // BUG-16-001: rotate remember_token (not mass-assignable) to invalidate
        // stale remember-me cookies for the target account.
        $user->setRememberToken(Str::random(60));
        $user->save();

        return redirect()->route('system.users.index')
            ->with('success', 'Password user berhasil direset.');
    }
}
