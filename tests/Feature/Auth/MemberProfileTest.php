<?php

namespace Tests\Feature\Auth;

use App\Models\Anggota;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MemberProfileTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string|null> */
    private function profileData(): array
    {
        return ['name' => 'Nama Baru', 'email' => 'anggota@example.com', 'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Bandung', 'tanggal_lahir' => '2005-08-17',
            'alamat' => 'Jalan Merdeka 10', 'no_telepon' => '081234567890'];
    }

    public function test_guests_cannot_read_or_update_profiles(): void
    {
        $this->get('/profile')->assertRedirect('/login');
        $this->put('/profile', $this->profileData())->assertRedirect('/login');
    }

    public function test_member_can_view_profile_with_null_birth_date(): void
    {
        $anggota = Anggota::factory()->create(['tanggal_lahir' => null]);
        $this->actingAs($anggota->user)->get('/profile')->assertOk()
            ->assertSee('Profil Saya')->assertSee($anggota->nomor_anggota)
            ->assertSee(route('password.change'), false);
    }

    public function test_member_updates_only_own_personal_data(): void
    {
        $anggota = Anggota::factory()->create();
        $other = Anggota::factory()->create();
        $originalPassword = $anggota->user->password;
        $this->actingAs($anggota->user)->put('/profile', $this->profileData() + [
            'user_id' => $other->user_id, 'anggota_id' => $other->id, 'status' => 'blacklist',
            'tipe_anggota' => 'guru', 'nomor_anggota' => 'HACKED', 'no_identitas' => 'HACKED',
            'masa_berlaku_sampai' => '2099-01-01', 'password' => 'unverified-password',
            'roles' => ['super_admin'],
        ])->assertRedirect('/profile')->assertSessionHas('success');
        $updated = $anggota->fresh();
        $this->assertSame('Nama Baru', $updated->user->name);
        $this->assertSame('anggota@example.com', $updated->user->email);
        $this->assertSame('2005-08-17', $updated->tanggal_lahir->format('Y-m-d'));
        $this->assertSame('Jalan Merdeka 10', $updated->alamat);
        foreach (['user_id', 'nomor_anggota', 'tipe_anggota', 'no_identitas', 'status', 'masa_berlaku_sampai'] as $field) {
            $this->assertEquals($anggota->$field, $updated->$field);
        }
        $this->assertSame($originalPassword, $updated->user->password);
        $this->assertCount(0, $updated->user->roles);
        $this->assertSame($other->user->name, $other->fresh()->user->name);
        $this->assertSame($other->alamat, $other->fresh()->alamat);
    }

    public function test_optional_fields_and_unchanged_email_are_accepted(): void
    {
        $anggota = Anggota::factory()->create();
        $data = $this->profileData();
        $data['email'] = $anggota->user->email;
        foreach (['tempat_lahir', 'tanggal_lahir', 'alamat', 'no_telepon'] as $field) {
            $data[$field] = null;
        }
        $this->actingAs($anggota->user)->put('/profile', $data)->assertSessionHasNoErrors()->assertRedirect('/profile');
        $this->assertNull($anggota->fresh()->tanggal_lahir);
    }

    public function test_invalid_data_is_rejected_without_changes(): void
    {
        $anggota = Anggota::factory()->create();
        $data = $this->profileData();
        $data['email'] = User::factory()->create()->email;
        $data['tanggal_lahir'] = now()->addDay()->toDateString();
        $data['foto'] = UploadedFile::fake()->create('photo.svg', 10, 'image/svg+xml');
        $this->actingAs($anggota->user)->put('/profile', $data)->assertSessionHasErrors(['email', 'tanggal_lahir', 'foto']);
        $this->assertSame($anggota->alamat, $anggota->fresh()->alamat);
    }

    public function test_photo_is_replaced_only_after_valid_update(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('foto_anggota/old.jpg', 'old');
        $anggota = Anggota::factory()->create(['foto' => 'foto_anggota/old.jpg']);
        $data = $this->profileData();
        $data['foto'] = UploadedFile::fake()->image('large.jpg')->size(2049);
        $this->actingAs($anggota->user)->put('/profile', $data)->assertSessionHasErrors('foto');
        Storage::disk('public')->assertExists('foto_anggota/old.jpg');
        $data['foto'] = UploadedFile::fake()->image('new.png');
        $this->put('/profile', $data)->assertRedirect('/profile');
        Storage::disk('public')->assertExists($anggota->fresh()->foto);
        Storage::disk('public')->assertMissing('foto_anggota/old.jpg');
    }

    public function test_database_failure_keeps_old_photo_and_removes_new_upload(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('foto_anggota/old.jpg', 'old');
        $anggota = Anggota::factory()->create(['foto' => 'foto_anggota/old.jpg']);
        $data = $this->profileData();
        $data['foto'] = UploadedFile::fake()->image('new.png');
        $this->actingAs($anggota->user);
        $connection = DB::connection();
        DB::shouldReceive('connection')->andReturn($connection);
        DB::shouldReceive('transaction')->once()->andThrow(new \RuntimeException('Database unavailable'));
        $this->withoutExceptionHandling();
        try {
            $this->put('/profile', $data);
            $this->fail('Expected database failure.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Database unavailable', $exception->getMessage());
        }
        Storage::disk('public')->assertExists('foto_anggota/old.jpg');
        $this->assertSame(['foto_anggota/old.jpg'], Storage::disk('public')->allFiles('foto_anggota'));
        $this->assertSame('foto_anggota/old.jpg', $anggota->fresh()->foto);
    }

    public function test_member_cannot_edit_another_member_via_admin_routes(): void
    {
        $anggota = Anggota::factory()->create();
        $other = Anggota::factory()->create();
        $this->actingAs($anggota->user)->get(route('anggota.edit', $other))->assertForbidden();
        $this->put(route('anggota.update', $other), $this->profileData())->assertForbidden();
    }

    public function test_authorized_admin_can_view_member_form_with_null_birth_date(): void
    {
        $user = User::factory()->create();
        $permission = Permission::findOrCreate('anggota.edit', 'web');
        $user->givePermissionTo($permission);
        $anggota = Anggota::factory()->create(['tanggal_lahir' => null]);
        $this->actingAs($user)->get(route('anggota.edit', $anggota))->assertOk()->assertSee('tanggal_lahir');
    }

    public function test_user_without_member_record_gets_not_found(): void
    {
        $this->actingAs(User::factory()->create())->get('/profile')->assertNotFound();
        $this->put('/profile', $this->profileData())->assertNotFound();
    }

    public function test_password_change_requires_current_password_and_confirmation(): void
    {
        $user = User::factory()->create(['password' => Hash::make('old-secret')]);
        $this->actingAs($user)->post('/password/change', [
            'current_password' => 'wrong-secret', 'password' => 'new-secret',
            'password_confirmation' => 'different-secret',
        ])->assertSessionHasErrors(['current_password', 'password']);
        $this->assertTrue(Hash::check('old-secret', $user->fresh()->password));
    }
}
