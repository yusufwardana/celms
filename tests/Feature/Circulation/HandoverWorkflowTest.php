<?php

namespace Tests\Feature\Circulation;

use App\Models\Buku;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\User;
use App\Services\PermohonanService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HandoverWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private function readyLoan(): array
    {
        $book = Buku::factory()->create();
        $copy = Eksemplar::factory()->create(['buku_id' => $book->id, 'status_sirkulasi' => 'dipesan']);
        $loan = Peminjaman::factory()->create(['status' => Peminjaman::STATUS_READY_FOR_PICKUP]);
        $detail = DetailPeminjaman::factory()->create(['peminjaman_id' => $loan->id, 'buku_id' => $book->id, 'eksemplar_id' => null, 'requested_eksemplar_id' => $copy->id, 'status' => 'dipesan']);

        return [$loan, $detail, $copy];
    }

    public function test_handover_form_lists_own_reserved_copy_without_exposing_other_reservations(): void
    {
        [$loan, $detail, $copy] = $this->readyLoan();
        $other = Eksemplar::factory()->create(['buku_id' => $copy->buku_id, 'status_sirkulasi' => 'dipesan']);
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->actingAs($admin);
        $response = $this->get(route('permohonan.admin.handover.form', $loan->id));
        $response->assertOk()->assertSee($copy->nomor_barcode)->assertDontSee($other->nomor_barcode);
        $this->assertSame([$copy->id], $response->viewData('bukuOptions')[$detail->id]->pluck('id')->all());
    }

    public function test_handover_rejects_a_copy_from_another_book(): void
    {
        [$loan, $detail, $copy] = $this->readyLoan();
        $other = Eksemplar::factory()->create();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Eksemplar tidak sesuai dengan buku');
        app(PermohonanService::class)->handover($loan, User::factory()->create(), [['detail_id' => $detail->id, 'eksemplar_id' => $other->id]]);
    }

    public function test_handover_rejects_a_detail_from_another_transaction(): void
    {
        [$loan] = $this->readyLoan();
        [, $otherDetail, $otherCopy] = $this->readyLoan();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Detail buku tidak sesuai dengan transaksi penyerahan.');
        app(PermohonanService::class)->handover($loan, User::factory()->create(), [['detail_id' => $otherDetail->id, 'eksemplar_id' => $otherCopy->id]]);
    }

    public function test_handover_rejects_a_copy_reserved_for_someone_else(): void
    {
        [$loan, $detail, $copy] = $this->readyLoan();
        $other = Eksemplar::factory()->create(['buku_id' => $copy->buku_id, 'status_sirkulasi' => 'dipesan']);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Eksemplar telah dipesan untuk transaksi lain.');
        app(PermohonanService::class)->handover($loan, User::factory()->create(), [['detail_id' => $detail->id, 'eksemplar_id' => $other->id]]);
    }
}
