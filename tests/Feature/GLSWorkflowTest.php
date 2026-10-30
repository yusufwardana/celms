<?php

namespace Tests\Feature;

use App\Models\Anggota;
use App\Models\LogBacaan;
use App\Models\PesertaLiterasi;
use App\Models\ProgramLiterasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;

class GLSWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        foreach (['literasi.view', 'literasi.create', 'literasi.edit', 'literasi.peserta', 'literasi.jurnal', 'literasi.approve', 'literasi.finalisasi'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $user = User::factory()->create();
        $user->givePermissionTo(Permission::where('name', 'like', 'literasi.%')->get());

        return $user;
    }

    public function test_admin_can_enroll_participant_and_submit_and_verify_journal(): void
    {
        $admin = $this->admin();
        $memberUser = User::factory()->create();
        $memberUser->givePermissionTo(Permission::findByName('literasi.jurnal', 'web'));
        $member = Anggota::factory()->create(['user_id' => $memberUser->id]);
        $program = ProgramLiterasi::create([
            'nama_program' => 'GLS Workflow',
            'periode_mulai' => now()->subDay()->toDateString(),
            'periode_selesai' => now()->addDay()->toDateString(),
            'target_baca' => 1,
            'poin_per_buku' => 10,
            'status' => 'aktif',
        ]);

        $this->actingAs($admin)
            ->post(route('gls.program.peserta.store', $program), ['anggota_id' => $member->id])
            ->assertRedirect();

        $participant = PesertaLiterasi::firstOrFail();
        $this->actingAs($memberUser)
            ->post(route('gls.jurnal.store'), [
                'peserta_literasi_id' => $participant->id,
                'judul_buku_luar' => 'Buku Workflow',
                'tanggal_baca' => now()->toDateString(),
                'refleksi' => 'Refleksi bacaan yang cukup panjang.',
            ])->assertRedirect();

        $log = LogBacaan::firstOrFail();
        $this->actingAs($admin)
            ->post(route('gls.jurnal.verify'), [
                'log_id' => $log->id,
                'status_verifikasi' => 'disetujui',
            ])->assertOk()->assertJson(['success' => true]);

        $this->assertDatabaseHas('log_bacaan', ['id' => $log->id, 'poin_diberikan' => 10, 'status_verifikasi' => 'disetujui']);
        $this->assertDatabaseHas('peserta_literasi', ['id' => $participant->id, 'total_poin' => 10, 'jumlah_baca_disetujui' => 1]);
    }

    public function test_finalize_command_marks_program_and_participant(): void
    {
        $this->admin();
        $program = ProgramLiterasi::create([
            'nama_program' => 'GLS Finalize',
            'periode_mulai' => now()->subDays(10),
            'periode_selesai' => now()->subDay(),
            'target_baca' => 1,
            'poin_per_buku' => 10,
            'status' => 'aktif',
        ]);
        $member = Anggota::factory()->create();
        $participant = PesertaLiterasi::create(['program_literasi_id' => $program->id, 'anggota_id' => $member->id]);
        LogBacaan::create(['peserta_literasi_id' => $participant->id, 'judul_buku_luar' => 'Buku', 'tanggal_baca' => now()->subDays(2), 'refleksi' => 'Refleksi valid', 'status_verifikasi' => 'disetujui', 'poin_diberikan' => 10]);

        $this->artisan('gls:finalize-programs')->assertExitCode(0);

        $this->assertDatabaseHas('program_literasi', ['id' => $program->id, 'status' => 'selesai']);
        $this->assertDatabaseHas('peserta_literasi', ['id' => $participant->id, 'status' => 'lulus', 'jumlah_baca_disetujui' => 1]);
    }

    public function test_program_detail_renders_when_participant_member_has_been_deleted(): void
    {
        $admin = $this->admin();
        $program = ProgramLiterasi::create([
            'nama_program' => 'GLS Missing Member',
            'periode_mulai' => now()->subDay()->toDateString(),
            'periode_selesai' => now()->addDay()->toDateString(),
            'target_baca' => 1,
            'poin_per_buku' => 10,
            'status' => 'aktif',
        ]);
        $member = Anggota::factory()->create();
        $participant = PesertaLiterasi::create([
            'program_literasi_id' => $program->id,
            'anggota_id' => $member->id,
        ]);

        $member->delete();

        $this->actingAs($admin)
            ->get(route('gls.program.show', $program))
            ->assertOk()
            ->assertSeeText('-');

        $this->assertDatabaseHas('peserta_literasi', ['id' => $participant->id]);
    }

    public function test_member_can_view_active_programs_and_register_for_self(): void
    {
        $memberUser = User::factory()->create();
        Permission::findOrCreate('literasi.view', 'web');
        $memberUser->givePermissionTo('literasi.view');
        $member = Anggota::factory()->create(['user_id' => $memberUser->id]);
        $program = ProgramLiterasi::create([
            'nama_program' => 'GLS Registration',
            'periode_mulai' => now()->subDay()->toDateString(),
            'periode_selesai' => now()->addDay()->toDateString(),
            'target_baca' => 1,
            'poin_per_buku' => 10,
            'status' => 'aktif',
        ]);

        $this->actingAs($memberUser)
            ->get(route('gls.program.member.index'))
            ->assertOk()
            ->assertSeeText('GLS Registration')
            ->assertSee(route('gls.program.register', $program));

        $this->actingAs($memberUser)
            ->post(route('gls.program.register', $program))
            ->assertRedirect();

        $this->assertDatabaseHas('peserta_literasi', [
            'program_literasi_id' => $program->id,
            'anggota_id' => $member->id,
            'status' => 'pending',
        ]);
    }

    public function test_member_cannot_register_another_member_and_duplicate_registration_is_rejected(): void
    {
        $memberUser = User::factory()->create();
        $otherMember = Anggota::factory()->create();
        Permission::findOrCreate('literasi.view', 'web');
        $memberUser->givePermissionTo('literasi.view');
        $member = Anggota::factory()->create(['user_id' => $memberUser->id]);
        $program = ProgramLiterasi::create([
            'nama_program' => 'GLS Registration Rules',
            'periode_mulai' => now()->subDay()->toDateString(),
            'periode_selesai' => now()->addDay()->toDateString(),
            'target_baca' => 1,
            'poin_per_buku' => 10,
            'status' => 'aktif',
        ]);

        $this->actingAs($memberUser)
            ->post(route('gls.program.register', $program), ['anggota_id' => $otherMember->id])
            ->assertRedirect();

        $this->actingAs($memberUser)
            ->post(route('gls.program.register', $program))
            ->assertRedirect();

        $this->assertDatabaseHas('peserta_literasi', [
            'program_literasi_id' => $program->id,
            'anggota_id' => $member->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseMissing('peserta_literasi', [
            'program_literasi_id' => $program->id,
            'anggota_id' => $otherMember->id,
        ]);
        $this->assertSame(1, PesertaLiterasi::where('program_literasi_id', $program->id)->count());
    }

    public function test_admin_can_approve_or_reject_pending_registration(): void
    {
        $admin = $this->admin();
        $member = Anggota::factory()->create();
        $program = ProgramLiterasi::create([
            'nama_program' => 'GLS Approval',
            'periode_mulai' => now()->subDay()->toDateString(),
            'periode_selesai' => now()->addDay()->toDateString(),
            'target_baca' => 1,
            'poin_per_buku' => 10,
            'status' => 'aktif',
        ]);
        $participant = PesertaLiterasi::create([
            'program_literasi_id' => $program->id,
            'anggota_id' => $member->id,
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->get(route('gls.program.registrations'))
            ->assertOk()
            ->assertSeeText('GLS Approval');

        $this->actingAs($admin)
            ->patch(route('gls.program.registration.status', $participant), ['status' => 'disetujui'])
            ->assertRedirect();
        $this->assertSame('disetujui', $participant->fresh()->status);

        $secondParticipant = PesertaLiterasi::create([
            'program_literasi_id' => $program->id,
            'anggota_id' => Anggota::factory()->create()->id,
            'status' => 'pending',
        ]);
        $this->actingAs($admin)
            ->patch(route('gls.program.registration.status', $secondParticipant), ['status' => 'ditolak'])
            ->assertRedirect();
        $this->assertSame('ditolak', $secondParticipant->fresh()->status);
    }
}
