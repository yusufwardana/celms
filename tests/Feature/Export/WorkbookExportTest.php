<?php

namespace Tests\Feature\Export;

use App\Exports\AnggotaExport;
use App\Exports\BukuExport;
use App\Exports\DendaExport;
use App\Exports\GLSExport;
use App\Exports\InventarisExport;
use App\Exports\LaporanExport;
use App\Models\Buku;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class WorkbookExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_query_exports_write_their_headings(): void
    {
        foreach ([new AnggotaExport, new BukuExport, new DendaExport, new GLSExport(0), new InventarisExport] as $export) {
            $this->assertSame([$export->headings()], $this->rows($export));
        }
    }

    public function test_populated_book_export_serializes_mapped_rows(): void
    {
        $book = Buku::factory()->create(['judul' => 'Workbook regression', 'isbn' => '0012345678901']);
        $export = new BukuExport;
        $rows = $this->rows($export);

        $this->assertSame($export->headings(), $rows[0]);
        $this->assertEquals($export->map($book->fresh(['rakLokasi', 'eksemplar'])), $rows[1]);
        $this->assertSame('0012345678901', $rows[1][array_search('isbn', $export->headings(), true)]);
    }

    public function test_view_export_serializes_report_headers_and_data(): void
    {
        $book = Buku::factory()->create(['judul' => 'Report regression']);
        $book->loadCount('eksemplar');
        $rows = $this->rows(new LaporanExport('koleksi', collect([$book]), 'Laporan Koleksi', null, null));
        $cells = array_merge(...$rows);

        $this->assertContains('Judul Buku', $cells);
        $this->assertContains('Report regression', $cells);
    }

    public function test_empty_view_export_contains_empty_state(): void
    {
        $rows = $this->rows(new LaporanExport('koleksi', collect(), 'Laporan Koleksi', null, null));

        $this->assertContains('Tidak ada data pada periode dan filter ini.', array_merge(...$rows));
    }

    /** @return array<int, array<int, mixed>> */
    private function rows(Export $export): array
    {
        $path = tempnam(sys_get_temp_dir(), 'celms-export-');
        $workbook = null;
        try {
            file_put_contents($path, Excel::raw($export, ExcelFormat::XLSX));
            $workbook = IOFactory::load($path);

            return $workbook->getActiveSheet()->toArray(formatData: false);
        } finally {
            $workbook?->disconnectWorksheets();
            unlink($path);
        }
    }
}
