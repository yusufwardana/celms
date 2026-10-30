<?php

namespace App\Http\Controllers\System;

use App\Http\Controllers\Controller;
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    private const PROTECTED_ROLE_NAMES = [
        'super_admin',
        'kepala_perpustakaan',
        'pustakawan',
        'kepala_sekolah',
        'anggota',
    ];

    public function index()
    {
        $roles = Role::with('permissions')->withCount('users')->orderBy('name')->paginate(15);
        $roleLabels = PermissionService::roles();
        $roleDescriptions = PermissionService::roleDescriptions();

        return view('system.roles.index', compact('roles', 'roleLabels', 'roleDescriptions'));
    }

    public function create()
    {
        $permissions = Permission::orderBy('name')->get()->groupBy(function ($p) {
            return explode('.', $p->name)[0] ?? 'lainnya';
        });

        return view('system.roles.create', compact('permissions'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:roles,name'],
            'permissions' => ['array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role = Role::create(['name' => $data['name']]);
        $role->syncPermissions(Permission::whereIn('id', $data['permissions'] ?? [])->get());

        return redirect()->route('system.roles.index')
            ->with('success', 'Role berhasil dibuat.');
    }

    public function edit(int $id)
    {
        $role = Role::findOrFail($id);
        $permissions = Permission::orderBy('name')->get()->groupBy(function ($p) {
            return explode('.', $p->name)[0] ?? 'lainnya';
        });
        $rolePermissionIds = $role->permissions->pluck('id')->all();

        return view('system.roles.edit', compact('role', 'permissions', 'rolePermissionIds'));
    }

    public function update(Request $request, int $id)
    {
        $role = Role::findOrFail($id);

        if (in_array($role->name, self::PROTECTED_ROLE_NAMES, true)) {
            return back()->with('error', 'Role sistem tidak dapat diubah.');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('roles', 'name')->ignore($role->id)],
            'permissions' => ['array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role->update(['name' => $data['name']]);
        $role->syncPermissions(Permission::whereIn('id', $data['permissions'] ?? [])->get());

        return redirect()->route('system.roles.index')
            ->with('success', 'Role berhasil diperbarui.');
    }

    public function destroy(int $id)
    {
        $role = Role::findOrFail($id);

        if (in_array($role->name, self::PROTECTED_ROLE_NAMES, true)) {
            return back()->with('error', 'Role sistem tidak dapat dihapus.');
        }

        if ($role->users()->exists()) {
            return back()->with('error', 'Role yang masih digunakan tidak dapat dihapus.');
        }

        $role->delete();

        return redirect()->route('system.roles.index')
            ->with('success', 'Role berhasil dihapus.');
    }
}
