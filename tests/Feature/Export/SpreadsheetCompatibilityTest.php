<?php

namespace Tests\Feature\Export;

use App\Exports\AnggotaExport;
use App\Exports\BukuExport;
use App\Exports\DendaExport;
use App\Exports\GLSExport;
use App\Exports\InventarisExport;
use App\Exports\LaporanExport;
use App\Imports\BukuImport;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\Import;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

class SpreadsheetCompatibilityTest extends TestCase
{
    public function test_all_exports_implement_the_current_export_contract(): void
    {
        foreach ([AnggotaExport::class, BukuExport::class, DendaExport::class, GLSExport::class, InventarisExport::class, LaporanExport::class] as $export) {
            $this->assertTrue(is_subclass_of($export, Export::class), $export);
        }
    }

    public function test_book_import_handles_empty_and_populated_rows(): void
    {
        $import = new BukuImport;

        $this->assertInstanceOf(Import::class, $import);
        $this->assertNull($import->model([]));
        $this->assertSame('Buku Uji', $import->model(['judul' => 'Buku Uji'])->judul);
    }

    public function test_xlsx_round_trip_preserves_text_and_numbers(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'celms-xlsx-');
        $spreadsheet = new Spreadsheet;
        $spreadsheet->setValueBinder(new DefaultValueBinder);
        $loaded = null;

        try {
            $spreadsheet->getActiveSheet()->fromArray([['Judul', 'Jumlah'], ['Buku Uji', 2]]);
            (new Xlsx($spreadsheet))->save($path);
            $loaded = IOFactory::load($path);

            $this->assertSame([['Judul', 'Jumlah'], ['Buku Uji', 2]], $loaded->getActiveSheet()->toArray(formatData: false));
        } finally {
            $spreadsheet->disconnectWorksheets();
            $loaded?->disconnectWorksheets();
            unlink($path);
        }
    }
}
