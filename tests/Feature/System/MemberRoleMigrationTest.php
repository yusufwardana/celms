<?php

namespace Tests\Feature\System;

use App\Models\Anggota;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class MemberRoleMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_member_role_is_mapped_to_anggota_without_losing_member_type(): void
    {
        $this->createPermission('dashboard.view');
        $this->createPermission('koleksi.buku.view');
        $this->createPermission('permohonan.katalog.view');
        $this->createPermission('permohonan.katalog.create');

        Role::create(['name' => 'siswa', 'guard_name' => 'web']);

        $user = User::factory()->create();
        $user->assignRole('siswa');
        $anggota = Anggota::factory()->create([
            'user_id' => $user->id,
            'tipe_anggota' => 'siswa',
        ]);

        $this->seed(RolePermissionSeeder::class);

        $this->assertDatabaseHas('roles', ['name' => 'anggota', 'guard_name' => 'web']);
        $this->assertTrue($user->fresh()->hasRole('anggota'));
        $this->assertSame('siswa', $anggota->fresh()->tipe_anggota);
        $this->assertDatabaseHas('anggota', [
            'id' => $anggota->id,
            'user_id' => $user->id,
            'tipe_anggota' => 'siswa',
        ]);
    }

    public function test_seeder_is_idempotent_for_member_role_and_permissions(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->assertSame(1, Role::where('name', 'anggota')->count());
        $this->assertSame(
            Permission::whereIn('name', [
                'dashboard.view',
                'koleksi.buku.view',
                'permohonan.view',
                'permohonan.katalog.view',
                'permohonan.katalog.create',
            ])->count(),
            Role::where('name', 'anggota')->firstOrFail()->permissions()->count()
        );
    }

    public function test_all_legacy_member_types_are_mapped_by_their_profile_type(): void
    {
        $legacyUsers = [];
        foreach (['siswa', 'guru', 'tendik'] as $memberType) {
            Role::firstOrCreate(['name' => $memberType, 'guard_name' => 'web']);
            $user = User::factory()->create();
            $user->assignRole($memberType);
            Anggota::factory()->create([
                'user_id' => $user->id,
                'tipe_anggota' => $memberType,
            ]);
            $legacyUsers[$memberType] = $user;
        }

        $this->seed(RolePermissionSeeder::class);

        foreach ($legacyUsers as $memberType => $user) {
            $this->assertTrue($user->fresh()->hasRole('anggota'));
            $this->assertFalse($user->fresh()->hasRole($memberType));
        }
    }

    private function createPermission(string $name): Permission
    {
        return Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }
}
