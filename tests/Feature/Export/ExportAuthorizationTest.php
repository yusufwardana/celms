<?php

namespace Tests\Feature\Export;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Batch 19 regression: locks export endpoint authorization so member PII
 * and master-data exports cannot be reached without the correct permission.
 * Prevents the classic "hidden button removed but endpoint still open" bypass.
 */
class ExportAuthorizationTest extends TestCase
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

    public function test_anggota_export_blocked_without_permission(): void
    {
        // Authenticated but permission-less user must not reach the member PII export.
        $this->actingAs($this->userWith(['dashboard.view']))
            ->get(route('anggota.export'))
            ->assertForbidden();
    }

    public function test_anggota_export_allowed_for_super_admin(): void
    {
        $response = $this->actingAs($this->superAdmin())
            ->get(route('anggota.export'));

        $response->assertOk()->assertDownload();
    }

    public function test_inventaris_export_blocked_without_permission(): void
    {
        $this->actingAs($this->userWith(['dashboard.view']))
            ->get(route('koleksi.inventaris.export'))
            ->assertForbidden();
    }

    public function test_denda_export_blocked_without_permission(): void
    {
        $this->actingAs($this->userWith(['dashboard.view']))
            ->get(route('sirkulasi.denda.export'))
            ->assertForbidden();
    }

    public function test_gls_export_blocked_without_permission(): void
    {
        $this->actingAs($this->userWith(['dashboard.view']))
            ->get(route('gls.export'))
            ->assertForbidden();
    }

    public function test_export_endpoints_require_authentication(): void
    {
        // auth-only route redirects guests to login
        $this->get(route('anggota.export'))->assertRedirect(route('login'));

        // Authenticated policy-guarded route redirects guests to login before policy evaluation.
        $this->get(route('koleksi.inventaris.export'))->assertRedirect(route('login'));
    }
}
