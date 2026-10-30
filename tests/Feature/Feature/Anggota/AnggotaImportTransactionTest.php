<?php

namespace Tests\Feature\Anggota;

use App\Data\ImportPreviewResult;
use App\Models\Anggota;
use App\Models\User;
use App\Services\AnggotaImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AnggotaImportTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_creates_related_user_and_member_with_string_identifier(): void
    {
        config(['app.member_initial_password' => 'synthetic-secret']);
        $result = app(AnggotaImportService::class)->import($this->preview([
            $this->row('AG-1', 'Siti Aminah', 'siswa', '0042', 'L'),
        ]));

        $this->assertSame(['inserted' => 1, 'rejected' => 0, 'errors' => 0], $result);
        $user = User::query()->where('username', '0042')->firstOrFail();
        $this->assertSame('Siti Aminah', $user->name);
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check('synthetic-secret', $user->password));
        $this->assertSame('0042', Anggota::firstOrFail()->no_identitas);
        $this->assertSame($user->id, Anggota::firstOrFail()->user_id);
    }

    public function test_invalid_preview_is_rejected_without_partial_writes(): void
    {
        config(['app.member_initial_password' => 'synthetic-secret']);
        $this->expectException(\InvalidArgumentException::class);
        try {
            app(AnggotaImportService::class)->import($this->preview([
                $this->row('AG-1', 'Valid', 'siswa', '0042', 'L'),
                $this->row('AG-2', 'Invalid', 'siswa', '0042', 'P', ['duplicate']),
            ]));
        } finally {
            $this->assertSame(0, User::withTrashed()->count());
            $this->assertSame(0, Anggota::withTrashed()->count());
        }
    }

    public function test_import_persists_null_identity_for_guru_without_changing_account_security(): void
    {
        config(['app.member_initial_password' => 'synthetic-secret']);

        $result = app(AnggotaImportService::class)->import($this->preview([
            $this->row('29', 'Guru Tanpa NIP', 'guru', null, 'L'),
        ]));

        $this->assertSame(['inserted' => 1, 'rejected' => 0, 'errors' => 0], $result);
        $user = User::query()->where('username', 'G-29')->firstOrFail();
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check('synthetic-secret', $user->password));
        $this->assertTrue($user->hasAllRoles(['anggota', 'guru']));
        $this->assertNull(Anggota::firstOrFail()->no_identitas);
    }

    public function test_import_allows_multiple_null_identities_but_rejects_duplicate_non_null_identity(): void
    {
        config(['app.member_initial_password' => 'synthetic-secret']);

        $result = app(AnggotaImportService::class)->import($this->preview([
            $this->row('29', 'Guru Tanpa NIP', 'guru', null, 'L'),
            $this->row('30', 'Tendik Tanpa NIP', 'tendik', null, 'P'),
        ]));

        $this->assertSame(2, $result['inserted']);
        $this->assertSame(2, Anggota::query()->whereNull('no_identitas')->count());

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Import contains a duplicate identity number.');

        app(AnggotaImportService::class)->import($this->preview([
            $this->row('31', 'Guru One', 'guru', 'NIP-1', 'L'),
            $this->row('32', 'Guru Two', 'guru', 'NIP-1', 'P'),
        ]));
    }

    private function preview(array $rows): ImportPreviewResult
    {
        return new ImportPreviewResult([], $rows);
    }

    private function row(string $number, string $name, string $type, ?string $identity, string $gender, array $errors = []): array
    {
        return ['source_row' => 2, 'data' => [
            'nomor_anggota' => $number, 'nama_lengkap' => $name,
            'tipe_anggota' => $type, 'no_identitas' => $identity, 'jenis_kelamin' => $gender,
        ], 'errors' => $errors, 'valid' => $errors === []];
    }
}
