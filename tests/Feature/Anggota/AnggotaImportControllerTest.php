<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AnggotaImportControllerTest extends TestCase
{
    use DatabaseTransactions;

    private string $markerPath;

    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->markerPath = storage_path('framework/testing/anggota-import-installed');
        config(['installer.marker_path' => $this->markerPath]);
        File::ensureDirectoryExists(dirname($this->markerPath));
        File::put($this->markerPath, 'test');

        $this->assertSame($this->markerPath, config('installer.marker_path'));
        $this->assertFileExists($this->markerPath);
        $this->assertTrue(file_exists(config('installer.marker_path')));
    }

    protected function tearDown(): void
    {
        if (isset($this->markerPath)) {
            File::delete($this->markerPath);
        }

        File::delete($this->temporaryFiles);

        parent::tearDown();
    }

    public function test_unauthenticated_operator_cannot_open_import(): void
    {
        $this->get('/keanggotaan/import')->assertRedirect('/login');
    }

    public function test_authorized_operator_can_preview_without_writes(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create();
        $operator->givePermissionTo(Permission::findOrCreate('anggota.create', 'web'));

        $response = $this->actingAs($operator)->post('/keanggotaan/import/preview', [
            'file' => $this->syntheticWorkbook(),
        ]);
        $response->assertOk()->assertSee('AG-1')->assertSee('Baris sumber');
        $this->assertSame('0042', $response->viewData('preview')->rows[0]['data']['no_identitas']);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('anggota', 0);
    }

    private function syntheticWorkbook(?array $rows = null, ?array $headers = null): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'anggota-');
        $this->temporaryFiles[] = $path;
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $values = [$headers ?? ['Nomor Anggota', 'Nama Lengkap', 'Tipe Anggota', 'Identitas (NIS/NIP)', 'Jenis Kelamin'], ...($rows ?? [['AG-1', 'Siti Aminah', 'siswa', '0042', 'L']])];
        foreach ($values as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $sheet->setCellValueExplicit([$columnIndex + 1, $rowIndex + 1], $value, DataType::TYPE_STRING);
            }
        }
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        return new UploadedFile($path, 'anggota.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', UPLOAD_ERR_OK, true);
    }

    public function test_guest_cannot_preview_or_confirm(): void
    {
        $this->post('/keanggotaan/import/preview')->assertRedirect('/login');
        $this->post('/keanggotaan/import/confirm')->assertRedirect('/login');
    }

    public function test_authenticated_user_without_permission_cannot_use_import_routes(): void
    {
        Permission::findOrCreate('anggota.create', 'web');
        $this->actingAs(User::factory()->create());
        $this->get('/keanggotaan/import')->assertForbidden();
        $this->post('/keanggotaan/import/preview')->assertForbidden();
        $this->post('/keanggotaan/import/confirm')->assertForbidden();
        $this->assertDatabaseCount('anggota', 0);
    }

    public function test_upload_and_token_validation_reject_invalid_input_without_writes(): void
    {
        $this->authorizedOperator();
        $this->postJson('/keanggotaan/import/preview')->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson('/keanggotaan/import/preview', ['file' => UploadedFile::fake()->create('unsafe.php', 1, 'text/x-php')])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson('/keanggotaan/import/confirm', ['token' => 'short'])->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('anggota', 0);
    }

    public function test_preview_renders_row_errors_without_writes(): void
    {
        $this->authorizedOperator();
        $response = $this->post('/keanggotaan/import/preview', ['file' => $this->syntheticWorkbook([
            ['AG-1', 'Siti Aminah', 'siswa', '0042', 'L'],
            ['AG-2', '<script>Invalid</script>', 'unknown', '0042', 'X'],
        ])]);
        $response->assertOk()->assertSee('AG-1')->assertSee('AG-2')->assertSee('tipe_anggota tidak valid.')
            ->assertSee('jenis_kelamin tidak valid.')->assertSee('no_identitas duplikat pada baris 2.')
            ->assertSee('<script>Invalid</script>')->assertDontSee('<script>Invalid</script>', false)
            ->assertDontSee('Konfirmasi Import');
        $this->assertFalse($response->viewData('preview')->isValid());
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('anggota', 0);
    }

    public function test_preview_renders_missing_header_errors_without_writes(): void
    {
        $this->authorizedOperator();
        $this->post('/keanggotaan/import/preview', ['file' => $this->syntheticWorkbook([['x', 'y']], ['Wrong', 'Headers'])])
            ->assertOk()->assertSee('Header wajib hilang:')->assertSee('Nomor Anggota')->assertDontSee('Konfirmasi Import');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('anggota', 0);
    }

    public function test_confirmation_creates_member_and_rejects_duplicate_submission(): void
    {
        $this->authorizedOperator();
        config(['app.member_initial_password' => 'synthetic-secret']);
        $token = $this->previewToken();
        $this->post('/keanggotaan/import/confirm', ['token' => $token])->assertOk()->assertSee('Import selesai.')->assertSee('Berhasil: 1');
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('anggota', 1);
        $user = User::where('username', '0042')->firstOrFail();
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check('synthetic-secret', $user->password));
        $this->assertTrue($user->hasAllRoles(['anggota', 'siswa']));
        $this->assertDatabaseHas('anggota', ['user_id' => $user->id, 'nomor_anggota' => 'AG-1', 'no_identitas' => '0042']);
        $this->post('/keanggotaan/import/confirm', ['token' => $token])->assertNotFound();
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('anggota', 1);
        Storage::disk('local')->assertMissing('anggota-imports/'.$token.'.json');
        $this->assertSame([], Storage::disk('local')->allFiles('anggota-imports'));
    }

    public function test_confirmation_generates_all_approved_username_formats(): void
    {
        $this->authorizedOperator();
        config(['app.member_initial_password' => 'synthetic-secret']);
        $response = $this->post('/keanggotaan/import/preview', ['file' => $this->syntheticWorkbook([
            ['S-001', 'Siswa', 'siswa', '00042', 'L'],
            ['GR-007', 'Guru', 'guru', 'NIP-7', 'P'],
            ['TD-003', 'Tendik', 'tendik', 'NIP-3', 'L'],
            ['KP-001', 'Kepala', 'Kepala Sekolah', 'NIP-KS', 'P'],
        ])]);
        $response->assertOk()->assertSee('Konfirmasi Import');
        $previewRows = $response->viewData('preview')->rows;
        $this->assertSame(['00042', 'G-GR-007', 'T-TD-003', 'KS-KP-001'], array_column(array_column($previewRows, 'data'), 'login_username'));
        $this->assertSame(['S-001', 'GR-007', 'TD-003', 'KP-001'], array_column(array_column($previewRows, 'data'), 'nomor_anggota'));
        $this->assertSame(['00042', 'NIP-7', 'NIP-3', 'NIP-KS'], array_column(array_column($previewRows, 'data'), 'no_identitas'));
        $this->assertSame('guru', $previewRows[3]['data']['tipe_anggota']);
        $this->assertSame('kepala_sekolah', $previewRows[3]['data']['intended_role']);

        $this->post('/keanggotaan/import/confirm', ['token' => $response->viewData('token')])
            ->assertOk()->assertSee('Berhasil: 4');
        $this->assertSame(
            ['00042', 'G-GR-007', 'KS-KP-001', 'T-TD-003'],
            User::query()->whereIn('name', ['Siswa', 'Guru', 'Tendik', 'Kepala'])->orderBy('username')->pluck('username')->all(),
        );
        $this->assertSame(['00042', 'NIP-3', 'NIP-7', 'NIP-KS'], Anggota::query()->orderBy('no_identitas')->pluck('no_identitas')->all());
        $this->assertTrue(User::where('username', 'KS-KP-001')->firstOrFail()->hasAllRoles(['anggota', 'guru', 'kepala_sekolah']));
    }

    public function test_preview_rejects_generated_username_collisions_before_writes(): void
    {
        $this->authorizedOperator();
        User::factory()->create(['username' => 'G-GR-007']);
        $response = $this->post('/keanggotaan/import/preview', ['file' => $this->syntheticWorkbook([
            ['GR-007', 'Existing Guru Username', 'guru', 'NIP-7', 'L'],
            ['S-002', 'Siswa Collision One', 'siswa', 'T-TD-003', 'P'],
            ['TD-003', 'Tendik Collision Two', 'tendik', 'NIP-3', 'L'],
        ])]);
        $response->assertOk()->assertSee('username sudah digunakan.')->assertSee('username duplikat pada baris 3.')
            ->assertDontSee('Konfirmasi Import');
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('anggota', 0);
    }

    public function test_preview_keeps_missing_identity_as_error_without_inventing_username(): void
    {
        $this->authorizedOperator();
        $response = $this->post('/keanggotaan/import/preview', ['file' => $this->syntheticWorkbook([
            ['S-003', 'Missing Identity', 'siswa', '', 'L'],
        ])]);
        $response->assertOk()->assertSee('no_identitas wajib diisi.')->assertDontSee('Konfirmasi Import');
        $this->assertArrayNotHasKey('login_username', $response->viewData('preview')->rows[0]['data']);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('anggota', 0);
    }

    public function test_expired_token_is_rejected_without_writes(): void
    {
        $this->authorizedOperator();
        $token = $this->previewToken();
        $this->travel(31)->minutes();
        try {
            $this->from('/keanggotaan/import')->post('/keanggotaan/import/confirm', ['token' => $token])->assertRedirect('/keanggotaan/import');
            $this->get('/keanggotaan/import')->assertOk()->assertSee('Preview sudah kedaluwarsa atau telah digunakan.');
            Storage::disk('local')->assertMissing('anggota-imports/'.$token.'.json');
            $this->assertDatabaseCount('users', 1);
            $this->assertDatabaseCount('anggota', 0);
        } finally {
            $this->travelBack();
        }
    }

    public function test_token_cannot_be_confirmed_by_another_operator(): void
    {
        $this->authorizedOperator();
        $token = $this->previewToken();
        $otherOperator = User::factory()->create();
        $otherOperator->givePermissionTo(Permission::findOrCreate('anggota.create', 'web'));
        $this->actingAs($otherOperator);
        $this->post('/keanggotaan/import/confirm', ['token' => $token])->assertNotFound();
        Storage::disk('local')->assertExists('anggota-imports/'.$token.'.json');
        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseCount('anggota', 0);
    }

    public function test_confirmation_revalidates_changed_file_without_writes(): void
    {
        $this->authorizedOperator();
        $token = $this->previewToken();
        $metadata = json_decode(Storage::disk('local')->get('anggota-imports/'.$token.'.json'), true, 512, JSON_THROW_ON_ERROR);
        Storage::disk('local')->put($metadata['file'], file_get_contents($this->syntheticWorkbook([
            ['AG-1', 'Invalid', 'unknown', '0042', 'X'],
        ])->getPathname()));
        $this->post('/keanggotaan/import/confirm', ['token' => $token])->assertOk()->assertSee('tipe_anggota tidak valid.')
            ->assertSee('Data berubah atau tidak lagi valid.')->assertDontSee('Konfirmasi Import');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('anggota', 0);
    }

    public function test_confirmation_rolls_back_all_rows_and_releases_lock_on_failure(): void
    {
        $this->authorizedOperator();
        config(['app.member_initial_password' => 'synthetic-secret']);
        $response = $this->post('/keanggotaan/import/preview', ['file' => $this->syntheticWorkbook([
            ['AG-1', 'First', 'siswa', '0042', 'L'],
            ['AG-2', 'Second', 'siswa', '0043', 'P'],
        ])]);
        $response->assertOk();
        $token = $response->viewData('token');
        $roleCount = Role::count();
        $event = 'eloquent.creating: '.Anggota::class;
        $createdMembers = 0;
        app('events')->listen($event, function (Anggota $member) use (&$createdMembers): void {
            $createdMembers++;
            if ($member->nomor_anggota === 'AG-2') {
                throw new \RuntimeException('Synthetic second-row failure');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->post('/keanggotaan/import/confirm', ['token' => $token]);
            $this->fail('Expected transaction failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic second-row failure', $exception->getMessage());
        } finally {
            app('events')->forget($event);
            $this->withExceptionHandling();
        }
        $this->assertSame(2, $createdMembers);
        $this->assertSame(1, User::withTrashed()->count());
        $this->assertSame(0, Anggota::withTrashed()->count());
        $this->assertDatabaseCount('model_has_roles', 0);
        $this->assertDatabaseCount('roles', $roleCount);
        $this->post('/keanggotaan/import/confirm', ['token' => $token])->assertOk()->assertSee('Berhasil: 2');
        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('anggota', 2);
    }

    private function authorizedOperator(): User
    {
        Storage::fake('local');
        $operator = User::factory()->create();
        $operator->givePermissionTo(Permission::findOrCreate('anggota.create', 'web'));
        $this->actingAs($operator);

        return $operator;
    }

    private function previewToken(): string
    {
        $response = $this->post('/keanggotaan/import/preview', ['file' => $this->syntheticWorkbook()]);
        $response->assertOk()->assertSee('Konfirmasi Import');

        return $response->viewData('token');
    }
}
