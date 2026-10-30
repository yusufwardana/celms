<?php

namespace Tests\Feature\Dashboard;

use App\Models\Anggota;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Peminjaman;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\LoanNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Carbon;

class MemberLoanNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_cards_are_scoped_to_the_authenticated_member(): void
    {
        $memberA = Anggota::factory()->create();
        $memberB = Anggota::factory()->create();

        $this->makeBorrowedLoan($memberA, Carbon::yesterday());
        $this->makeBorrowedLoan($memberB, Carbon::yesterday());

        $stats = app(DashboardService::class)->getMemberStatCards($memberA->user);

        $this->assertSame(1, $stats['bukuSaya']);
        $this->assertSame(1, $stats['bukuTerlambat']);

        $this->assertSame(0, app(DashboardService::class)->getMemberStatCards(
            User::factory()->create()
        )['bukuSaya']);
    }

    public function test_returned_books_and_paid_fines_are_not_counted(): void
    {
        $member = Anggota::factory()->create();
        $loan = $this->makeBorrowedLoan($member, Carbon::yesterday());
        $loan->detailPeminjaman()->update(['status' => 'dikembalikan']);
        Denda::factory()->create([
            'anggota_id' => $member->id,
            'detail_peminjaman_id' => $loan->detailPeminjaman()->first()->id,
            'status_pembayaran' => 'lunas',
        ]);

        $stats = app(DashboardService::class)->getMemberStatCards($member->user);

        $this->assertSame(0, $stats['bukuSaya']);
        $this->assertSame(0, $stats['bukuTerlambat']);
        $this->assertSame(0.0, $stats['dendaBelumLunas']);
    }

    public function test_user_without_member_relation_gets_zero_cards(): void
    {
        $stats = app(DashboardService::class)->getMemberStatCards(User::factory()->create());

        $this->assertSame(0, $stats['bukuSaya']);
        $this->assertSame(0, $stats['bukuTerlambat']);
        $this->assertSame(0, $stats['dendaBelumLunas']);
        $this->assertSame(0, $stats['permohonanAktif']);
    }

    public function test_loan_reminders_are_idempotent_and_scoped_to_the_member(): void
    {
        $memberA = Anggota::factory()->create();
        $memberB = Anggota::factory()->create();
        $this->makeBorrowedLoan($memberA, Carbon::yesterday());
        $this->makeBorrowedLoan($memberB, Carbon::yesterday());

        $service = app(LoanNotificationService::class);
        $service->syncForUser($memberA->user);
        $service->syncForUser($memberA->user);

        $this->assertSame(2, $memberA->user->notifications()->count());
        $this->assertSame(0, $memberB->user->notifications()->count());
        $this->assertSame(2, $memberA->user->unreadNotifications()->count());
    }

    public function test_unpaid_fine_creates_one_member_reminder(): void
    {
        $member = Anggota::factory()->create();
        $loan = $this->makeBorrowedLoan($member, Carbon::tomorrow());
        Denda::factory()->create([
            'anggota_id' => $member->id,
            'detail_peminjaman_id' => $loan->detailPeminjaman()->first()->id,
            'total_denda' => 6000,
        ]);

        $service = app(LoanNotificationService::class);
        $service->syncForUser($member->user);
        $service->syncForUser($member->user);

        $this->assertSame(3, $member->user->notifications()->count());
        $this->assertTrue($member->user->notifications->contains(
            fn ($notification) => $notification->data['message'] === 'Anda memiliki denda sebesar Rp 6.000 yang belum lunas.'
        ));
    }

    private function makeBorrowedLoan(Anggota $member, Carbon $dueDate): Peminjaman
    {
        $loan = Peminjaman::factory()->borrowed()->create([
            'anggota_id' => $member->id,
            'due_date' => $dueDate,
        ]);

        DetailPeminjaman::factory()->create([
            'peminjaman_id' => $loan->id,
            'status' => 'dipinjam',
        ]);

        return $loan;
    }
}
