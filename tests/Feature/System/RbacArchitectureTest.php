<?php

namespace Tests\Feature\System;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RbacArchitectureTest extends TestCase
{
    use RefreshDatabase;

    public function test_last_super_admin_cannot_be_demoted(): void
    {
        $superAdminRole = Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
        $replacementRole = Role::create(['name' => 'pustakawan', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole($superAdminRole);

        $response = $this->actingAs($admin)->put(route('system.users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => $replacementRole->id,
        ]);

        $response->assertSessionHas('error');
        $this->assertTrue($admin->fresh()->hasRole('super_admin'));
    }

    public function test_system_role_cannot_be_deleted_through_direct_request(): void
    {
        $role = Role::create(['name' => 'kepala_sekolah', 'guard_name' => 'web']);
        $adminRole = Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
        $admin = User::factory()->create();
        $admin->assignRole($adminRole);

        $this->actingAs($admin)
            ->delete(route('system.roles.destroy', $role))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('roles', ['id' => $role->id, 'name' => 'kepala_sekolah']);
    }

    public function test_kepala_sekolah_cannot_mutate_system_settings(): void
    {
        $permission = Permission::create(['name' => 'sistem.setting.view', 'guard_name' => 'web']);
        $role = Role::create(['name' => 'kepala_sekolah', 'guard_name' => 'web']);
        $role->givePermissionTo($permission);
        $principal = User::factory()->create();
        $principal->assignRole($role);

        $this->actingAs($principal)
            ->post(route('system.settings.update'), [
                'group' => 'app',
                'settings' => ['nama_aplikasi' => 'Tidak boleh'],
            ])
            ->assertForbidden();
    }
}
