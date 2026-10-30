<?php

namespace Tests\Feature\Laporan;

use App\Models\Peminjaman;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;

/**
 * BUG-22-001 regression: the peminjaman report previously filtered on legacy
 * status vocabulary only (dipinjam/dikembalikan/terlambat), so every transaction
 * produced by the current PermohonanService workflow — which writes canonical
 * borrowed/returned/overdue — was silently excluded from the report. This locks
 * the report to include canonical + legacy transactional statuses and exclude
 * non-transactional workflow states (draft/waiting_approval/etc).
 */
class PeminjamanReportStatusTest extends TestCase
{
    use RefreshDatabase;

    private function viewer(): User
    {
        Permission::findOrCreate('laporan.view', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('laporan.view');

        return $user;
    }

    private function generate(User $user)
    {
        return $this->actingAs($user)->get(route('laporan.generate', [
            'tipe_laporan' => 'peminjaman',
            'start_date' => Carbon::now()->subMonth()->toDateString(),
            'end_date' => Carbon::now()->addMonth()->toDateString(),
        ]));
    }

    private function reportIds($response): array
    {
        return collect($response->viewData('data'))->pluck('id')->all();
    }

    public function test_report_includes_canonical_borrowed_status(): void
    {
        $p = Peminjaman::factory()->borrowed()->create();

        $ids = $this->reportIds($this->generate($this->viewer())->assertOk());

        $this->assertContains($p->id, $ids);
    }

    public function test_report_includes_canonical_returned_and_overdue(): void
    {
        $returned = Peminjaman::factory()->returned()->create();
        $overdue = Peminjaman::factory()->overdue()->create();

        $ids = $this->reportIds($this->generate($this->viewer())->assertOk());

        $this->assertContains($returned->id, $ids);
        $this->assertContains($overdue->id, $ids);
    }

    public function test_report_still_includes_legacy_statuses(): void
    {
        $legacy = Peminjaman::factory()->create([
            'status' => Peminjaman::STATUS_LEGACY_DIPINJAM,
        ]);

        $ids = $this->reportIds($this->generate($this->viewer())->assertOk());

        $this->assertContains($legacy->id, $ids);
    }

    public function test_report_excludes_non_transactional_workflow_states(): void
    {
        $draft = Peminjaman::factory()->draft()->create();
        $waiting = Peminjaman::factory()->waitingApproval()->create();
        $approved = Peminjaman::factory()->approved()->create();
        $ready = Peminjaman::factory()->readyForPickup()->create();
        $cancelled = Peminjaman::factory()->create(['status' => Peminjaman::STATUS_CANCELLED]);
        $rejected = Peminjaman::factory()->create(['status' => Peminjaman::STATUS_REJECTED]);

        $ids = $this->reportIds($this->generate($this->viewer())->assertOk());

        foreach ([$draft, $waiting, $approved, $ready, $cancelled, $rejected] as $excluded) {
            $this->assertNotContains($excluded->id, $ids);
        }
    }

    public function test_report_respects_date_range_boundary(): void
    {
        $inRange = Peminjaman::factory()->borrowed()->create([
            'tanggal_pinjam' => Carbon::now()->toDateString(),
        ]);
        $outOfRange = Peminjaman::factory()->borrowed()->create([
            'tanggal_pinjam' => Carbon::now()->subYear()->toDateString(),
        ]);

        $ids = $this->reportIds($this->generate($this->viewer())->assertOk());

        $this->assertContains($inRange->id, $ids);
        $this->assertNotContains($outOfRange->id, $ids);
    }
}
