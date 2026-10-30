<?php

namespace Tests\Feature\Circulation;

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\Setting;
use App\Models\User;
use App\Services\PermohonanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

/**
 * Circulation regression suite for CIRCULATION FIX PACK v1.
 *
 * Runs against MySQL (devlib_test). Covers late-fine, BUG-012 (kondisi→status
 * mapping), BUG-014 (partial + idempotent return), BUG-015 (null eksemplar guard).
 * BUG-013 (requested/dipesan states) is CLOSED — those values are valid on the
 * real MySQL enum; the state-producer tests below simply document them.
 */
class CirculationVerificationTest extends TestCase
{
    use RefreshDatabase;

    private PermohonanService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(PermohonanService::class);
    }

    private function makeMember(): Anggota
    {
        $user = User::factory()->create();

        return Anggota::factory()->create(['user_id' => $user->id]);
    }

    private function borrowedLoanWithDetails(int $copies = 1, int $lateDays = 0): Peminjaman
    {
        $anggota = $this->makeMember();
        $buku = Buku::factory()->create();

        $due = now()->subDays($lateDays)->toDateString();

        $peminjaman = Peminjaman::factory()->borrowed()->create([
            'anggota_id' => $anggota->id,
            'due_date' => $due,
            'tanggal_pinjam' => now()->subDays(7)->toDateString(),
        ]);

        for ($i = 0; $i < $copies; $i++) {
            $eks = Eksemplar::factory()->dipinjam()->create(['buku_id' => $buku->id]);
            DetailPeminjaman::factory()->create([
                'peminjaman_id' => $peminjaman->id,
                'eksemplar_id' => $eks->id,
                'buku_id' => $buku->id,
                'status' => 'dipinjam',
            ]);
        }

        return $peminjaman->fresh('detailPeminjaman');
    }

    // ================================================================
    // STATE PRODUCERS (BUG-013 closed — documents valid MySQL states)
    // ================================================================

    /** submitRequest writes detail.status = 'requested' (valid on MySQL). */
    public function test_submit_writes_requested_status(): void
    {
        $anggota = $this->makeMember();
        $buku = Buku::factory()->create();
        Eksemplar::factory()->create(['buku_id' => $buku->id, 'status_sirkulasi' => 'tersedia']);

        $peminjaman = $this->service->submitRequest($anggota->user, [$buku->id], 'test');

        $detail = $peminjaman->detailPeminjaman()->first();
        $this->assertSame('requested', $detail->status);
    }

    /** readyForPickup writes detail.status = 'dipesan' + parks eksemplar 'dipesan'. */
    public function test_ready_for_pickup_writes_dipesan_status(): void
    {
        $anggota = $this->makeMember();
        $buku = Buku::factory()->create();
        $eks = Eksemplar::factory()->create(['buku_id' => $buku->id, 'status_sirkulasi' => 'tersedia']);

        $peminjaman = Peminjaman::factory()->approved()->create(['anggota_id' => $anggota->id]);
        DetailPeminjaman::factory()->create([
            'peminjaman_id' => $peminjaman->id,
            'eksemplar_id' => null,
            'buku_id' => $buku->id,
            'status' => 'requested',
        ]);

        $admin = User::factory()->create();
        $this->service->readyForPickup($peminjaman->fresh(), $admin);

        $detail = $peminjaman->detailPeminjaman()->first();
        $this->assertSame('dipesan', $detail->status);
        $this->assertSame('dipesan', $eks->fresh()->status_sirkulasi);
    }

    // ================================================================
    // TEST 1 — on-time return: no late fine
    // ================================================================

    public function test_on_time_return_creates_no_late_fine(): void
    {
        $peminjaman = $this->borrowedLoanWithDetails(copies: 1, lateDays: 0);
        $detail = $peminjaman->detailPeminjaman()->first();
        $admin = User::factory()->create();

        $this->service->processReturn($peminjaman->fresh(), $admin, [
            $detail->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
        ]);

        $this->assertSame(0, Denda::where('detail_peminjaman_id', $detail->id)->count());
        $this->assertSame('tersedia', $detail->eksemplar->fresh()->status_sirkulasi);
    }

    // ================================================================
    // TEST 2 — 1 day late: fine = 1 x tariff
    // ================================================================

    public function test_one_day_late_fine_equals_tariff(): void
    {
        $tarif = (int) (Setting::get('denda_per_hari') ?: 1000);
        $peminjaman = $this->borrowedLoanWithDetails(copies: 1, lateDays: 1);
        $detail = $peminjaman->detailPeminjaman()->first();
        $admin = User::factory()->create();

        $this->service->processReturn($peminjaman->fresh(), $admin, [
            $detail->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
        ]);

        $denda = Denda::where('detail_peminjaman_id', $detail->id)->first();
        $this->assertNotNull($denda, '1 day late should create a denda.');
        $this->assertEquals($tarif, (int) $denda->total_denda);
        $this->assertEquals(1, (int) $denda->jumlah_hari_terlambat);
    }

    // ================================================================
    // TEST 3 — 4 days late: fine = 4 x tariff
    // ================================================================

    public function test_four_days_late_fine_equals_four_times_tariff(): void
    {
        $tarif = (int) (Setting::get('denda_per_hari') ?: 1000);
        $lateDays = 4;

        $peminjaman = $this->borrowedLoanWithDetails(copies: 1, lateDays: $lateDays);
        $detail = $peminjaman->detailPeminjaman()->first();
        $admin = User::factory()->create();

        $this->service->processReturn($peminjaman->fresh(), $admin, [
            $detail->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
        ]);

        $denda = Denda::where('detail_peminjaman_id', $detail->id)->first();
        $this->assertNotNull($denda, 'Late return should create a denda.');

        $expected = $lateDays * $tarif;
        $this->assertEquals($expected, (int) $denda->total_denda,
            "Late fine expected {$expected} (={$lateDays}d x {$tarif}); actual {$denda->total_denda}.");
        $this->assertEquals($lateDays, (int) $denda->jumlah_hari_terlambat);
    }

    // ================================================================
    // TEST 4 — return damaged: no SQL error, valid eksemplar status
    // ================================================================

    public function test_return_damaged_maps_to_valid_eksemplar_status(): void
    {
        $peminjaman = $this->borrowedLoanWithDetails(copies: 1);
        $detail = $peminjaman->detailPeminjaman()->first();
        $this->assertSame('dipinjam', $detail->eksemplar->status_sirkulasi);

        $admin = User::factory()->create();

        // kondisi_kembali enum from the return form = [baik,rusak,hilang].
        $this->service->processReturn($peminjaman, $admin, [
            $detail->id => ['kembalikan' => 1, 'kondisi_kembali' => 'rusak'],
        ]);

        $written = $detail->eksemplar->fresh()->status_sirkulasi;

        // 'rusak' maps to canonical existing enum value 'rusak_ringan'.
        $this->assertSame('rusak_ringan', $written);
        $this->assertContains(
            $written,
            ['tersedia', 'dipesan', 'dipinjam', 'weeding', 'rusak_ringan', 'rusak_berat', 'hilang'],
            'Returned status_sirkulasi must be a valid enum value.'
        );
    }

    // ================================================================
    // TEST 5 — return lost: eksemplar = hilang, fine includes book price
    // ================================================================

    public function test_lost_book_fine_includes_price(): void
    {
        $peminjaman = $this->borrowedLoanWithDetails(copies: 1, lateDays: 0);
        $detail = $peminjaman->detailPeminjaman()->first();
        $harga = (float) $detail->eksemplar->harga;
        $admin = User::factory()->create();

        $this->service->processReturn($peminjaman->fresh(), $admin, [
            $detail->id => ['kembalikan' => 1, 'kondisi_kembali' => 'hilang'],
        ]);

        $denda = Denda::where('detail_peminjaman_id', $detail->id)->first();
        $this->assertNotNull($denda, 'Lost book should create a denda.');
        $this->assertEquals((int) $harga, (int) $denda->total_denda,
            'On-time lost book fine should equal book price.');
        $this->assertSame('hilang', $detail->eksemplar->fresh()->status_sirkulasi);
    }

    // ================================================================
    // TEST 6 — partial return: parent NOT returned while a detail outstanding
    // ================================================================

    public function test_partial_return_keeps_parent_not_returned(): void
    {
        $peminjaman = $this->borrowedLoanWithDetails(copies: 2);
        $details = $peminjaman->detailPeminjaman()->get();
        $first = $details[0];
        $second = $details[1];
        $admin = User::factory()->create();

        $this->service->processReturn($peminjaman->fresh(), $admin, [
            $first->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
        ]);

        $this->assertSame('dikembalikan', $first->fresh()->status);
        $this->assertNotSame('dikembalikan', $second->fresh()->status);
        $this->assertNotSame(Peminjaman::STATUS_RETURNED, $peminjaman->fresh()->status);
    }

    // ================================================================
    // TEST 7 — complete return: all details returned, parent RETURNED
    // ================================================================

    public function test_complete_return_marks_parent_returned(): void
    {
        $peminjaman = $this->borrowedLoanWithDetails(copies: 2);
        $details = $peminjaman->detailPeminjaman()->get();
        $admin = User::factory()->create();

        $this->service->processReturn($peminjaman->fresh(), $admin, [
            $details[0]->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
            $details[1]->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
        ]);

        $this->assertSame('dikembalikan', $details[0]->fresh()->status);
        $this->assertSame('dikembalikan', $details[1]->fresh()->status);
        $this->assertSame(Peminjaman::STATUS_RETURNED, $peminjaman->fresh()->status);
    }

    // ================================================================
    // TEST 8 — duplicate return: idempotent, no SQL error, no duplicate denda
    // ================================================================

    public function test_duplicate_return_is_idempotent(): void
    {
        $peminjaman = $this->borrowedLoanWithDetails(copies: 2, lateDays: 3);
        $details = $peminjaman->detailPeminjaman()->get();
        $first = $details[0];
        $second = $details[1];
        $admin = User::factory()->create();

        // First: only detail #1 (partial, late => denda on #1).
        $this->service->processReturn($peminjaman->fresh(), $admin, [
            $first->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
        ]);
        $this->assertSame('dikembalikan', $first->fresh()->status);
        $this->assertNotSame(Peminjaman::STATUS_RETURNED, $peminjaman->fresh()->status);
        $dendaFirstCount = Denda::where('detail_peminjaman_id', $first->id)->count();
        $this->assertSame(1, $dendaFirstCount);

        // Second: re-include ALREADY-returned #1 + new #2. No error expected.
        $this->service->processReturn($peminjaman->fresh(), $admin, [
            $first->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
            $second->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
        ]);

        // #1 not double-processed; #2 processed; parent now returned.
        $this->assertSame(1, Denda::where('detail_peminjaman_id', $first->id)->count(),
            'Already-returned detail must not receive a duplicate denda.');
        $this->assertSame('dikembalikan', $second->fresh()->status);
        $this->assertSame(Peminjaman::STATUS_RETURNED, $peminjaman->fresh()->status);
    }

    public function test_return_with_existing_fine_does_not_insert_duplicate(): void
    {
        $peminjaman = $this->borrowedLoanWithDetails(copies: 1, lateDays: 3);
        $detail = $peminjaman->detailPeminjaman()->first();
        $admin = User::factory()->create();
        $existingFine = Denda::create([
            'detail_peminjaman_id' => $detail->id,
            'anggota_id' => $peminjaman->anggota_id,
            'jumlah_hari_terlambat' => 3,
            'tarif_per_hari' => 1000,
            'total_denda' => 3000,
            'status_pembayaran' => 'belum_lunas',
            'user_id' => $admin->id,
        ]);

        $this->service->processReturn($peminjaman->fresh(), $admin, [
            $detail->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
        ]);

        $this->assertSame(1, Denda::where('detail_peminjaman_id', $detail->id)->count());
        $this->assertSame($existingFine->id, Denda::where('detail_peminjaman_id', $detail->id)->value('id'));
        $this->assertSame('dikembalikan', $detail->fresh()->status);
    }

    public function test_return_rejects_a_detail_from_another_transaction(): void
    {
        $peminjaman = $this->borrowedLoanWithDetails(copies: 1);
        $otherLoan = $this->borrowedLoanWithDetails(copies: 1);
        $otherDetail = $otherLoan->detailPeminjaman()->first();
        $admin = User::factory()->create();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Detail buku tidak sesuai dengan transaksi pengembalian.');

        $this->service->processReturn($peminjaman, $admin, [
            $otherDetail->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
        ]);
    }

    // ================================================================
    // TEST 9 — null eksemplar: no crash, no mutation, no invalid fine
    // ================================================================

    public function test_return_detail_with_null_eksemplar_is_skipped_safely(): void
    {
        $anggota = $this->makeMember();
        $buku = Buku::factory()->create();

        $peminjaman = Peminjaman::factory()->borrowed()->create([
            'anggota_id' => $anggota->id,
            'due_date' => now()->addDays(1)->toDateString(),
        ]);
        // Detail never handed over => eksemplar_id NULL (nullable column).
        $detail = DetailPeminjaman::factory()->create([
            'peminjaman_id' => $peminjaman->id,
            'eksemplar_id' => null,
            'buku_id' => $buku->id,
            'status' => 'dipinjam',
        ]);

        $admin = User::factory()->create();

        // Must not throw, must not create a fine, must not mark the detail returned.
        $this->service->processReturn($peminjaman->fresh(), $admin, [
            $detail->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
        ]);

        $this->assertSame('dipinjam', $detail->fresh()->status,
            'Detail without eksemplar was never physically borrowed; must not be marked returned.');
        $this->assertSame(0, Denda::where('detail_peminjaman_id', $detail->id)->count());
        $this->assertNotSame(Peminjaman::STATUS_RETURNED, $peminjaman->fresh()->status);
    }

    // ================================================================
    // TEST 10 — late + lost: both components applied
    // ================================================================

    public function test_late_and_lost_applies_both_components(): void
    {
        $tarif = (int) (Setting::get('denda_per_hari') ?: 1000);
        $lateDays = 4;

        $peminjaman = $this->borrowedLoanWithDetails(copies: 1, lateDays: $lateDays);
        $detail = $peminjaman->detailPeminjaman()->first();
        $harga = (float) $detail->eksemplar->harga;
        $admin = User::factory()->create();

        $this->service->processReturn($peminjaman->fresh(), $admin, [
            $detail->id => ['kembalikan' => 1, 'kondisi_kembali' => 'hilang'],
        ]);

        $denda = Denda::where('detail_peminjaman_id', $detail->id)->first();
        $this->assertNotNull($denda, 'Late + lost should create a denda.');

        $expected = ($lateDays * $tarif) + (int) $harga;
        $this->assertEquals($expected, (int) $denda->total_denda,
            "Late+lost fine expected {$expected} (={$lateDays}d x {$tarif} + {$harga}).");
        $this->assertSame('hilang', $detail->eksemplar->fresh()->status_sirkulasi);
    }

    // ================================================================
    // BUG-B10-01 — handover to a DIFFERENT copy releases the parked one
    // ================================================================

    public function test_handover_different_copy_releases_parked_copy(): void
    {
        $anggota = $this->makeMember();
        $buku = Buku::factory()->create();
        $copyA = Eksemplar::factory()->create(['buku_id' => $buku->id, 'status_sirkulasi' => 'tersedia']);
        $copyB = Eksemplar::factory()->create(['buku_id' => $buku->id, 'status_sirkulasi' => 'tersedia']);
        $admin = User::factory()->create();

        $p = $this->service->submitRequest($anggota->user, [$buku->id]);
        $p = $this->service->approve($p->fresh(), $admin);
        $p = $this->service->readyForPickup($p->fresh(), $admin);

        $detail = $p->detailPeminjaman()->first();
        $parked = $detail->requested_eksemplar_id;
        $other = $parked === $copyA->id ? $copyB : $copyA;
        $this->assertSame('dipesan', Eksemplar::find($parked)->status_sirkulasi);

        // Admin hands over the OTHER copy (e.g. scanned a different shelf copy).
        $this->service->handover($p->fresh(), $admin, [
            ['detail_id' => $detail->id, 'eksemplar_id' => $other->id],
        ]);

        $this->assertSame('dipinjam', $other->fresh()->status_sirkulasi);
        // Previously the parked copy leaked as 'dipesan' forever.
        $this->assertSame('tersedia', Eksemplar::find($parked)->status_sirkulasi,
            'Parked copy must be released when a different copy is handed over.');
    }

    // ================================================================
    // HAPPY PATH — full workflow (submit → approve → ready → handover → return)
    // ================================================================

    public function test_happy_path_full_workflow(): void
    {
        $anggota = $this->makeMember();
        $buku = Buku::factory()->create();
        $eks = Eksemplar::factory()->create(['buku_id' => $buku->id, 'status_sirkulasi' => 'tersedia']);
        $admin = User::factory()->create();

        $p = $this->service->submitRequest($anggota->user, [$buku->id]);
        $this->assertSame(Peminjaman::STATUS_WAITING_APPROVAL, $p->status);
        $this->assertSame('requested', $p->detailPeminjaman()->first()->status);

        $p = $this->service->approve($p->fresh(), $admin);
        $this->assertSame(Peminjaman::STATUS_APPROVED, $p->status);

        $p = $this->service->readyForPickup($p->fresh(), $admin);
        $this->assertSame(Peminjaman::STATUS_READY_FOR_PICKUP, $p->status);
        $this->assertSame('dipesan', $eks->fresh()->status_sirkulasi);

        $detail = $p->detailPeminjaman()->first();
        $p = $this->service->handover($p->fresh(), $admin, [
            ['detail_id' => $detail->id, 'eksemplar_id' => $eks->id],
        ]);
        $this->assertSame(Peminjaman::STATUS_BORROWED, $p->status);
        $this->assertNotNull($p->tanggal_pinjam);
        $this->assertNotNull($p->due_date);
        $this->assertSame('dipinjam', $eks->fresh()->status_sirkulasi);
        $this->assertSame('dipinjam', $detail->fresh()->status);

        $p = $this->service->processReturn($p->fresh(), $admin, [
            $detail->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
        ]);
        $this->assertSame(Peminjaman::STATUS_RETURNED, $p->status);
        $this->assertSame('dikembalikan', $detail->fresh()->status);
        $this->assertSame('tersedia', $eks->fresh()->status_sirkulasi);
        $this->assertSame(0, Denda::where('detail_peminjaman_id', $detail->id)->count());
    }
}
