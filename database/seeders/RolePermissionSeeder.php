<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Buat Permissions
        $permissions = [
            'view dashboard',
            'manage settings',
            'manage users',
            'manage koleksi',
            'view koleksi',
            'manage sirkulasi',
            'view sirkulasi',
            'manage anggota',
            'view laporan',
            'literasi.view', 'literasi.create', 'literasi.edit', 'literasi.approve', 'literasi.export_excel', 'literasi.upload', 'literasi.peserta', 'literasi.jurnal', 'literasi.finalisasi',
            'sistem.update.view',
            'sistem.update.manage',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        // 2. Buat Roles & Assign Permissions

        // Role: Super Admin (punya akses ke semuanya secara default melalui Gate di AppServiceProvider)
        $roleSuperAdmin = Role::firstOrCreate(['name' => 'super_admin']);
        $roleSuperAdmin->givePermissionTo(['sistem.update.view', 'sistem.update.manage']);

        // Role: Kepala Sekolah
        $roleKepalaSekolah = Role::firstOrCreate(['name' => 'kepala_sekolah']);
        $roleKepalaSekolah->givePermissionTo(['view dashboard', 'view laporan']);

        // Role: Kepala Perpustakaan
        $roleKaPerpus = Role::firstOrCreate(['name' => 'kepala_perpustakaan']);
        $roleKaPerpus->givePermissionTo([
            'view dashboard', 'manage koleksi', 'view koleksi',
            'manage sirkulasi', 'view sirkulasi', 'manage anggota',
            'view laporan',
            'literasi.view', 'literasi.create', 'literasi.edit', 'literasi.approve', 'literasi.export_excel', 'literasi.upload', 'literasi.peserta', 'literasi.jurnal', 'literasi.finalisasi',
        ]);

        // Role: Pustakawan
        $rolePustakawan = Role::firstOrCreate(['name' => 'pustakawan']);
        $rolePustakawan->givePermissionTo([
            'view dashboard', 'manage koleksi', 'view koleksi',
            'manage sirkulasi', 'view sirkulasi', 'manage anggota',
            'literasi.view', 'literasi.approve', 'literasi.export_excel', 'literasi.upload', 'literasi.peserta', 'literasi.jurnal', 'literasi.finalisasi',
        ]);

        // Role: Guru
        $roleGuru = Role::firstOrCreate(['name' => 'guru']);
        $roleGuru->givePermissionTo(['view dashboard', 'view koleksi']);

        // Role: Siswa
        $roleSiswa = Role::firstOrCreate(['name' => 'siswa']);
        $roleSiswa->givePermissionTo(['view dashboard', 'view koleksi']);

        $roleAnggota = Role::firstOrCreate(['name' => 'anggota', 'guard_name' => 'web']);
        $memberPermissionNames = [
            'dashboard.view',
            'koleksi.buku.view',
            'permohonan.view',
            'permohonan.katalog.view',
            'permohonan.katalog.create',
        ];
        foreach ($memberPermissionNames as $permissionName) {
            Permission::firstOrCreate(['name' => $permissionName, 'guard_name' => 'web']);
        }
        $memberPermissions = Permission::whereIn('name', $memberPermissionNames)->get();
        $roleAnggota->syncPermissions($memberPermissions);

        $legacyRoles = Role::whereIn('name', ['siswa', 'guru', 'tendik'])->pluck('id', 'name');
        $memberProfiles = DB::table('anggota')
            ->whereNotNull('user_id')
            ->whereIn('tipe_anggota', ['siswa', 'guru', 'tendik'])
            ->pluck('tipe_anggota', 'user_id');

        foreach ($memberProfiles as $userId => $memberType) {
            $legacyRoleId = $legacyRoles[$memberType] ?? null;
            if ($legacyRoleId === null) {
                continue;
            }

            DB::table('model_has_roles')->updateOrInsert([
                'role_id' => $roleAnggota->id,
                'model_id' => $userId,
                'model_type' => User::class,
            ]);
            DB::table('model_has_roles')
                ->where('role_id', $legacyRoleId)
                ->where('model_id', $userId)
                ->where('model_type', User::class)
                ->delete();
        }

        // Akun super admin dibuat oleh form installer agar fresh install tidak
        // memiliki akun bawaan yang dapat berkonflik dengan akun pilihan user.
    }
}
