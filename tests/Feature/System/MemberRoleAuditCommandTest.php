<?php

namespace Tests\Feature\System;

use App\Models\Anggota;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Role;

class MemberRoleAuditCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_command_returns_json_without_changing_database(): void
    {
        foreach (['siswa', 'guru', 'tendik', 'anggota', 'pustakawan'] as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        $user = User::factory()->create();
        $user->assignRole(['tendik', 'pustakawan']);
        Anggota::factory()->create(['user_id' => $user->id, 'tipe_anggota' => 'tendik']);
        $roleCount = Role::count();
        $userCount = User::count();

        $result = $this->artisan('devlib:audit-member-roles', ['--json' => true]);
        $this->assertSame(1, $result->run());
        $this->assertSame($roleCount, Role::count());
        $this->assertSame($userCount, User::count());
    }

    public function test_legacy_user_without_member_profile_is_reported_as_manual_review(): void
    {
        $role = Role::firstOrCreate(['name' => 'siswa', 'guard_name' => 'web']);
        User::factory()->create()->assignRole($role);

        $exitCode = Artisan::call('devlib:audit-member-roles', ['--json' => true]);
        $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(1, $exitCode);
        $this->assertSame(1, $payload['summary']['legacy_without_member_profile']);
        $this->assertSame(1, $payload['summary']['manual_review']);
    }
}
