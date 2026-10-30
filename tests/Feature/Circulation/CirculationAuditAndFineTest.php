<?php

namespace Tests\Feature\Circulation;

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\Buku;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\Setting;
use App\Models\User;
use App\Services\DendaService;
use App\Services\PermohonanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresi untuk dua perbaikan alur sirkulasi:
 *
 * 1. Tarif denda mengikuti kebijakan per tipe anggota, bukan hanya setting global.
 * 2. Transaksi inti (permohonan, pengembalian, denda) meninggalkan jejak audit.
 */
class CirculationAuditAndFineTest extends TestCase
{
    use RefreshDatabase;

    public function test_return_fine_uses_member_type_rate_from_circulation_policy(): void
    {
        Setting::set('denda_per_hari', 1000, 'integer');
        Setting::set('sirkulasi.kebijakan.guru', ['fine_rate' => 2500], 'json');

        $anggota = Anggota::factory()->create(['tipe_anggota' => 'guru']);
        $admin = User::factory()->create();

        $buku = Buku::factory()->create();
        $eksemplar = Eksemplar::factory()->dipinjam()->create(['buku_id' => $buku->id, 'harga' => 50000]);

        $peminjaman = Peminjaman::factory()->overdue()->create([
            'anggota_id' => $anggota->id,
            'due_date' => now()->subDays(3)->toDateString(),
        ]);

        $detail = DetailPeminjaman::factory()->create([
            'peminjaman_id' => $peminjaman->id,
            'eksemplar_id' => $eksemplar->id,
            'status' => 'dipinjam',
        ]);

        app(PermohonanService::class)->processReturn($peminjaman, $admin, [
            $detail->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
        ]);

        $denda = Denda::where('detail_peminjaman_id', $detail->id)->firstOrFail();

        $this->assertSame('2500.00', (string) $denda->tarif_per_hari);
        $this->assertSame(3, (int) $denda->jumlah_hari_terlambat);
        $this->assertSame('7500.00', (string) $denda->total_denda);
    }

    public function test_return_writes_audit_trail_row(): void
    {
        $anggota = Anggota::factory()->create(['tipe_anggota' => 'siswa']);
        $admin = User::factory()->create();
        $buku = Buku::factory()->create();
        $eksemplar = Eksemplar::factory()->dipinjam()->create(['buku_id' => $buku->id]);

        $peminjaman = Peminjaman::factory()->overdue()->create([
            'anggota_id' => $anggota->id,
            'due_date' => now()->subDay()->toDateString(),
        ]);

        $detail = DetailPeminjaman::factory()->create([
            'peminjaman_id' => $peminjaman->id,
            'eksemplar_id' => $eksemplar->id,
            'status' => 'dipinjam',
        ]);

        app(PermohonanService::class)->processReturn($peminjaman, $admin, [
            $detail->id => ['kembalikan' => 1, 'kondisi_kembali' => 'baik'],
        ]);

        $log = AuditLog::where('action', 'peminjaman_return')->firstOrFail();

        $this->assertSame(Peminjaman::class, $log->model_type);
        $this->assertSame($peminjaman->id, (int) $log->model_id);
        $this->assertSame('returned', $log->after_data['status']);
    }

    public function test_paying_fine_is_locked_and_audited_once(): void
    {
        $admin = User::factory()->create();
        $denda = Denda::factory()->create(['status_pembayaran' => 'belum_lunas']);

        app(DendaService::class)->bayar($denda, $admin->id);

        $this->assertSame('lunas', $denda->fresh()->status_pembayaran);
        $this->assertSame(1, AuditLog::where('action', 'denda_bayar')->count());

        $this->expectException(\RuntimeException::class);
        try {
            app(DendaService::class)->bayar($denda->fresh(), $admin->id);
        } finally {
            $this->assertSame(1, AuditLog::where('action', 'denda_bayar')->count());
        }
    }

    public function test_waiving_fine_records_reason_and_audit(): void
    {
        $admin = User::factory()->create();
        $denda = Denda::factory()->create(['status_pembayaran' => 'belum_lunas']);

        app(DendaService::class)->waive($denda, $admin->id, 'Dispensasi siswa berprestasi');

        $fresh = $denda->fresh();
        $this->assertSame('waived', $fresh->status_pembayaran);
        $this->assertSame('Dispensasi siswa berprestasi', $fresh->alasan_waive);

        $log = AuditLog::where('action', 'denda_waive')->firstOrFail();
        $this->assertSame('Dispensasi siswa berprestasi', $log->after_data['alasan_waive']);
    }

    public function test_approving_request_writes_status_transition(): void
    {
        $admin = User::factory()->create();
        $peminjaman = Peminjaman::factory()->waitingApproval()->create();

        app(PermohonanService::class)->approve($peminjaman, $admin);

        $log = AuditLog::where('action', 'peminjaman_approve')->firstOrFail();

        $this->assertSame('waiting_approval', $log->before_data['status']);
        $this->assertSame('approved', $log->after_data['status']);
    }
}
