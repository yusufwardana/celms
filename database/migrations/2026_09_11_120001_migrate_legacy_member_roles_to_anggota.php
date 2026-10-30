<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('member_role_migration_snapshots')) {
            Schema::create('member_role_migration_snapshots', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->unsignedBigInteger('role_id');
                $table->string('role_name');
                $table->string('guard_name');
                $table->string('model_type');
                $table->boolean('anggota_role_added')->default(true);
                $table->timestamps();
                $table->unique(['user_id', 'role_id', 'model_type'], 'member_role_snapshot_unique');
            });
        }

        $roleId = DB::table('roles')->where('name', 'anggota')->where('guard_name', 'web')->value('id');

        if ($roleId === null) {
            $roleId = DB::table('roles')->insertGetId([
                'name' => 'anggota',
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! Schema::hasTable('anggota') || ! Schema::hasTable('model_has_roles')) {
            return;
        }

        $legacyRoles = DB::table('roles')
            ->whereIn('name', ['siswa', 'guru', 'tendik'])
            ->where('guard_name', 'web')
            ->pluck('id', 'name');

        $members = DB::table('anggota')
            ->whereNotNull('user_id')
            ->whereIn('tipe_anggota', ['siswa', 'guru', 'tendik'])
            ->get(['user_id', 'tipe_anggota']);

        DB::transaction(function () use ($members, $legacyRoles, $roleId): void {
            foreach ($members as $member) {
                $legacyRoleId = $legacyRoles[$member->tipe_anggota] ?? null;
                if ($legacyRoleId === null) {
                    continue;
                }

                $assignment = DB::table('model_has_roles')
                    ->where('role_id', $legacyRoleId)
                    ->where('model_id', $member->user_id)
                    ->where('model_type', 'App\\Models\\User')
                    ->first();
                if ($assignment === null) {
                    continue;
                }

                DB::table('member_role_migration_snapshots')->insertOrIgnore([
                    'user_id' => $member->user_id,
                    'role_id' => $legacyRoleId,
                    'role_name' => $member->tipe_anggota,
                    'guard_name' => 'web',
                    'model_type' => 'App\\Models\\User',
                    'anggota_role_added' => ! DB::table('model_has_roles')
                        ->where('role_id', $roleId)
                        ->where('model_id', $member->user_id)
                        ->where('model_type', 'App\\Models\\User')
                        ->exists(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('model_has_roles')->insertOrIgnore([
                    'role_id' => $roleId,
                    'model_id' => $member->user_id,
                    'model_type' => 'App\\Models\\User',
                ]);
                DB::table('model_has_roles')
                    ->where('role_id', $legacyRoleId)
                    ->where('model_id', $member->user_id)
                    ->where('model_type', 'App\\Models\\User')
                    ->delete();
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('member_role_migration_snapshots')) {
            return;
        }

        DB::transaction(function (): void {
            foreach (DB::table('member_role_migration_snapshots')->get() as $snapshot) {
                DB::table('model_has_roles')->insertOrIgnore([
                    'role_id' => $snapshot->role_id,
                    'model_id' => $snapshot->user_id,
                    'model_type' => $snapshot->model_type,
                ]);
                if ($snapshot->anggota_role_added) {
                    DB::table('model_has_roles')
                        ->where('role_id', DB::table('roles')->where('name', 'anggota')->where('guard_name', 'web')->value('id'))
                        ->where('model_id', $snapshot->user_id)
                        ->where('model_type', $snapshot->model_type)
                        ->delete();
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
