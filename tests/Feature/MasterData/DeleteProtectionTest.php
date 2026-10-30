<?php

namespace Tests\Feature\MasterData;

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\Eksemplar;
use App\Models\Kategori;
use App\Models\RakLokasi;
use App\Services\BukuService;
use App\Services\KategoriService;
use App\Services\PermohonanService;
use App\Services\RakLokasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use RuntimeException;

/**
 * Batch 15 regression: locks proven master-data delete-protection and the
 * Anggota-status circulation contract so future changes cannot silently break them.
 */
class DeleteProtectionTest extends TestCase
{
    use RefreshDatabase;

    // ================================================================
    // KATEGORI (pivot buku_kategori)
    // ================================================================

    public function test_unused_kategori_can_be_deleted(): void
    {
        $kategori = Kategori::factory()->create();

        app(KategoriService::class)->delete($kategori);

        $this->assertSoftDeleted($kategori);
    }

    public function test_in_use_kategori_cannot_be_deleted_and_book_stays_intact(): void
    {
        $kategori = Kategori::factory()->create();
        $buku = Buku::factory()->create();
        $buku->kategori()->attach($kategori->id);

        try {
            app(KategoriService::class)->delete($kategori);
            $this->fail('Expected RuntimeException for in-use kategori.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak dapat dihapus', $e->getMessage());
        }

        $this->assertDatabaseHas('kategori', ['id' => $kategori->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('buku', ['id' => $buku->id]);
    }

    // ================================================================
    // BUKU (FK eksemplar.buku_id restrictOnDelete)
    // ================================================================

    public function test_unused_buku_can_be_deleted(): void
    {
        $buku = Buku::factory()->create();

        app(BukuService::class)->delete($buku);

        $this->assertSoftDeleted($buku);
    }

    public function test_in_use_buku_cannot_be_deleted_and_eksemplar_stays_intact(): void
    {
        $buku = Buku::factory()->create();
        $eksemplar = Eksemplar::factory()->create(['buku_id' => $buku->id]);

        try {
            app(BukuService::class)->delete($buku);
            $this->fail('Expected RuntimeException for in-use buku.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak dapat dihapus', $e->getMessage());
        }

        $this->assertDatabaseHas('buku', ['id' => $buku->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('eksemplar', ['id' => $eksemplar->id, 'buku_id' => $buku->id]);
    }

    // ================================================================
    // RAK LOKASI (FK buku.rak_lokasi_id)
    // ================================================================

    private function makeRak(): RakLokasi
    {
        return RakLokasi::create([
            'kode_rak' => 'R'.fake()->unique()->numberBetween(1, 99999),
            'nama_lokasi' => fake()->words(2, true),
            'deskripsi' => null,
        ]);
    }

    public function test_unused_rak_lokasi_can_be_deleted(): void
    {
        $rak = $this->makeRak();

        app(RakLokasiService::class)->delete($rak);

        $this->assertSoftDeleted($rak);
    }

    public function test_in_use_rak_lokasi_cannot_be_deleted_and_book_stays_intact(): void
    {
        $rak = $this->makeRak();
        $buku = Buku::factory()->create(['rak_lokasi_id' => $rak->id]);

        try {
            app(RakLokasiService::class)->delete($rak);
            $this->fail('Expected RuntimeException for in-use rak lokasi.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak dapat dihapus', $e->getMessage());
        }

        $this->assertDatabaseHas('rak_lokasi', ['id' => $rak->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('buku', ['id' => $buku->id, 'rak_lokasi_id' => $rak->id]);
    }

    // ================================================================
    // ANGGOTA STATUS -> CIRCULATION (validateAnggota contract)
    // ================================================================

    public function test_aktif_member_passes_validation(): void
    {
        $anggota = Anggota::factory()->create(['status' => 'aktif']);

        $errors = app(PermohonanService::class)->validateAnggota($anggota);

        $this->assertNotContains('Status anggota tidak aktif.', $errors);
    }

    public function test_non_aktif_member_is_rejected(): void
    {
        $anggota = Anggota::factory()->create(['status' => 'non-aktif']);

        $errors = app(PermohonanService::class)->validateAnggota($anggota);

        $this->assertContains('Status anggota tidak aktif.', $errors);
    }

    public function test_blacklist_member_is_rejected(): void
    {
        $anggota = Anggota::factory()->create(['status' => 'blacklist']);

        $errors = app(PermohonanService::class)->validateAnggota($anggota);

        $this->assertContains('Status anggota tidak aktif.', $errors);
    }
}
