<?php

namespace Tests\Feature\Anggota;

use App\Data\ImportPreviewResult;
use App\Models\User;
use App\Services\AnggotaImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnggotaImportRoleTest extends TestCase
{
    use RefreshDatabase;

    public function test_kepala_sekolah_gets_guru_and_kepala_sekolah_roles(): void
    {
        config(['app.member_initial_password' => 'synthetic-secret']);
        $row = ['source_row' => 2, 'data' => [
            'nomor_anggota' => 'AG-1', 'nama_lengkap' => 'Kepala', 'tipe_anggota' => 'guru',
            'no_identitas' => 'NIP-1', 'jenis_kelamin' => 'L', 'intended_role' => 'kepala_sekolah',
        ], 'errors' => [], 'valid' => true];

        app(AnggotaImportService::class)->import(new ImportPreviewResult([], [$row]));

        $user = User::firstOrFail();
        $this->assertSame('KS-AG-1', $user->username);
        $this->assertTrue($user->hasRole('anggota'));
        $this->assertTrue($user->hasRole('guru'));
        $this->assertTrue($user->hasRole('kepala_sekolah'));
    }
}
