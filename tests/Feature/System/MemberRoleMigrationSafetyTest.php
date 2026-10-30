<?php

namespace Tests\Feature\System;

use App\Models\Anggota;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Role;

class MemberRoleMigrationSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_preserves_operational_roles_and_member_data(): void
    {
        $legacy = Role::create(['name' => 'tendik', 'guard_name' => 'web']);
        $operational = Role::create(['name' => 'pustakawan', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole([$legacy, $operational]);
        $member = Anggota::factory()->create([
            'user_id' => $user->id,
            'tipe_anggota' => 'tendik',
        ]);

        $migration = require base_path('database/migrations/2026_09_11_120001_migrate_legacy_member_roles_to_anggota.php');
        $migration->up();

        $freshUser = $user->fresh();
        $this->assertTrue($freshUser->hasRole('anggota'));
        $this->assertTrue($freshUser->hasRole('pustakawan'));
        $this->assertFalse($freshUser->hasRole('tendik'));
        $this->assertSame('tendik', $member->fresh()->tipe_anggota);
        $this->assertDatabaseHas('roles', ['name' => 'tendik']);

        $migration->up();
        $this->assertSame(1, Role::where('name', 'anggota')->count());
        $this->assertTrue($freshUser->fresh()->hasRole('pustakawan'));
    }
}
