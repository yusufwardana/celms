<?php

namespace Tests\Feature\System;

use App\Models\User;
use App\Services\MemberRolePreflightService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class MemberRolePreflightTest extends TestCase
{
    use RefreshDatabase;

    public function test_preflight_blocks_without_backup_confirmation_and_audit_report(): void
    {
        $role = Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
        User::factory()->create()->assignRole($role);

        $result = app(MemberRolePreflightService::class)->inspect('devlib_test', false, null);

        $this->assertFalse($result['ready']);
        $this->assertContains('Konfirmasi backup operator belum diberikan.', $result['reasons']);
        $this->assertContains('Audit report belum tersedia.', $result['reasons']);
    }

    public function test_preflight_passes_only_for_matching_database_with_backup_and_report(): void
    {
        $role = Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
        User::factory()->create()->assignRole($role);

        $report = tempnam(sys_get_temp_dir(), 'devlib-audit-');
        file_put_contents($report, json_encode([
            'meta' => ['read_only' => true],
            'summary' => ['manual_review' => 0],
        ]));

        $runtimeReport = tempnam(sys_get_temp_dir(), 'devlib-runtime-');
        file_put_contents($runtimeReport, json_encode([
            'meta' => ['read_only' => true],
            'summary' => ['authorization_legacy' => 0],
        ]));

        $result = app(MemberRolePreflightService::class)->inspect(DB::getDatabaseName(), true, $report, $runtimeReport);

        $this->assertTrue($result['ready']);
        unlink($report);
        unlink($runtimeReport);
    }
}
