<?php

namespace Tests\Feature\Koleksi;

use App\Models\Buku;
use App\Models\DetailPeminjaman;
use App\Models\Peminjaman;
use App\Models\User;
use App\Services\SpreadsheetCatalogRebuilder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SpreadsheetCatalogRebuildTest extends TestCase
{
    use DatabaseTransactions;

    private function sourceCsv(array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, ['No', 'Judul Buku', 'Pengarang', 'Penerbit', 'Tahun', 'Total Eksemplar']);
        foreach ($rows as $row) {
            fputcsv($stream, $row);
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        return $contents;
    }

    private function authenticateOperator(): void
    {
        $user = User::factory()->create();
        foreach (['koleksi.buku.view', 'koleksi.buku.create'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($user);
    }

    public function test_preview_normalizes_titles_and_merges_duplicate_stock_without_isbn(): void
    {
        $preview = app(SpreadsheetCatalogRebuilder::class)->previewFromCsv($this->sourceCsv([
            ['1', 'BUKU   CONTOH', '', '', '', '2'],
            ['2', 'Buku Contoh', '', '', '', '3'],
            ['3', 'Laskar Pelangi', 'Andrea Hirata', 'Bentang', '2005', '1'],
            ['4', 'lagu untuk layang-layang lingkaran', 'Tim Penulis', 'Pustaka', '2012', '1'],
        ]));

        $this->assertSame(4, $preview['source_rows']);
        $this->assertSame(3, $preview['books']);
        $this->assertSame(7, $preview['copies']);
        $this->assertSame(1, $preview['duplicate_rows_merged']);
        $this->assertSame('Buku Contoh', $preview['rows'][0]['judul']);
        $this->assertSame(5, $preview['rows'][0]['jumlah_eksemplar']);
        $this->assertNull($preview['rows'][0]['pengarang']);
        $this->assertSame('Lagu untuk Layang-Layang Lingkaran', $preview['rows'][2]['judul']);
        $this->assertSame([], $preview['errors']);
    }

    public function test_rebuild_replaces_demo_catalog_and_keeps_historical_loan_references(): void
    {
        $oldBook = Buku::factory()->create(['judul' => 'Demo Lama']);
        $oldCopy = $oldBook->eksemplar()->create([
            'nomor_barcode' => 'HISTORY-REBUILD-1',
            'tanggal_pengadaan' => now()->toDateString(),
            'asal_pengadaan' => 'Test',
            'kondisi' => 'baik',
            'status_sirkulasi' => 'tersedia',
        ]);
        $loan = Peminjaman::factory()->returned()->create();
        $detail = DetailPeminjaman::factory()->create(['peminjaman_id' => $loan->id, 'eksemplar_id' => $oldCopy->id, 'buku_id' => $oldBook->id, 'status' => 'dikembalikan']);
        $service = $this->partialMock(SpreadsheetCatalogRebuilder::class);
        $service->shouldReceive('preview')->once()->andReturn([
            'rows' => [[
                'judul' => 'Buku Baru', 'pengarang' => null, 'penerbit' => null, 'tahun_terbit' => null,
                'jumlah_eksemplar' => 2, 'baris_sumber' => [2], 'metadata_kosong' => ['pengarang', 'penerbit', 'tahun terbit'], 'format_diperbaiki' => true,
            ]],
            'source_rows' => 1, 'books' => 1, 'copies' => 2, 'duplicate_rows_merged' => 0,
            'formatted_titles' => 1, 'missing_metadata' => 1, 'active_loans' => 0, 'errors' => [],
        ]);

        $result = $service->rebuild();

        $this->assertSame(['books' => 1, 'copies' => 2], $result);
        $this->assertDatabaseMissing('buku', ['id' => $oldBook->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('eksemplar', ['id' => $oldCopy->id, 'status_sirkulasi' => 'weeding', 'deleted_at' => null]);
        $this->assertDatabaseHas('detail_peminjaman', ['id' => $detail->id, 'eksemplar_id' => $oldCopy->id]);
        $newBook = Buku::where('judul', 'Buku Baru')->firstOrFail();
        $this->assertNull($newBook->isbn);
        $this->assertCount(2, $newBook->eksemplar);
    }

    public function test_rebuild_is_available_to_book_catalog_operator(): void
    {
        $this->authenticateOperator();
        $service = $this->partialMock(SpreadsheetCatalogRebuilder::class);
        $service->shouldReceive('preview')->once()->andReturn([
            'rows' => [['judul' => 'Contoh', 'pengarang' => null, 'penerbit' => null, 'tahun_terbit' => null, 'jumlah_eksemplar' => 1, 'baris_sumber' => [2]]], 'source_rows' => 1, 'books' => 1, 'copies' => 1,
            'duplicate_rows_merged' => 0, 'formatted_titles' => 1, 'missing_metadata' => 1, 'active_loans' => 0, 'errors' => [],
        ]);

        $this->get(route('koleksi.buku.import.rebuild.preview'))
            ->assertOk()
            ->assertSee('Pratinjau Katalog Spreadsheet')
            ->assertSee('Ganti Katalog dengan Data Spreadsheet');
    }
}
