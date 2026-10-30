<?php

namespace Tests\Feature;

use App\Models\Buku;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * RBAC Hardening — BUG-801 (role CRUD permission separation) + BUG-802 (policies).
 *
 * Routes role: index/create/edit => sistem.role.view; store/update/destroy => sistem.role.manage.
 */
class RbacHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $permissions): User
    {
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $user = User::factory()->create();
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function superAdmin(): User
    {
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('super_admin');

        return $user;
    }

    // ---- BUG-801 ROLES ----

    public function test_role_view_permission_can_access_role_listing(): void
    {
        $this->actingAs($this->userWith(['sistem.role.view']))
            ->get(route('system.roles.index'))
            ->assertOk();
    }

    public function test_role_view_only_cannot_store_role(): void
    {
        $this->actingAs($this->userWith(['sistem.role.view']))
            ->post(route('system.roles.store'), ['name' => 'baru'])
            ->assertForbidden();

        $this->assertDatabaseMissing('roles', ['name' => 'baru']);
    }

    public function test_role_view_only_cannot_update_role(): void
    {
        $role = Role::create(['name' => 'editable', 'guard_name' => 'web']);

        $this->actingAs($this->userWith(['sistem.role.view']))
            ->put(route('system.roles.update', $role->id), ['name' => 'diubah'])
            ->assertForbidden();

        $this->assertDatabaseHas('roles', ['name' => 'editable']);
    }

    public function test_role_view_only_cannot_delete_role(): void
    {
        $role = Role::create(['name' => 'hapus', 'guard_name' => 'web']);

        $this->actingAs($this->userWith(['sistem.role.view']))
            ->delete(route('system.roles.destroy', $role->id))
            ->assertForbidden();

        $this->assertDatabaseHas('roles', ['name' => 'hapus']);
    }

    public function test_role_manage_can_store_role(): void
    {
        $this->actingAs($this->userWith(['sistem.role.view', 'sistem.role.manage']))
            ->post(route('system.roles.store'), ['name' => 'baru'])
            ->assertRedirect(route('system.roles.index'));

        $this->assertDatabaseHas('roles', ['name' => 'baru']);
    }

    public function test_super_admin_retains_role_access(): void
    {
        $this->actingAs($this->superAdmin())
            ->post(route('system.roles.store'), ['name' => 'oleh_super'])
            ->assertRedirect(route('system.roles.index'));

        $this->assertDatabaseHas('roles', ['name' => 'oleh_super']);
    }

    public function test_unauthorized_user_gets_403_on_roles(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('system.roles.index'))
            ->assertForbidden();
    }

    // ---- BUG-802 POLICIES ----

    public function test_buku_policy_allows_authorized_and_denies_unauthorized(): void
    {
        $allowed = $this->userWith(['koleksi.buku.view']);
        $this->assertTrue($allowed->can('viewAny', Buku::class));

        $denied = User::factory()->create();
        $this->assertFalse($denied->can('viewAny', Buku::class));
    }

    public function test_user_policy_manage_gates_mutation(): void
    {
        $viewer = $this->userWith(['sistem.user.view']);
        $this->assertTrue($viewer->can('viewAny', User::class));
        $this->assertFalse($viewer->can('create', User::class));

        $manager = $this->userWith(['sistem.user.view', 'sistem.user.manage']);
        $this->assertTrue($manager->can('create', User::class));
    }

    public function test_role_policy_manage_gates_mutation(): void
    {
        $viewer = $this->userWith(['sistem.role.view']);
        $this->assertTrue($viewer->can('viewAny', Role::class));
        $this->assertFalse($viewer->can('create', Role::class));

        $manager = $this->userWith(['sistem.role.view', 'sistem.role.manage']);
        $this->assertTrue($manager->can('create', Role::class));
    }

    // ---- BUG-803 REGRESSION ----

    public function test_non_super_admin_cannot_assign_super_admin(): void
    {
        $superRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $manager = $this->userWith(['sistem.user.view', 'sistem.user.manage']);

        $this->actingAs($manager)
            ->from(route('system.users.create'))
            ->post(route('system.users.store'), [
                'name' => 'Escalate',
                'email' => 'escalate@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => $superRole->id,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'escalate@example.com']);
    }

    public function test_super_admin_can_assign_super_admin(): void
    {
        $superRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $this->actingAs($this->superAdmin())
            ->post(route('system.users.store'), [
                'name' => 'NewSuper',
                'email' => 'newsuper@example.com',
                'password' => 'password123',
                'password_confirmation' => 'password123',
                'role' => $superRole->id,
            ])
            ->assertRedirect(route('system.users.index'));

        $created = User::where('email', 'newsuper@example.com')->first();
        $this->assertNotNull($created);
        $this->assertTrue($created->hasRole('super_admin'));
    }
}
