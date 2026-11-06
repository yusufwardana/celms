<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class FirstLoginPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_flagged_user_is_redirected_until_password_is_changed(): void
    {
        $permission = Permission::findOrCreate('dashboard.view');
        $user = User::factory()->create([
            'password' => Hash::make('temporary'),
            'must_change_password' => true,
        ]);
        $user->givePermissionTo($permission);

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('password.change'));
        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_flagged_user_can_change_password_and_return_to_dashboard(): void
    {
        $permission = Permission::findOrCreate('dashboard.view');
        $user = User::factory()->create([
            'password' => Hash::make('temporary'),
            'must_change_password' => true,
        ]);
        $user->givePermissionTo($permission);

        $this->actingAs($user)->get('/password/change')->assertOk();
        $this->actingAs($user)->post('/password/change', [
            'current_password' => 'temporary',
            'password' => 'new-secret',
            'password_confirmation' => 'new-secret',
        ])->assertRedirect('/dashboard');

        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertTrue(Hash::check('new-secret', $user->fresh()->password));
    }
}
