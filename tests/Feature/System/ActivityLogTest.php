<?php

namespace Tests\Feature\System;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_log_requires_view_permission(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('system.activity-log.index'))
            ->assertForbidden();
    }

    public function test_activity_log_lists_records_and_applies_filters(): void
    {
        $user = $this->authorizedUser();
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'updated',
            'model_type' => 'App\\Models\\Buku',
            'model_id' => 10,
            'before_data' => ['judul' => 'Lama'],
            'after_data' => ['judul' => 'Baru'],
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
        ]);
        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'created',
            'model_type' => 'App\\Models\\Anggota',
            'model_id' => 11,
        ]);

        $this->actingAs($user)
            ->get(route('system.activity-log.index', ['action' => 'updated']))
            ->assertOk()
            ->assertViewIs('system.activity-log.index')
            ->assertSee('App\\Models\\Buku')
            ->assertSee('Lama')
            ->assertDontSee('App\\Models\\Anggota');
    }

    private function authorizedUser(): User
    {
        Permission::findOrCreate('sistem.activity_log.view', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('sistem.activity_log.view');

        return $user;
    }
}
