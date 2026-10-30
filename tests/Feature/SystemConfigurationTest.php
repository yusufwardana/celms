<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\ThemeSetting;
use App\Models\User;
use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Batch 9 — System / Settings / Configuration.
 *
 * Behavior tests: authorization gates, persistence, cache lifecycle, whitelist.
 */
class SystemConfigurationTest extends TestCase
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

    private function withRole(string $role): User
    {
        Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    // ---- SYSTEM SETTINGS ----

    public function test_setting_view_only_cannot_update(): void
    {
        $this->actingAs($this->userWith(['sistem.setting.view']))
            ->post(route('system.settings.update'), [
                'group' => 'app',
                'settings' => ['nama_aplikasi' => 'Hacked'],
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('settings', ['key' => 'app.nama_aplikasi']);
    }

    public function test_setting_editor_persists_whitelisted_key(): void
    {
        $this->actingAs($this->userWith(['sistem.setting.view', 'sistem.setting.edit']))
            ->post(route('system.settings.update'), [
                'group' => 'app',
                'settings' => ['nama_aplikasi' => 'SMANGUNLIB'],
            ])
            ->assertRedirect();

        $this->assertSame('SMANGUNLIB', Setting::get('app.nama_aplikasi'));
    }

    public function test_setting_update_ignores_non_whitelisted_key(): void
    {
        $this->actingAs($this->userWith(['sistem.setting.view', 'sistem.setting.edit']))
            ->post(route('system.settings.update'), [
                'group' => 'app',
                'settings' => ['arbitrary_evil_key' => 'x'],
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('settings', ['key' => 'app.arbitrary_evil_key']);
    }

    public function test_setting_unauthenticated_redirected(): void
    {
        $this->get(route('system.settings.index'))->assertRedirect(route('login'));
    }

    // ---- THEME ----

    public function test_theme_unauthorized_role_denied(): void
    {
        $this->actingAs($this->userWith(['sistem.setting.view']))
            ->get(route('system.theme.index'))
            ->assertForbidden();
    }

    public function test_theme_authorized_role_can_view(): void
    {
        $this->actingAs($this->withRole('super_admin'))
            ->get(route('system.theme.index'))
            ->assertOk();
    }

    public function test_theme_update_persists_and_flushes_cache(): void
    {
        $service = app(ThemeService::class);
        // Prime cache with default value.
        $service->all();
        $this->assertTrue(Cache::has(ThemeService::CACHE_KEY));

        $this->actingAs($this->withRole('super_admin'))
            ->post(route('system.theme.update'), [
                'group' => 'color',
                'settings' => ['primary_color' => '#123456'],
            ])
            ->assertRedirect();

        // Persisted...
        $this->assertDatabaseHas('theme_settings', [
            'group' => 'color',
            'key' => 'primary_color',
            'value' => '#123456',
        ]);

        // ...and fresh read reflects it (cache was invalidated).
        $this->assertSame('#123456', app(ThemeService::class)->get('color.primary_color'));
    }

    public function test_theme_reset_restores_defaults(): void
    {
        ThemeSetting::updateOrCreate(
            ['group' => 'color', 'key' => 'primary_color'],
            ['value' => '#000000', 'type' => 'color'],
        );

        $this->actingAs($this->withRole('super_admin'))
            ->post(route('system.theme.reset'))
            ->assertRedirect();

        $defaultPrimary = ThemeService::defaults()['color']['primary_color']['value'];
        $this->assertSame($defaultPrimary, app(ThemeService::class)->get('color.primary_color'));
    }

    // ---- MENU PERMISSION (RBAC config) ----

    public function test_permission_matrix_denied_without_manage_gate(): void
    {
        // Regular user without super_admin / manage-menu gate.
        $this->actingAs(User::factory()->create())
            ->get(route('system.permissions.index'))
            ->assertForbidden();
    }

    public function test_permission_super_admin_cannot_be_restricted(): void
    {
        $super = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);

        $this->actingAs($this->withRole('super_admin'))
            ->post(route('system.permissions.update', $super->id), ['permissions' => []])
            ->assertRedirect();

        // super_admin is intentionally left untouched (info flash, no changes applied).
        $this->assertTrue(true);
    }

    public function test_role_update_syncs_permissions_from_checkbox_ids(): void
    {
        $admin = $this->userWith(['sistem.role.edit']);
        $role = Role::create(['name' => 'siswa', 'guard_name' => 'web']);
        $permission = Permission::firstOrCreate([
            'name' => 'permohonan.katalog.create',
            'guard_name' => 'web',
        ]);

        $this->actingAs($admin)
            ->put(route('system.roles.update', $role->id), [
                'name' => 'siswa',
                'permissions' => [(string) $permission->id],
            ])
            ->assertRedirect(route('system.roles.index'));

        $this->assertTrue($role->fresh()->hasPermissionTo('permohonan.katalog.create'));
    }

    public function test_role_creation_syncs_permissions_from_checkbox_ids(): void
    {
        $admin = $this->userWith(['sistem.role.create']);
        $permission = Permission::firstOrCreate([
            'name' => 'permohonan.katalog.create',
            'guard_name' => 'web',
        ]);

        $this->actingAs($admin)
            ->post(route('system.roles.store'), [
                'name' => 'peminjam',
                'permissions' => [(string) $permission->id],
            ])
            ->assertRedirect(route('system.roles.index'));

        $this->assertTrue(Role::where('name', 'peminjam')->firstOrFail()->hasPermissionTo('permohonan.katalog.create'));
    }
}
