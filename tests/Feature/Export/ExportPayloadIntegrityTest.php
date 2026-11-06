<?php

namespace Tests\Feature\Export;

use App\Exports\AnggotaExport;
use App\Exports\BukuExport;
use App\Exports\DendaExport;
use App\Models\Anggota;
use App\Models\Buku;
use App\Models\Denda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;

/**
 * Batch 20 regression: locks export payload integrity — heading/column parity,
 * no sensitive PII columns, and empty-dataset safety. Verifies the mapping
 * contract deterministically without depending on file byte content.
 */
class ExportPayloadIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_buku_export_heading_matches_row_columns(): void
    {
        $buku = Buku::factory()->create();

        $export = new BukuExport;
        $row = $export->map($buku->fresh(['rakLokasi', 'eksemplar']));

        $this->assertCount(count($export->headings()), $row);
        $this->assertContains('isbn', $export->headings());
        $this->assertContains('kode_koleksi', $export->headings());
    }

    public function test_buku_export_query_returns_builder_and_empty_is_safe(): void
    {
        $export = new BukuExport;

        // Empty dataset: query still resolves, headings still present.
        $this->assertSame(0, $export->query()->count());
        $this->assertNotEmpty($export->headings());
    }

    public function test_anggota_export_heading_matches_row_columns(): void
    {
        $anggota = Anggota::factory()->create();

        $export = new AnggotaExport;
        $row = $export->map($anggota->fresh('user'));

        $this->assertCount(count($export->headings()), $row);
    }

    public function test_anggota_export_exposes_no_sensitive_columns(): void
    {
        $anggota = Anggota::factory()->create();

        $export = new AnggotaExport;
        $row = $export->map($anggota->fresh('user'));

        $joined = strtolower(implode('|', array_map(fn ($v) => (string) $v, $row)));
        $headings = strtolower(implode('|', $export->headings()));

        foreach (['password', 'remember_token', 'email'] as $secret) {
            $this->assertStringNotContainsString($secret, $headings);
        }
        // The hashed password must never leak into a data cell.
        $this->assertStringNotContainsString($anggota->user->password, $joined);
    }

    public function test_denda_export_heading_matches_row_columns(): void
    {
        $denda = Denda::factory()->create();

        $export = new DendaExport;
        $row = $export->map(
            $denda->fresh([
                'anggota.user',
                'detailPeminjaman.eksemplar.buku',
                'detailPeminjaman.peminjaman',
                'pustakawan',
            ])
        );

        $this->assertCount(count($export->headings()), $row);
    }
}
