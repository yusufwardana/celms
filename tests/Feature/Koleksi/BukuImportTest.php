<?php

namespace Tests\Feature\Koleksi;

use App\Models\Buku;
use App\Models\Eksemplar;
use App\Models\Kategori;
use App\Models\RakLokasi;
use App\Models\User;
use App\Services\BukuImportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class BukuImportTest extends TestCase
{
    use DatabaseTransactions;

    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $marker = storage_path('framework/testing/buku-import-installed');
        File::ensureDirectoryExists(dirname($marker));
        file_put_contents($marker, 'test');
        $this->temporaryFiles[] = $marker;
        config(['installer.marker_path' => $marker]);
    }

    protected function tearDown(): void
    {
        File::delete($this->temporaryFiles);
        parent::tearDown();
    }

    private function operator(): User
    {
        $user = User::factory()->create();
        foreach (['koleksi.buku.view', 'koleksi.buku.create'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($user);

        return $user;
    }

    private function workbook(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'buku-');
        $this->temporaryFiles[] = $path;
        $workbook = new Spreadsheet;
        foreach ([BukuImportService::HEADERS, ...array_map(fn ($row) => array_map(fn ($header) => $row[$header] ?? '', BukuImportService::HEADERS), $rows)] as $rowIndex => $row) {
            foreach ($row as $column => $value) {
                $workbook->getActiveSheet()->setCellValueExplicit([$column + 1, $rowIndex + 1], (string) $value, DataType::TYPE_STRING);
            }
        }
        (new Xlsx($workbook))->save($path);
        $workbook->disconnectWorksheets();

        return new UploadedFile($path, 'buku.xlsx', null, UPLOAD_ERR_OK, true);
    }

    private function archive(string $name, string $contents): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'zip-');
        $this->temporaryFiles[] = $path;
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString($name, $contents);
        $zip->close();

        return new UploadedFile($path, 'assets.zip', 'application/zip', UPLOAD_ERR_OK, true);
    }

    public function test_preview_confirmation_and_replay_protection(): void
    {
        $this->operator();
        $response = $this->post(route('koleksi.buku.import.preview'), ['file' => $this->workbook([['judul' => '<script>Book</script>', 'isbn' => '001234', 'jumlah_eksemplar' => 2]])]);
        $response->assertOk()->assertSee('Konfirmasi Import')->assertDontSee('<script>Book</script>', false);
        $this->assertDatabaseMissing('buku', ['isbn' => '001234']);
        $token = $response->viewData('token');
        $this->post(route('koleksi.buku.import.confirm'), ['token' => $token])->assertOk()->assertSee('Import selesai.');
        $this->assertDatabaseHas('buku', ['isbn' => '001234']);
        $this->post(route('koleksi.buku.import.confirm'), ['token' => $token])->assertNotFound();
        $this->assertSame([], Storage::disk('local')->allFiles('buku-imports'));
    }

    public function test_confirmation_extends_and_restores_execution_time(): void
    {
        $this->assertConfirmationExecutionTime(false);
    }

    public function test_failed_confirmation_restores_execution_time(): void
    {
        $this->assertConfirmationExecutionTime(true);
    }

    private function assertConfirmationExecutionTime(bool $shouldFail): void
    {
        $this->operator();
        $response = $this->post(route('koleksi.buku.import.preview'), ['file' => $this->workbook([['judul' => 'Timeout test']])]);
        $token = $response->viewData('token');
        $originalLimit = (int) ini_get('max_execution_time');
        $executionLimitDuringImport = null;
        $service = $this->partialMock(BukuImportService::class);
        $service->shouldReceive('import')->once()->andReturnUsing(function () use ($shouldFail, &$executionLimitDuringImport): array {
            $executionLimitDuringImport = (int) ini_get('max_execution_time');
            if ($shouldFail) {
                throw new \RuntimeException('Simulated import failure');
            }

            return ['books' => 1, 'copies' => 0];
        });

        try {
            set_time_limit(30);
            $response = $this->post(route('koleksi.buku.import.confirm'), ['token' => $token]);
            $response->assertOk()->assertSee($shouldFail ? 'Import gagal.' : 'Import selesai.');
            $this->assertSame(600, $executionLimitDuringImport);
            $this->assertSame(30, (int) ini_get('max_execution_time'));
            $this->post(route('koleksi.buku.import.confirm'), ['token' => $token])->assertStatus($shouldFail ? 410 : 404);
        } finally {
            set_time_limit($originalLimit);
        }
    }

    public function test_template_and_import_form_are_accessible(): void
    {
        $this->operator();
        $this->get(route('koleksi.buku.import.create'))->assertOk()->assertSee('Unduh Template');
        $response = $this->get(route('koleksi.buku.import.template'));
        $response->assertOk()->assertDownload('template-import-buku.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'template-');
        $this->temporaryFiles[] = $path;
        file_put_contents($path, $response->streamedContent());
        $workbook = IOFactory::load($path);
        try {
            $sheet = $workbook->getActiveSheet();
            foreach (BukuImportService::HEADERS as $index => $header) {
                $this->assertSame($header, $sheet->getCell([$index + 1, 1])->getValue());
                foreach ([2, 1001] as $row) {
                    $this->assertSame('@', $sheet->getStyle([$index + 1, $row])->getNumberFormat()->getFormatCode());
                }
                $this->assertNotSame('@', $sheet->getStyle([$index + 1, 1002])->getNumberFormat()->getFormatCode());
            }
        } finally {
            $workbook->disconnectWorksheets();
        }
    }

    public function test_guest_and_unauthorized_user_cannot_import(): void
    {
        $this->get(route('koleksi.buku.import.create'))->assertRedirect('/login');
        $this->post(route('koleksi.buku.import.confirm'))->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->post(route('koleksi.buku.import.preview'))->assertForbidden();
    }

    public function test_other_operator_and_expired_preview_cannot_confirm(): void
    {
        $owner = $this->operator();
        $response = $this->post(route('koleksi.buku.import.preview'), ['file' => $this->workbook([['judul' => 'Private preview']])]);
        $token = $response->viewData('token');
        $this->operator();
        $this->post(route('koleksi.buku.import.confirm'), ['token' => $token])->assertNotFound();
        $this->actingAs($owner);
        $this->travel(31)->minutes();
        $this->post(route('koleksi.buku.import.confirm'), ['token' => $token])->assertSessionHasErrors('token');
        $this->travelBack();
        $this->assertDatabaseMissing('buku', ['judul' => 'Private preview']);
    }

    public function test_zip_traversal_wrong_type_and_oversized_entry_are_rejected(): void
    {
        $this->operator();
        foreach ([['../escape.pdf', '%PDF-1.4'], ['cover.png', 'not an image'], ['large.pdf', str_repeat('x', 15 * 1024 * 1024 + 1)]] as [$name, $content]) {
            $this->post(route('koleksi.buku.import.preview'), ['file' => $this->workbook([['judul' => 'Unsafe']]), 'archive' => $this->archive($name, $content)])->assertSessionHasErrors('archive');
            $this->assertSame([], Storage::disk('local')->allFiles('buku-imports'));
        }
    }

    public function test_zip_cover_is_imported_to_public_storage(): void
    {
        $this->operator();
        $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aP1sAAAAASUVORK5CYII=');
        $response = $this->post(route('koleksi.buku.import.preview'), ['file' => $this->workbook([['judul' => 'With cover', 'cover_image' => 'covers/book.png']]), 'archive' => $this->archive('covers/book.png', $image)]);
        $response->assertOk()->assertSee('Konfirmasi Import');
        $this->post(route('koleksi.buku.import.confirm'), ['token' => $response->viewData('token')])->assertOk();
        Storage::disk('public')->assertExists(Buku::where('judul', 'With cover')->firstOrFail()->cover_image);
    }

    public function test_database_failure_rolls_back_titles_and_removes_copied_files(): void
    {
        $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aP1sAAAAASUVORK5CYII=');
        Storage::disk('local')->put('test-cover.png', $image);
        $dispatcher = Buku::getEventDispatcher();
        Buku::setEventDispatcher(clone $dispatcher);
        Buku::creating(function (Buku $buku): void {
            if ($buku->judul === 'Fail second') {
                throw new \RuntimeException('Simulated failure');
            }
        });
        try {
            app(BukuImportService::class)->import([
                ['judul' => 'Rollback first', 'cover_image' => 'cover.png', 'jumlah_eksemplar' => 1],
                ['judul' => 'Fail second'],
            ], ['cover.png' => 'test-cover.png']);
            $this->fail('Import should fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated failure', $exception->getMessage());
        } finally {
            Buku::setEventDispatcher($dispatcher);
        }
        $this->assertDatabaseMissing('buku', ['judul' => 'Rollback first']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_digital_pdf_and_physical_copies_can_coexist(): void
    {
        Storage::disk('local')->put('book.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
        $service = app(BukuImportService::class);
        $assets = ['book.pdf' => 'book.pdf'];
        $invalid = $service->validateRows([['judul' => 'Invalid PDF mode', 'file_digital' => 'book.pdf']], $assets);
        $this->assertStringContainsString('is_digital=1', implode(' ', $invalid['errors']));
        $result = $service->import([['judul' => 'Digital with stock', 'file_digital' => 'book.pdf', 'is_digital' => 1, 'jumlah_eksemplar' => 1]], $assets);
        $this->assertSame(['books' => 1, 'copies' => 1, 'updated' => 0, 'skipped' => 0], $result);
        $buku = Buku::where('judul', 'Digital with stock')->firstOrFail();
        $this->assertTrue($buku->is_digital);
        Storage::disk('public')->assertExists($buku->file_digital);
    }

    public function test_invalid_preview_cannot_be_confirmed_by_crafting_request(): void
    {
        $this->operator();
        $response = $this->post(route('koleksi.buku.import.preview'), ['file' => $this->workbook([['judul' => 'Bad masters', 'kode_rak' => 'UNKNOWN']])]);
        $response->assertOk()->assertDontSee('Konfirmasi Import');
        $this->post(route('koleksi.buku.import.confirm'), ['token' => $response->viewData('token')])->assertOk()->assertSee('kode_rak')->assertDontSee('Konfirmasi Import');
        $this->assertDatabaseMissing('buku', ['judul' => 'Bad masters']);
    }

    public function test_existing_soft_deleted_isbn_and_barcode_are_rejected(): void
    {
        $buku = Buku::create(['judul' => 'Deleted', 'isbn' => 'DELETED-ISBN', 'pengarang' => '-', 'penerbit' => '-', 'tahun_terbit' => 2026, 'bahasa' => 'Indonesia']);
        $copy = $buku->eksemplar()->create(['nomor_barcode' => 'DELETED-COPY', 'tanggal_pengadaan' => '2026-01-01', 'asal_pengadaan' => 'Test', 'kondisi' => 'baik', 'status_sirkulasi' => 'tersedia']);
        $copy->delete();
        $buku->delete();
        $preview = app(BukuImportService::class)->validateRows([['judul' => 'Duplicate', 'isbn' => 'DELETED-ISBN', 'jumlah_eksemplar' => 1, 'barcode_eksemplar' => 'DELETED-COPY']]);
        $this->assertCount(2, $preview['errors']);
    }

    public function test_consumed_preview_cannot_be_replayed_even_if_cleanup_did_not_run(): void
    {
        $this->operator();
        $response = $this->post(route('koleksi.buku.import.preview'), ['file' => $this->workbook([['judul' => 'Consumed']])]);
        $token = $response->viewData('token');
        $path = 'buku-imports/'.$token.'/preview.json';
        $metadata = json_decode(Storage::disk('local')->get($path), true);
        $metadata['consumed'] = true;
        Storage::disk('local')->put($path, json_encode($metadata));
        $this->post(route('koleksi.buku.import.confirm'), ['token' => $token])->assertStatus(410);
        $this->assertDatabaseMissing('buku', ['judul' => 'Consumed']);
    }

    public function test_csv_legacy_headers_and_missing_title_header(): void
    {
        $this->operator();
        $file = UploadedFile::fake()->createWithContent('legacy.csv', "judul,pengarang,penerbit,isbn,tahun_terbit,bahasa,deskripsi\nLegacy,Author,Publisher,00042,2025,Indonesia,Test\n");
        $response = $this->post(route('koleksi.buku.import.preview'), ['file' => $file]);
        $response->assertOk()->assertSee('Konfirmasi Import');
        $this->assertSame('00042', $response->viewData('preview')['rows'][0]['isbn']);
        $invalid = UploadedFile::fake()->createWithContent('invalid.csv', "wrong,header\nx,y\n");
        $this->post(route('koleksi.buku.import.preview'), ['file' => $invalid])->assertSessionHasErrors('file');
    }

    public function test_import_creates_title_categories_shelf_and_manual_copies(): void
    {
        $kategori = Kategori::create(['kode_ddc' => '999.123', 'nama_kategori' => 'Import test']);
        $rak = RakLokasi::create(['kode_rak' => 'IMPORT-TEST', 'nama_lokasi' => 'Import test']);
        $service = app(BukuImportService::class);
        $preview = $service->validateRows([[
            'judul' => 'Import lengkap', 'kode_ddc' => '999.123', 'kode_rak' => 'IMPORT-TEST',
            'isbn' => 'IMPORT-ISBN', 'edisi' => 'Kedua', 'halaman' => '120',
            'jumlah_eksemplar' => '2', 'barcode_eksemplar' => 'IMPORT-A;IMPORT-B',
        ]]);
        $this->assertSame([], $preview['errors']);
        $this->assertDatabaseMissing('buku', ['isbn' => 'IMPORT-ISBN']);
        $result = $service->import($preview['rows']);
        $this->assertSame(['books' => 1, 'copies' => 2, 'updated' => 0, 'skipped' => 0], $result);
        $buku = Buku::where('isbn', 'IMPORT-ISBN')->firstOrFail();
        $this->assertSame($rak->id, $buku->rak_lokasi_id);
        $this->assertSame(120, $buku->halaman);
        $this->assertTrue($buku->kategori->contains($kategori));
        $this->assertDatabaseHas('eksemplar', ['buku_id' => $buku->id, 'nomor_barcode' => 'IMPORT-A', 'status_sirkulasi' => 'tersedia']);
    }

    public function test_invalid_masters_duplicates_and_copy_count_are_reported(): void
    {
        $preview = app(BukuImportService::class)->validateRows([
            ['judul' => 'A', 'isbn' => 'DUP', 'kode_ddc' => 'UNKNOWN', 'kode_rak' => 'UNKNOWN', 'jumlah_eksemplar' => 2, 'barcode_eksemplar' => 'DUPLICATE'],
            ['judul' => 'B', 'isbn' => 'DUP', 'jumlah_eksemplar' => 1, 'barcode_eksemplar' => 'DUPLICATE'],
        ]);
        $errors = implode(' ', $preview['errors']);
        $this->assertStringContainsString('kode_ddc', $errors);
        $this->assertStringContainsString('kode_rak', $errors);
        $this->assertStringContainsString('barcode', $errors);
        $this->assertStringContainsString('isbn', $errors);
    }

    public function test_legacy_columns_generate_copies_only_when_requested(): void
    {
        $service = app(BukuImportService::class);
        $rows = $service->validateRows([['judul' => 'Tanpa stok'], ['judul' => 'Dengan stok', 'jumlah_eksemplar' => 2]])['rows'];
        $result = $service->import($rows);
        $this->assertSame(['books' => 2, 'copies' => 2, 'updated' => 0, 'skipped' => 0], $result);
        $buku = Buku::where('judul', 'Dengan stok')->firstOrFail();
        $this->assertCount(2, $buku->eksemplar);
        $this->assertNotSame($buku->eksemplar[0]->nomor_barcode, $buku->eksemplar[1]->nomor_barcode);
    }

    public function test_preview_accepts_twenty_thousand_copies(): void
    {
        $this->operator();
        $rows = array_map(fn (int $index) => ['judul' => 'Capacity test '.$index, 'jumlah_eksemplar' => 1000], range(1, 20));
        $response = $this->post(route('koleksi.buku.import.preview'), ['file' => $this->workbook($rows)]);

        $response->assertOk()->assertSee('Konfirmasi Import');
        $this->assertSame([], $response->viewData('preview')['errors']);
        $this->assertDatabaseMissing('buku', ['judul' => 'Capacity test']);
    }

    public function test_import_rejects_twenty_thousand_and_one_copies_without_writing(): void
    {
        $rows = array_map(fn (int $index) => ['judul' => 'Over capacity test '.$index, 'jumlah_eksemplar' => 1000], range(1, 20));
        $rows[] = ['judul' => 'Over capacity test extra', 'jumlah_eksemplar' => 1];
        $service = app(BukuImportService::class);
        $preview = $service->validateRows($rows);
        $this->assertSame(['Import harus berisi 1–1000 judul dan maksimal 20000 eksemplar.'], $preview['errors']);

        try {
            $service->import($rows);
            $this->fail('Import exceeding the copy limit must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame($preview['errors'], $exception->errors()['file']);
        }

        $this->assertDatabaseMissing('buku', ['judul' => 'Over capacity test']);
    }

    public function test_import_creates_twenty_thousand_unique_copies(): void
    {
        $this->operator();
        $rows = array_map(fn (int $index) => ['judul' => 'Large import test '.$index, 'jumlah_eksemplar' => 1000], range(1, 20));
        $preview = $this->post(route('koleksi.buku.import.preview'), ['file' => $this->workbook($rows)]);
        $preview->assertOk();
        $response = $this->post(route('koleksi.buku.import.confirm'), ['token' => $preview->viewData('token')]);
        $response->assertOk()->assertSee('Import selesai.');
        $this->assertSame(['books' => 20, 'copies' => 20000, 'updated' => 0, 'skipped' => 0], $response->viewData('result'));
        $bookIds = Buku::where('judul', 'like', 'Large import test %')->pluck('id');
        $copies = Eksemplar::whereIn('buku_id', $bookIds);
        $this->assertSame(20000, $copies->count());
        $this->assertSame(20000, (clone $copies)->distinct()->count('nomor_barcode'));
        $this->assertSame(0, (clone $copies)->whereNull('created_at')->count());
    }

    public function test_import_revalidates_before_writing(): void
    {
        Storage::fake('public');
        $service = app(BukuImportService::class);
        $rows = $service->validateRows([['judul' => 'A', 'isbn' => 'RACE-ISBN']])['rows'];
        Buku::create(['judul' => 'Existing', 'isbn' => 'RACE-ISBN', 'pengarang' => '-', 'penerbit' => '-', 'tahun_terbit' => 2026, 'bahasa' => 'Indonesia']);
        $this->expectException(ValidationException::class);
        $service->import($rows);
    }
}
