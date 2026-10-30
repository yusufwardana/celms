<?php

namespace Tests\Feature\Dashboard;

use App\Models\Anggota;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\User;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Batch 21 regression: locks DashboardService metric correctness — status
 * filtering, overdue date boundary, soft-delete exclusion, and empty-state
 * safety. These queries had zero coverage before this batch.
 */
class DashboardMetricsTest extends TestCase
{
    use RefreshDatabase;

    private DashboardService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(DashboardService::class);
    }

    public function test_empty_state_returns_zeroed_cards(): void
    {
        $stats = $this->service->getStatCards();

        $this->assertSame(0, $stats['totalEksemplar']);
        $this->assertSame(0, $stats['totalAnggota']);
        $this->assertSame(0, $stats['bukuDipinjam']);
        $this->assertSame(0, $stats['bukuTerlambat']);
    }

    public function test_total_anggota_counts_only_aktif(): void
    {
        Anggota::factory()->create(['status' => 'aktif']);
        Anggota::factory()->create(['status' => 'aktif']);
        Anggota::factory()->create(['status' => 'non-aktif']);

        $this->assertSame(2, $this->service->getStatCards()['totalAnggota']);
    }

    public function test_buku_dipinjam_counts_only_dipinjam_status(): void
    {
        DetailPeminjaman::factory()->create(['status' => 'dipinjam']);
        DetailPeminjaman::factory()->create(['status' => 'dikembalikan']);
        DetailPeminjaman::factory()->create(['status' => 'requested']);

        $this->assertSame(1, $this->service->getStatCards()['bukuDipinjam']);
    }

    public function test_buku_dipinjam_excludes_soft_deleted(): void
    {
        DetailPeminjaman::factory()->create(['status' => 'dipinjam']);
        $trashed = DetailPeminjaman::factory()->create(['status' => 'dipinjam']);
        $trashed->delete();

        $this->assertSame(1, $this->service->getStatCards()['bukuDipinjam']);
    }

    public function test_buku_terlambat_counts_overdue_only(): void
    {
        // Overdue: dipinjam + due_date in the past.
        DetailPeminjaman::factory()
            ->for(Peminjaman::factory()->create(['due_date' => Carbon::yesterday()]))
            ->create(['status' => 'dipinjam']);

        // Not overdue: due in the future.
        DetailPeminjaman::factory()
            ->for(Peminjaman::factory()->create(['due_date' => Carbon::tomorrow()]))
            ->create(['status' => 'dipinjam']);

        $stats = $this->service->getStatCards();
        $this->assertSame(2, $stats['bukuDipinjam']);
        $this->assertSame(1, $stats['bukuTerlambat']);
    }

    public function test_buku_terlambat_excludes_due_today_boundary(): void
    {
        // Due exactly today must NOT be overdue (grace until end of due day).
        DetailPeminjaman::factory()
            ->for(Peminjaman::factory()->create(['due_date' => Carbon::today()]))
            ->create(['status' => 'dipinjam']);

        $this->assertSame(0, $this->service->getStatCards()['bukuTerlambat']);
    }

    public function test_buku_terlambat_ignores_returned_detail(): void
    {
        // Returned detail on an overdue peminjaman must not count as late.
        DetailPeminjaman::factory()
            ->for(Peminjaman::factory()->create(['due_date' => Carbon::yesterday()]))
            ->create(['status' => 'dikembalikan']);

        $this->assertSame(0, $this->service->getStatCards()['bukuTerlambat']);
    }

    public function test_peminjaman_chart_groups_by_month(): void
    {
        $year = (int) date('Y');
        Peminjaman::factory()->create(['tanggal_pinjam' => Carbon::create($year, 1, 15)]);
        Peminjaman::factory()->create(['tanggal_pinjam' => Carbon::create($year, 1, 20)]);
        Peminjaman::factory()->create(['tanggal_pinjam' => Carbon::create($year, 3, 5)]);

        $chart = $this->service->getPeminjamanChart($year);

        $this->assertCount(12, $chart);
        $this->assertSame(2, $chart[0]);  // January
        $this->assertSame(0, $chart[1]);  // February
        $this->assertSame(1, $chart[2]);  // March
    }

    public function test_available_years_always_includes_current_year(): void
    {
        $this->assertContains((int) date('Y'), $this->service->getAvailableYears());
    }

    public function test_total_eksemplar_excludes_soft_deleted(): void
    {
        Eksemplar::factory()->count(2)->create();
        Eksemplar::factory()->create()->delete();

        $this->assertSame(2, $this->service->getStatCards()['totalEksemplar']);
    }

    public function test_overdue_dashboard_guides_member_to_return_books_to_staff(): void
    {
        $role = Role::firstOrCreate(['name' => 'anggota', 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::firstOrCreate([
            'name' => 'dashboard.view',
            'guard_name' => 'web',
        ]));
        $user = User::factory()->create();
        $user->assignRole('anggota');
        $member = Anggota::factory()->create(['user_id' => $user->id]);
        $peminjaman = Peminjaman::factory()->overdue()->create(['anggota_id' => $member->id]);
        DetailPeminjaman::factory()->create([
            'peminjaman_id' => $peminjaman->id,
            'status' => 'dipinjam',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Bawa buku ke perpustakaan')
            ->assertSee('Serahkan buku kepada petugas')
            ->assertSee('Lihat detail pinjaman');
    }
}
