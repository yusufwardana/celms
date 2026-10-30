<?php

namespace Tests\Feature\Sirkulasi;

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\Eksemplar;
use App\Models\Reservasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;

class ReservasiPengunjungTest extends TestCase
{
    use RefreshDatabase;

    private function actingAdmin(array $perms): User
    {
        $user = User::factory()->create();
        foreach ($perms as $p) {
            Permission::findOrCreate($p, 'web');
            $user->givePermissionTo($p);
        }

        return $user;
    }

    public function test_reservasi_index_renders(): void
    {
        $user = $this->actingAdmin(['sirkulasi.reservasi.view']);

        $this->actingAs($user)
            ->get(route('sirkulasi.reservasi.index'))
            ->assertOk()
            ->assertViewIs('sirkulasi.reservasi.index');
    }

    public function test_reservasi_fulfill_creates_ready_for_pickup_borrowing(): void
    {
        $user = $this->actingAdmin(['sirkulasi.reservasi.approve']);
        $anggota = Anggota::factory()->create();
        $buku = Buku::factory()->create();
        $eksemplar = Eksemplar::factory()->create(['buku_id' => $buku->id]);
        $reservasi = Reservasi::create([
            'anggota_id' => $anggota->id,
            'buku_id' => $buku->id,
            'tanggal_reservasi' => now(),
            'tanggal_kadaluarsa' => now()->addDays(3),
            'status' => 'menunggu',
        ]);

        $this->actingAs($user)
            ->post(route('sirkulasi.reservasi.fulfill', $reservasi))
            ->assertRedirect();

        $this->assertSame('tersedia', $reservasi->fresh()->status);
        $this->assertSame('dipesan', $eksemplar->fresh()->status_sirkulasi);
        $this->assertDatabaseHas('peminjaman', [
            'reservasi_id' => $reservasi->id,
            'status' => 'ready_for_pickup',
        ]);
    }

    public function test_reservasi_index_filters_using_stored_status_values(): void
    {
        $user = $this->actingAdmin(['sirkulasi.reservasi.view']);
        $anggota = Anggota::factory()->create();
        $buku = Buku::factory()->create();

        Reservasi::create([
            'anggota_id' => $anggota->id,
            'buku_id' => $buku->id,
            'tanggal_reservasi' => now(),
            'tanggal_kadaluarsa' => now()->addDays(3),
            'status' => 'menunggu',
        ]);
        Reservasi::create([
            'anggota_id' => $anggota->id,
            'buku_id' => $buku->id,
            'tanggal_reservasi' => now()->subMinute(),
            'tanggal_kadaluarsa' => now()->addDays(3),
            'status' => 'batal',
        ]);

        $this->actingAs($user)
            ->get(route('sirkulasi.reservasi.index', ['status' => 'menunggu']))
            ->assertOk()
            ->assertSee('Menunggu')
            ->assertDontSee('bg-secondary">Batal');
    }

    public function test_reservasi_index_shows_actions_only_for_waiting_reservations_with_approval_permission(): void
    {
        $user = $this->actingAdmin([
            'sirkulasi.reservasi.view',
            'sirkulasi.reservasi.approve',
        ]);
        $anggota = Anggota::factory()->create();
        $buku = Buku::factory()->create();

        Reservasi::create([
            'anggota_id' => $anggota->id,
            'buku_id' => $buku->id,
            'tanggal_reservasi' => now(),
            'tanggal_kadaluarsa' => now()->addDays(3),
            'status' => 'menunggu',
        ]);
        Reservasi::create([
            'anggota_id' => $anggota->id,
            'buku_id' => $buku->id,
            'tanggal_reservasi' => now()->subMinute(),
            'tanggal_kadaluarsa' => now()->addDays(3),
            'status' => 'tersedia',
        ]);

        $response = $this->actingAs($user)
            ->get(route('sirkulasi.reservasi.index'))
            ->assertOk();

        $response->assertSee('Penuhi')
            ->assertSee('Batal')
            ->assertSee('Tersedia');
    }

    public function test_reservasi_index_explains_when_status_filter_has_no_results(): void
    {
        $user = $this->actingAdmin(['sirkulasi.reservasi.view']);

        $this->actingAs($user)
            ->get(route('sirkulasi.reservasi.index', ['status' => 'diambil']))
            ->assertOk()
            ->assertSee('Tidak ada reservasi dengan status Diambil.');
    }

    public function test_reservasi_index_exposes_accessible_filter_and_action_hooks(): void
    {
        $user = $this->actingAdmin([
            'sirkulasi.reservasi.view',
            'sirkulasi.reservasi.approve',
        ]);
        $anggota = Anggota::factory()->create();
        $buku = Buku::factory()->create();

        Reservasi::create([
            'anggota_id' => $anggota->id,
            'buku_id' => $buku->id,
            'tanggal_reservasi' => now(),
            'tanggal_kadaluarsa' => now()->addDays(3),
            'status' => 'menunggu',
        ]);

        $this->actingAs($user)
            ->get(route('sirkulasi.reservasi.index'))
            ->assertOk()
            ->assertSee('for="reservation-status"', false)
            ->assertSee('id="reservation-status"', false)
            ->assertSee('class="reservation-actions"', false)
            ->assertSee('onsubmit="return confirm(', false);
    }

    public function test_pengunjung_index_renders(): void
    {
        $user = $this->actingAdmin(['sirkulasi.pengunjung.view']);

        $this->actingAs($user)
            ->get(route('sirkulasi.pengunjung.index'))
            ->assertOk()
            ->assertViewIs('sirkulasi.pengunjung.index');
    }

    public function test_pengunjung_store_persists(): void
    {
        $user = $this->actingAdmin(['sirkulasi.pengunjung.create']);

        $this->actingAs($user)
            ->post(route('sirkulasi.pengunjung.store'), [
                'nama' => 'Budi',
                'tipe_pengunjung' => 'siswa',
                'tujuan_kunjungan' => 'Membaca',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('buku_tamu', ['nama' => 'Budi', 'tujuan_kunjungan' => 'Membaca']);
    }
}
