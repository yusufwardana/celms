<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * BUG-16-001 regression: changing/resetting a user's password must rotate the
 * remember_token so stolen remember-me cookies are invalidated.
 */
class PasswordResetTokenRotationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        Permission::findOrCreate('sistem.user.manage', 'web');
        $admin = User::factory()->create();
        $admin->givePermissionTo('sistem.user.manage');

        return $admin;
    }

    public function test_reset_password_rotates_remember_token(): void
    {
        $target = User::factory()->create(['remember_token' => 'stale-token-123']);

        $this->actingAs($this->admin())
            ->post(route('system.users.reset-password', $target->id), [
                'password' => 'new-secret-pass',
                'password_confirmation' => 'new-secret-pass',
            ])
            ->assertRedirect(route('system.users.index'));

        $this->assertNotSame('stale-token-123', $target->fresh()->remember_token);
        $this->assertTrue(\Hash::check('new-secret-pass', $target->fresh()->password));
    }

    public function test_update_with_new_password_rotates_remember_token(): void
    {
        $target = User::factory()->create(['remember_token' => 'stale-token-456']);
        $role = Role::findOrCreate('anggota', 'web');

        $this->actingAs($this->admin())
            ->put(route('system.users.update', $target->id), [
                'name' => 'Updated Name',
                'email' => $target->email,
                'role' => $role->id,
                'password' => 'another-secret',
                'password_confirmation' => 'another-secret',
            ])
            ->assertRedirect(route('system.users.index'));

        $this->assertNotSame('stale-token-456', $target->fresh()->remember_token);
    }

    public function test_update_without_password_keeps_remember_token(): void
    {
        $target = User::factory()->create(['remember_token' => 'keep-this-token']);
        $role = Role::findOrCreate('anggota', 'web');

        $this->actingAs($this->admin())
            ->put(route('system.users.update', $target->id), [
                'name' => 'Updated Name',
                'email' => $target->email,
                'role' => $role->id,
            ])
            ->assertRedirect(route('system.users.index'));

        $this->assertSame('keep-this-token', $target->fresh()->remember_token);
    }

    public function test_reset_password_denied_without_permission(): void
    {
        $target = User::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('system.users.reset-password', $target->id), [
                'password' => 'new-secret-pass',
                'password_confirmation' => 'new-secret-pass',
            ])
            ->assertForbidden();
    }
}
