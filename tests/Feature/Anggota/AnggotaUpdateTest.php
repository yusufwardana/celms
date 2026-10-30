<?php

namespace Tests\Feature\Anggota;

use App\Models\Anggota;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

class AnggotaUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function staff(): User
    {
        $user = User::factory()->create();
        Permission::findOrCreate('anggota.edit', 'web');
        $user->givePermissionTo('anggota.edit');

        return $user;
    }

    private function makeAnggota(array $overrides = []): Anggota
    {
        $account = User::factory()->create();

        return Anggota::create(array_merge([
            'user_id' => $account->id,
            'nomor_anggota' => 'SMAN-'.fake()->unique()->numerify('####'),
            'tipe_anggota' => 'siswa',
            'no_identitas' => fake()->unique()->numerify('##########'),
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Kota',
            'tanggal_lahir' => '2005-01-01',
            'alamat' => 'Jl. Test',
            'status' => 'aktif',
            'masa_berlaku_sampai' => now()->addYears(3),
        ], $overrides));
    }

    /**
     * BUG-12-001: route param was 'anggotum' → unique-ignore ID null →
     * self-collision on email/no_identitas blocked own update.
     */
    public function test_update_keeps_own_email_and_no_identitas_without_unique_conflict(): void
    {
        $anggota = $this->makeAnggota();
        $account = $anggota->user;

        $response = $this->actingAs($this->staff())->put(route('anggota.update', $anggota->id), [
            'name' => 'Nama Baru',
            'email' => $account->email, // unchanged — must pass unique-ignore
            'tipe_anggota' => 'siswa',
            'no_identitas' => $anggota->no_identitas, // unchanged
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Kota',
            'tanggal_lahir' => '2005-01-01',
            'alamat' => 'Jl. Test',
            'status' => 'aktif',
        ]);

        $response->assertRedirect(route('anggota.index'));
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $account->id, 'name' => 'Nama Baru']);
    }

    public function test_update_rejects_email_belonging_to_another_user(): void
    {
        $other = $this->makeAnggota();
        $anggota = $this->makeAnggota();

        $response = $this->actingAs($this->staff())->put(route('anggota.update', $anggota->id), [
            'name' => 'X',
            'email' => $other->user->email, // taken
            'tipe_anggota' => 'siswa',
            'no_identitas' => $anggota->no_identitas,
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Kota',
            'tanggal_lahir' => '2005-01-01',
            'alamat' => 'Jl. Test',
            'status' => 'aktif',
        ]);

        $response->assertSessionHasErrors('email');
    }

    public function test_update_stores_member_photo_on_public_disk_without_public_prefix(): void
    {
        Storage::fake('public');
        $anggota = $this->makeAnggota();

        $response = $this->actingAs($this->staff())->put(route('anggota.update', $anggota->id), [
            'name' => $anggota->user->name,
            'email' => $anggota->user->email,
            'tipe_anggota' => 'siswa',
            'no_identitas' => $anggota->no_identitas,
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Kota',
            'tanggal_lahir' => '2005-01-01',
            'alamat' => 'Jl. Test',
            'status' => 'aktif',
            'foto' => UploadedFile::fake()->image('anggota.jpg'),
        ]);

        $response->assertRedirect(route('anggota.index'));
        $anggota->refresh();

        $this->assertStringStartsWith('foto_anggota/', $anggota->foto);
        $this->assertStringNotContainsString('public/', $anggota->foto);
        Storage::disk('public')->assertExists($anggota->foto);
    }

    public function test_legacy_member_photo_path_generates_public_storage_url(): void
    {
        $anggota = $this->makeAnggota([
            'foto' => 'public/foto_anggota/member.jpg',
        ]);

        $this->assertStringEndsWith('/storage/foto_anggota/member.jpg', $anggota->foto_url);
    }
}
