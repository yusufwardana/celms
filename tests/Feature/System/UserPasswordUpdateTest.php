<?php

namespace Tests\Feature\System;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserPasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_updating_password_redirects_with_specific_success_message_and_changes_hash(): void
    {
        $admin = $this->adminWithUserManagementPermissions();
        $target = User::factory()->create(['password' => Hash::make('password-lama')]);
        $role = Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'web']);

        $response = $this->actingAs($admin)->put(route('system.users.update', $target->id), [
            'name' => $target->name,
            'email' => $target->email,
            'role' => (string) $role->id,
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ]);

        $response->assertRedirect(route('system.users.index'))
            ->assertSessionHas('success', 'Password user berhasil diperbarui.');

        $this->assertTrue(Hash::check('password-baru', $target->fresh()->password));
    }

    public function test_password_confirmation_must_match(): void
    {
        $admin = $this->adminWithUserManagementPermissions();
        $target = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'web']);

        $this->actingAs($admin)->put(route('system.users.update', $target->id), [
            'name' => $target->name,
            'email' => $target->email,
            'role' => (string) $role->id,
            'password' => 'password-baru',
            'password_confirmation' => 'berbeda',
        ])->assertSessionHasErrors('password');
    }

    public function test_short_password_uses_a_human_readable_indonesian_message(): void
    {
        $admin = $this->adminWithUserManagementPermissions();
        $target = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'web']);

        $this->actingAs($admin)->put(route('system.users.update', $target->id), [
            'name' => $target->name,
            'email' => $target->email,
            'role' => (string) $role->id,
            'password' => '123',
            'password_confirmation' => '123',
        ])->assertSessionHasErrors([
            'password' => 'Password baru minimal 8 karakter.',
        ]);
    }

    public function test_empty_password_keeps_the_existing_password(): void
    {
        $admin = $this->adminWithUserManagementPermissions();
        $target = User::factory()->create(['password' => Hash::make('password-lama')]);
        $role = Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'web']);
        $oldHash = $target->password;

        $this->actingAs($admin)->put(route('system.users.update', $target->id), [
            'name' => $target->name,
            'email' => $target->email,
            'role' => (string) $role->id,
            'password' => '',
            'password_confirmation' => '',
        ])->assertRedirect(route('system.users.index'));

        $this->assertSame($oldHash, $target->fresh()->password);
    }

    public function test_user_index_renders_password_success_message(): void
    {
        $admin = $this->adminWithUserManagementPermissions();

        $this->actingAs($admin)
            ->withSession(['success' => 'Password user berhasil diperbarui.'])
            ->get(route('system.users.index'))
            ->assertOk()
            ->assertSee('Password user berhasil diperbarui.');
    }

    public function test_updating_user_with_role_id_synchronizes_the_selected_role(): void
    {
        $admin = $this->adminWithUserManagementPermissions();
        $target = User::factory()->create();
        $role = Role::firstOrCreate(['name' => 'guru', 'guard_name' => 'web']);

        $this->actingAs($admin)
            ->put(route('system.users.update', $target->id), [
                'name' => $target->name,
                'email' => $target->email,
                'role' => (string) $role->id,
            ])
            ->assertRedirect(route('system.users.index'));

        $this->assertTrue($target->fresh()->hasRole('guru'));
    }

    public function test_creating_user_with_role_id_synchronizes_the_selected_role(): void
    {
        $admin = $this->adminWithUserManagementPermissions();
        $role = Role::firstOrCreate(['name' => 'kepala_perpustakaan', 'guard_name' => 'web']);

        $this->actingAs($admin)
            ->post(route('system.users.store'), [
                'name' => 'Pengguna Baru',
                'email' => 'pengguna-baru@example.test',
                'password' => 'password-baru',
                'password_confirmation' => 'password-baru',
                'role' => (string) $role->id,
            ])
            ->assertRedirect(route('system.users.index'));

        $this->assertTrue(User::where('email', 'pengguna-baru@example.test')->firstOrFail()->hasRole('kepala_perpustakaan'));
    }

    private function adminWithUserManagementPermissions(): User
    {
        $permissions = ['sistem.user.view', 'sistem.user.edit', 'sistem.user.create'];
        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $admin = User::factory()->create();
        $admin->givePermissionTo($permissions);

        return $admin;
    }
}
