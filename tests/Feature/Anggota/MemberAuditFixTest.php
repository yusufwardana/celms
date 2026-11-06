<?php

namespace Tests\Feature\Anggota;

use App\Exports\AnggotaExport;
use App\Models\Anggota;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MemberAuditFixTest extends TestCase
{
    use DatabaseTransactions;

    private string $marker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->marker = storage_path('framework/testing/member-audit-installed');
        if (! is_dir(dirname($this->marker))) {
            mkdir(dirname($this->marker), 0755, true);
        }
        file_put_contents($this->marker, 'test');
        config(['installer.marker_path' => $this->marker]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function tearDown(): void
    {
        if (isset($this->marker)) {
            @unlink($this->marker);
        }
        parent::tearDown();
    }

    private function admin(): User
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $user->assignRole(Role::findOrCreate('super_admin', 'web'));

        return $user;
    }

    private function member(array $overrides = []): Anggota
    {
        $user = User::factory()->create(['username' => 'audit-'.fake()->uuid(), 'password' => Hash::make('AuditPassword123!'), 'must_change_password' => false]);
        $user->assignRole(Role::findOrCreate('anggota', 'web'));

        return Anggota::create(array_merge(['user_id' => $user->id, 'nomor_anggota' => 'AUD-'.fake()->uuid(), 'tipe_anggota' => 'siswa', 'no_identitas' => fake()->unique()->numerify('############'), 'jenis_kelamin' => 'L', 'status' => 'aktif', 'masa_berlaku_sampai' => now()->addYear()], $overrides));
    }

    public function test_export_supports_unknown_dates_and_literal_identifiers(): void
    {
        $export = new AnggotaExport;
        $this->assertSame('', $export->map($this->member())[5]);
        $sheet = new Spreadsheet;
        $cell = $sheet->getActiveSheet()->getCell('A1');
        $export->bindValue($cell, '=1+1');
        $this->assertSame('s', $cell->getDataType());
        $export->bindValue($cell, '00123');
        $this->assertSame('00123', $cell->getValue());
    }

    public function test_table_escapes_member_data(): void
    {
        $member = $this->member(['nomor_anggota' => '<script>audit</script>']);
        $member->user->update(['name' => '<img src=x onerror=alert(1)>']);
        $response = $this->actingAs($this->admin())->getJson(route('anggota.index').'?length=1000', ['X-Requested-With' => 'XMLHttpRequest']);
        $response->assertOk();
        $row = collect($response->json('data'))->firstWhere('id', $member->id);
        $this->assertStringContainsString('&lt;img', $row['nama_lengkap']);
        $this->assertStringNotContainsString('<script>', $row['nama_lengkap']);
    }

    public function test_inactive_and_archived_members_cannot_login(): void
    {
        $member = $this->member(['status' => 'non-aktif']);
        foreach ([$member->user->email, $member->user->username, $member->no_identitas] as $identifier) {
            $this->post('/login', ['identifier' => $identifier, 'password' => 'AuditPassword123!'])->assertSessionHasErrors('identifier');
            $this->assertGuest();
        }
        $member->update(['status' => 'aktif']);
        $member->delete();
        $this->assertFalse($member->user->canAccessMemberAccount());
    }

    public function test_existing_member_session_is_revoked_when_blacklisted(): void
    {
        $member = $this->member();
        $this->actingAs($member->user);
        $member->update(['status' => 'blacklist']);
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_active_member_can_login_and_finish_required_password_change(): void
    {
        $member = $this->member();
        $member->user->update(['must_change_password' => true]);
        $this->post('/login', ['identifier' => $member->user->username, 'password' => 'AuditPassword123!'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertRedirect(route('password.change'));
        $this->post(route('password.update'), ['current_password' => 'AuditPassword123!', 'password' => 'ChangedPassword123!', 'password_confirmation' => 'ChangedPassword123!'])->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
        $this->assertFalse($member->user->fresh()->must_change_password);
        $this->assertTrue(Hash::check('ChangedPassword123!', $member->user->fresh()->password));
    }

    public function test_account_with_member_role_and_no_profile_is_denied_without_blocking_staff(): void
    {
        $member = $this->member();
        $user = $member->user;
        $member->forceDelete();
        $this->assertFalse($user->canAccessMemberAccount());
        $this->assertTrue($this->admin()->canAccessMemberAccount());
    }

    public function test_member_edit_form_explains_optional_data_and_orphan_recovery(): void
    {
        $member = $this->member(['user_id' => null]);
        $this->actingAs($this->admin())->get(route('anggota.edit', $member))->assertOk()->assertSee('belum terhubung ke akun')->assertSee('name="username"', false)->assertDontSee('smangunlib123');
    }

    public function test_edit_imported_member_preserves_username_and_unknown_metadata(): void
    {
        $member = $this->member();
        $member->user->update(['email' => null]);
        $username = $member->user->username;
        $this->actingAs($this->admin())->put(route('anggota.update', $member), ['name' => 'Nama terverifikasi', 'tipe_anggota' => 'siswa', 'jenis_kelamin' => 'L', 'status' => 'aktif'])->assertSessionHasNoErrors()->assertRedirect(route('anggota.index'));
        $member->refresh();
        $this->assertNull($member->tanggal_lahir);
        $this->assertNull($member->user->email);
        $this->assertSame($username, $member->user->username);
        $this->assertTrue($member->user->hasAllRoles(['anggota', 'siswa']));
    }

    public function test_orphan_recovery_requires_real_credentials_and_links_new_account(): void
    {
        $member = $this->member(['user_id' => null]);
        $data = ['name' => 'Nama terverifikasi', 'username' => 'recover-'.fake()->uuid(), 'tipe_anggota' => 'siswa', 'jenis_kelamin' => 'L', 'status' => 'aktif'];
        $this->actingAs($this->admin())->put(route('anggota.update', $member), $data)->assertSessionHasErrors('password');
        $this->put(route('anggota.update', $member), $data + ['password' => 'UniquePassword123!'])->assertSessionHasNoErrors();
        $member->refresh();
        $this->assertNotNull($member->user_id);
        $this->assertTrue($member->user->must_change_password);
        $this->assertTrue($member->user->hasAllRoles(['anggota', 'siswa']));
    }

    public function test_registration_requires_password_and_forces_first_login_password_change(): void
    {
        $data = ['name' => 'Nama terverifikasi', 'username' => 'new-'.fake()->uuid(), 'tipe_anggota' => 'guru', 'jenis_kelamin' => 'P', 'status' => 'aktif'];
        $this->actingAs($this->admin())->post(route('anggota.store'), $data)->assertSessionHasErrors('password');
        $this->post(route('anggota.store'), $data + ['password' => 'UniquePassword123!'])->assertSessionHasNoErrors();
        $user = User::where('username', $data['username'])->firstOrFail();
        $this->assertTrue($user->hasAllRoles(['anggota', 'guru']));
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('password.change'));
        $this->get(route('password.change'))->assertOk();
    }

    public function test_role_repair_is_idempotent_and_preserves_existing_roles(): void
    {
        $member = $this->member();
        $member->user->syncRoles(Role::findOrCreate('siswa', 'web'));
        $this->artisan('members:repair-access')->assertSuccessful();
        $this->assertFalse($member->user->fresh()->hasRole('anggota'));
        $this->artisan('members:repair-access', ['--apply' => true])->assertSuccessful();
        $this->assertTrue($member->user->fresh()->hasAllRoles(['anggota', 'siswa']));
        $this->artisan('members:repair-access', ['--apply' => true])->expectsOutput('Role ditambahkan: 0')->assertSuccessful();
    }
}
