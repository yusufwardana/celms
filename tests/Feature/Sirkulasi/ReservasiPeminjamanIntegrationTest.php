<?php

namespace Tests\Feature\Sirkulasi;

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\Reservasi;
use App\Models\User;
use App\Services\PermohonanService;
use App\Services\ReservasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;

class ReservasiPeminjamanIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_fulfilling_a_reservation_is_idempotent(): void
    {
        $admin = User::factory()->create();
        Permission::findOrCreate('sirkulasi.reservasi.approve', 'web');
        $admin->givePermissionTo('sirkulasi.reservasi.approve');
        $anggota = Anggota::factory()->create();
        $buku = Buku::factory()->create();
        Eksemplar::factory()->create(['buku_id' => $buku->id]);
        $reservasi = Reservasi::create([
            'anggota_id' => $anggota->id,
            'buku_id' => $buku->id,
            'tanggal_reservasi' => now(),
            'tanggal_kadaluarsa' => now()->addDays(3),
            'status' => 'menunggu',
        ]);

        $this->actingAs($admin)->post(route('sirkulasi.reservasi.fulfill', $reservasi));
        $this->actingAs($admin)->post(route('sirkulasi.reservasi.fulfill', $reservasi));

        $this->assertDatabaseCount('peminjaman', 1);
        $this->assertDatabaseHas('peminjaman', [
            'reservasi_id' => $reservasi->id,
            'status' => 'ready_for_pickup',
        ]);
    }

    public function test_cancelling_a_ready_reservation_releases_the_exemplar_and_cancels_the_loan(): void
    {
        $admin = User::factory()->create();
        Permission::findOrCreate('sirkulasi.reservasi.approve', 'web');
        $admin->givePermissionTo('sirkulasi.reservasi.approve');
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

        $this->actingAs($admin)->post(route('sirkulasi.reservasi.fulfill', $reservasi));
        $this->actingAs($admin)->post(route('sirkulasi.reservasi.cancel', $reservasi));

        $this->assertSame('batal', $reservasi->fresh()->status);
        $this->assertSame('tersedia', $eksemplar->fresh()->status_sirkulasi);
        $this->assertDatabaseHas('peminjaman', [
            'reservasi_id' => $reservasi->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_handover_marks_reservation_as_taken_and_borrowing_as_active(): void
    {
        $admin = User::factory()->create();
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

        $peminjaman = app(ReservasiService::class)->fulfill($reservasi, $admin);
        $detail = $peminjaman->detailPeminjaman()->first();

        app(PermohonanService::class)->handover($peminjaman, $admin, [[
            'detail_id' => $detail->id,
            'eksemplar_id' => $eksemplar->id,
        ]]);

        $this->assertSame('diambil', $reservasi->fresh()->status);
        $this->assertSame('borrowed', $peminjaman->fresh()->status);
        $this->assertSame('dipinjam', $eksemplar->fresh()->status_sirkulasi);
    }

    public function test_riwayat_shows_book_title_from_exemplar_for_legacy_detail(): void
    {
        $user = User::factory()->create();
        Permission::findOrCreate('permohonan.katalog.view', 'web');
        $user->givePermissionTo('permohonan.katalog.view');
        $anggota = Anggota::factory()->create(['user_id' => $user->id]);
        $buku = Buku::factory()->create(['judul' => 'Buku Legacy Terbaca']);
        $eksemplar = Eksemplar::factory()->create([
            'buku_id' => $buku->id,
            'status_sirkulasi' => 'dipinjam',
        ]);
        $peminjaman = Peminjaman::factory()->borrowed()->create([
            'anggota_id' => $anggota->id,
        ]);
        $detail = DetailPeminjaman::factory()->create([
            'peminjaman_id' => $peminjaman->id,
            'eksemplar_id' => $eksemplar->id,
            'buku_id' => null,
            'status' => 'dipinjam',
        ]);

        $this->actingAs($user)
            ->get(route('permohonan.riwayat'))
            ->assertOk()
            ->assertSee('Buku Legacy Terbaca')
            ->assertDontSee('Buku tidak ditemukan');
    }

    public function test_riwayat_explains_how_to_return_an_overdue_loan(): void
    {
        $user = User::factory()->create();
        Permission::findOrCreate('permohonan.katalog.view', 'web');
        $user->givePermissionTo('permohonan.katalog.view');
        $anggota = Anggota::factory()->create(['user_id' => $user->id]);
        $peminjaman = Peminjaman::factory()->overdue()->create([
            'anggota_id' => $anggota->id,
            'nomor_transaksi' => 'TRX-OVERDUE-001',
        ]);

        $this->actingAs($user)
            ->get(route('permohonan.riwayat'))
            ->assertOk()
            ->assertSee('Bawa buku ke perpustakaan')
            ->assertSee('TRX-OVERDUE-001')
            ->assertSee('Serahkan buku kepada petugas');
    }
}
