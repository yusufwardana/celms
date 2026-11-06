<?php

namespace Tests\Feature\System;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PermissionAuditViewTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->actingAs($user);

        return $user;
    }

    public function test_admin_can_view_empty_permission_audit(): void
    {
        $this->admin();
        $this->get(route('system.permissions.audit'))->assertOk()->assertSee('Audit Hak Akses')->assertSee('Belum ada perubahan hak akses.');
    }

    public function test_permission_changes_are_listed_and_unrelated_logs_excluded(): void
    {
        $admin = $this->admin();
        AuditLog::create(['user_id' => $admin->id, 'action' => 'update_menu_permission', 'model_type' => 'permission:simulasi', 'model_id' => 1, 'after_data' => ['name' => '<script>alert(1)</script>']]);
        AuditLog::create(['user_id' => $admin->id, 'action' => 'created', 'model_type' => 'UNRELATED-MODEL', 'model_id' => 2]);
        $this->get(route('system.permissions.audit'))->assertOk()->assertSee('update_menu_permission')->assertSee($admin->name)->assertSee('<script>alert(1)')->assertDontSee('<script>alert(1)', false)->assertDontSee('UNRELATED-MODEL');
    }

    public function test_regular_user_cannot_view_permission_audit(): void
    {
        $this->actingAs(User::factory()->create())->get(route('system.permissions.audit'))->assertForbidden();
    }
}
