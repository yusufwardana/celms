<?php

namespace Database\Seeders;

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class StagingMemberRoleFixtureSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') || config('database.connections.mysql.database') !== 'devlib_test') {
            throw new \RuntimeException('Fixture staging hanya boleh dijalankan pada testing/devlib_test.');
        }

        $roles = [];
        foreach (['super_admin', 'anggota', 'siswa', 'guru', 'tendik', 'pustakawan'] as $name) {
            $roles[$name] = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        foreach (['dashboard.view', 'koleksi.buku.view', 'permohonan.view', 'permohonan.katalog.view', 'permohonan.katalog.create', 'sirkulasi.peminjaman.view'] as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $users = [
            ['siswa', 'fixture-siswa@example.test', 'siswa', ['siswa']],
            ['guru', 'fixture-guru@example.test', 'guru', ['guru']],
            ['tendik', 'fixture-tendik@example.test', 'tendik', ['tendik']],
            ['tendik-pustakawan', 'fixture-tendik-pustakawan@example.test', 'tendik', ['tendik', 'pustakawan']],
            ['konflik', 'fixture-konflik@example.test', 'siswa', ['guru']],
            ['tanpa-profil', 'fixture-tanpa-profil@example.test', null, ['siswa']],
        ];
        foreach ($users as [$key, $email, $memberType, $assignedRoles]) {
            $user = User::updateOrCreate(['email' => $email], ['name' => 'Fixture '.ucwords(str_replace('-', ' ', $key)), 'password' => Hash::make('password123')]);
            $user->syncRoles(array_map(fn (string $role): Role => $roles[$role], $assignedRoles));
            if ($memberType !== null) {
                Anggota::updateOrCreate(['user_id' => $user->id], [
                    'nomor_anggota' => 'FIX-'.$key,
                    'tipe_anggota' => $memberType,
                    'no_identitas' => 'FIX-'.strtoupper($key),
                    'jenis_kelamin' => 'L',
                    'tempat_lahir' => 'Kota',
                    'tanggal_lahir' => '2000-01-01',
                    'alamat' => 'Fixture testing',
                    'status' => 'aktif',
                    'masa_berlaku_sampai' => now()->addYear()->toDateString(),
                ]);
            }
        }

        $admin = User::updateOrCreate(['email' => 'fixture-super-admin@example.test'], ['name' => 'Fixture Super Admin', 'password' => Hash::make('password123')]);
        $admin->syncRoles([$roles['super_admin']]);
        $member = User::where('email', 'fixture-siswa@example.test')->firstOrFail()->anggota;
        $book = Buku::firstOrCreate(['isbn' => 'FIX-ISBN-001'], ['judul' => 'Fixture Book', 'pengarang' => 'Fixture Author', 'penerbit' => 'Fixture Publisher', 'tahun_terbit' => 2026, 'bahasa' => 'Indonesia']);
        $copy = Eksemplar::firstOrCreate(['nomor_barcode' => 'FIX-COPY-001'], ['buku_id' => $book->id, 'kondisi' => 'baik', 'status_sirkulasi' => 'dipinjam', 'tanggal_pengadaan' => now()->toDateString(), 'asal_pengadaan' => 'Fixture']);
        $loan = Peminjaman::firstOrCreate(['nomor_transaksi' => 'FIX-LOAN-001'], ['anggota_id' => $member->id, 'user_id' => $admin->id, 'tanggal_pinjam' => now()->subDay(), 'due_date' => now()->addDays(6), 'status' => 'borrowed']);
        DetailPeminjaman::firstOrCreate(['peminjaman_id' => $loan->id, 'eksemplar_id' => $copy->id], ['buku_id' => $book->id, 'status' => 'dipinjam']);
    }
}
