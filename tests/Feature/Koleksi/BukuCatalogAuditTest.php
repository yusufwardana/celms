<?php

namespace Tests\Feature\Koleksi;

use App\Exports\BukuWorkbookExport;
use App\Models\Buku;
use App\Models\Kategori;
use App\Models\RakLokasi;
use App\Models\User;
use App\Services\BukuExportAssets;
use App\Services\BukuImportAssets;
use App\Services\BukuImportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Excel;
use Maatwebsite\Excel\Facades\Excel as ExcelFacade;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BukuCatalogAuditTest extends TestCase
{
    use DatabaseTransactions;

    private ?string $fixtureMarker = null;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->fixtureMarker = storage_path('framework/testing/catalog-audit-installed');
        config(['installer.marker_path' => $this->fixtureMarker]);
        if (! is_dir(dirname(config('installer.marker_path')))) {
            mkdir(dirname(config('installer.marker_path')), 0755, true);
        }
        file_put_contents(config('installer.marker_path'), 'test');
    }

    protected function tearDown(): void
    {
        if ($this->fixtureMarker !== null) {
            @unlink($this->fixtureMarker);
        }
        parent::tearDown();
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->actingAs($user);

        return $user;
    }

    public function test_admin_search_finds_author_and_category_and_keeps_unfiltered_total(): void
    {
        $this->admin();
        $book = Buku::factory()->create(['judul' => 'Kajian Istilah', 'pengarang' => 'Tri Wahyuni', 'penerbit' => 'Balai']);
        $category = Kategori::create(['kode_ddc' => '400', 'nama_kategori' => 'Bahasa']);
        $book->kategori()->attach($category);
        Buku::factory()->create(['judul' => 'Lain', 'pengarang' => 'Lain', 'penerbit' => 'Lain']);
        foreach (['Tri Wahyuni', 'Bahasa'] as $term) {
            $this->getJson(route('koleksi.buku.index', [
                'draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => $term],
                'columns' => [
                    ['data' => 'judul_buku', 'name' => 'judul', 'searchable' => 'true'],
                    ['data' => 'penerbit', 'name' => 'penerbit', 'searchable' => 'true'],
                    ['data' => 'isbn', 'name' => 'isbn', 'searchable' => 'true'],
                ],
            ]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
                ->assertJsonPath('recordsTotal', 2)->assertJsonPath('recordsFiltered', 1)
                ->assertJsonPath('data.0.id', $book->id);
        }
    }

    public function test_import_preserves_unknown_metadata_and_warns_in_preview(): void
    {
        $service = app(BukuImportService::class);
        $preview = $service->validateRows([['judul' => 'Metadata belum dicatat']]);
        $this->assertSame([], $preview['errors']);
        $this->assertNotEmpty($preview['warnings']);
        $service->import($preview['rows']);
        $book = Buku::where('judul', 'Metadata belum dicatat')->firstOrFail();
        $this->assertNull($book->pengarang);
        $this->assertNull($book->penerbit);
        $this->assertNull($book->tahun_terbit);
        $this->assertNotEmpty($book->kode_koleksi);
    }

    public function test_duplicate_titles_without_isbn_are_rejected_in_file_and_database(): void
    {
        $service = app(BukuImportService::class);
        $preview = $service->validateRows([['judul' => ' Judul Sama '], ['judul' => 'judul  sama']]);
        $this->assertNotEmpty($preview['errors']);
        $this->assertNotEmpty($service->validateRows([['judul' => 'Buku lain'], ['judul' => 'Buku lain', 'pengarang' => 'Baru diketahui']])['errors']);
        $service->import([['judul' => 'Judul Sama']]);
        $this->assertNotEmpty($service->validateRows([['judul' => 'judul sama']])['errors']);
        $this->assertNotEmpty($service->validateRows([['judul' => 'Judul Sama', 'pengarang' => 'Baru diketahui']])['errors']);
        $this->assertSame(1, Buku::count());
        $this->assertSame([], $service->validateRows([['judul' => 'Judul Sama', 'edisi' => 'Kedua']])['errors']);
    }

    public function test_stable_code_updates_and_repeated_import_skips_without_adding_copies(): void
    {
        $service = app(BukuImportService::class);
        $service->import([['judul' => 'Awal', 'jumlah_eksemplar' => 1, 'barcode_eksemplar' => '000001']]);
        $book = Buku::firstOrFail();
        $row = ['kode_koleksi' => $book->kode_koleksi, 'judul' => 'Judul Diperbarui', 'jumlah_eksemplar' => 1, 'barcode_eksemplar' => '000001'];
        $preview = $service->validateRows([$row]);
        $this->assertSame([], $preview['errors']);
        $this->assertSame('update', $preview['rows'][0]['action']);
        $result = $service->import($preview['rows']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame('Judul Diperbarui', $book->fresh()->judul);
        $this->assertSame('skip', $service->validateRows([$row])['rows'][0]['action']);
        $result = $service->import([$row]);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(1, Buku::count());
        $this->assertSame(1, $book->eksemplar()->count());
    }

    public function test_foreign_barcode_and_soft_deleted_codes_are_conflicts(): void
    {
        $service = app(BukuImportService::class);
        $service->import([['judul' => 'Pemilik', 'jumlah_eksemplar' => 1, 'barcode_eksemplar' => 'OWNED']]);
        $owner = Buku::firstOrFail();
        $other = Buku::factory()->create();
        $this->assertNotEmpty($service->validateRows([['kode_koleksi' => $other->kode_koleksi, 'judul' => 'Lain', 'jumlah_eksemplar' => 1, 'barcode_eksemplar' => 'OWNED']])['errors']);
        $owner->delete();
        $this->assertNotEmpty($service->validateRows([['kode_koleksi' => $owner->kode_koleksi, 'judul' => 'Pemilik']])['errors']);
    }

    public function test_workbook_and_asset_zip_round_trip_preserve_metadata_and_each_copy(): void
    {
        $this->admin();
        $category = Kategori::create(['kode_ddc' => '400', 'nama_kategori' => 'Bahasa']);
        $shelf = RakLokasi::create(['kode_rak' => 'R-01', 'nama_lokasi' => 'Rak Bahasa']);
        $image = UploadedFile::fake()->image('cover.png');
        Storage::disk('public')->put('covers/source.png', $image->getContent());
        $source = Buku::factory()->create(['judul' => '=Judul Literal', 'isbn' => '000123', 'pengarang' => null, 'penerbit' => null, 'tahun_terbit' => null, 'rak_lokasi_id' => $shelf->id, 'cover_image' => 'covers/source.png']);
        $source->kategori()->attach($category);
        foreach (['000001' => 'baik', '000002' => 'rusak_ringan'] as $barcode => $condition) {
            $source->eksemplar()->create(['nomor_barcode' => $barcode, 'tanggal_pengadaan' => '2020-01-02', 'asal_pengadaan' => 'Hibah', 'harga' => '15000.50', 'kondisi' => $condition, 'status_sirkulasi' => 'tersedia']);
        }
        $code = $source->kode_koleksi;
        $path = tempnam(sys_get_temp_dir(), 'catalog-');
        $archive = app(BukuExportAssets::class)->create();
        try {
            file_put_contents($path, ExcelFacade::raw(new BukuWorkbookExport, Excel::XLSX));
            $source->eksemplar()->forceDelete();
            $source->kategori()->detach();
            $source->forceDelete();
            $assets = app(BukuImportAssets::class)->unpack($archive, 'roundtrip');
            $preview = app(BukuImportService::class)->preview($path, $assets);
            $this->assertSame([], $preview['errors']);
            app(BukuImportService::class)->import($preview['rows'], $assets);
            $restored = Buku::where('kode_koleksi', $code)->firstOrFail();
            $this->assertSame('=Judul Literal', $restored->judul);
            $this->assertSame('000123', $restored->isbn);
            $this->assertNull($restored->tahun_terbit);
            $this->assertSame($shelf->id, $restored->rak_lokasi_id);
            $this->assertTrue($restored->kategori->contains($category));
            $this->assertSame('Hibah', $restored->eksemplar()->where('nomor_barcode', '000001')->firstOrFail()->asal_pengadaan);
            $this->assertSame('15000.50', $restored->eksemplar()->where('nomor_barcode', '000002')->firstOrFail()->harga);
            $this->assertSame('rusak_ringan', $restored->eksemplar()->where('nomor_barcode', '000002')->firstOrFail()->kondisi);
            Storage::disk('public')->assertExists($restored->cover_image);
            $preview = app(BukuImportService::class)->preview($path, $assets);
            $this->assertSame([], $preview['errors']);
            $this->assertSame('skip', $preview['rows'][0]['action']);
            $this->assertSame(1, app(BukuImportService::class)->import($preview['rows'], $assets)['skipped']);
            $this->assertSame(2, $restored->eksemplar()->count());
        } finally {
            @unlink($path);
            @unlink($archive);
        }
    }

    public function test_missing_asset_aborts_export_instead_of_silently_losing_cover(): void
    {
        Buku::factory()->create(['cover_image' => 'covers/missing.png']);
        $this->expectException(ValidationException::class);
        app(BukuExportAssets::class)->create();
    }

    public function test_reimport_preserves_borrowing_status_at_destination(): void
    {
        $service = app(BukuImportService::class);
        $service->import([['judul' => 'Buku dipinjam', 'jumlah_eksemplar' => 1, 'barcode_eksemplar' => 'LOAN-COPY']]);
        $book = Buku::firstOrFail();
        $book->eksemplar()->firstOrFail()->update(['status_sirkulasi' => 'dipinjam']);
        $row = ['kode_koleksi' => $book->kode_koleksi, 'judul' => 'Buku dipinjam', 'deskripsi' => 'Deskripsi diperbaiki', 'jumlah_eksemplar' => 1, 'barcode_eksemplar' => 'LOAN-COPY'];
        $this->assertSame([], $service->validateRows([$row])['errors']);
        $service->import([$row]);
        $this->assertSame('dipinjam', $book->eksemplar()->firstOrFail()->status_sirkulasi);
        $this->assertSame(1, $book->eksemplar()->count());
    }

    public function test_copy_metadata_can_be_updated_but_borrowed_copy_changes_are_blocked(): void
    {
        $service = app(BukuImportService::class);
        $service->import([['judul' => 'Kondisi diperiksa', 'jumlah_eksemplar' => 1, 'barcode_eksemplar' => 'COPY-CHECK']]);
        $book = Buku::firstOrFail();
        $copy = $book->eksemplar()->firstOrFail();
        $row = ['kode_koleksi' => $book->kode_koleksi, 'judul' => $book->judul, 'jumlah_eksemplar' => 1, 'copies' => [[
            'nomor_barcode' => 'COPY-CHECK', 'tanggal_pengadaan' => '2020-01-02', 'asal_pengadaan' => 'Hibah',
            'harga' => '1000.50', 'kondisi' => 'rusak_ringan', 'status_sirkulasi' => 'tersedia',
        ]]];
        $this->assertSame('update', $service->validateRows([$row])['rows'][0]['action']);
        $service->import([$row]);
        $this->assertSame('rusak_ringan', $copy->fresh()->kondisi);
        $this->assertSame('1000.50', $copy->fresh()->harga);
        $this->assertSame('skip', $service->validateRows([$row])['rows'][0]['action']);
        $copy->update(['status_sirkulasi' => 'dipinjam']);
        $row['copies'][0]['kondisi'] = 'baik';
        $this->assertNotEmpty($service->validateRows([$row])['errors']);
    }

    public function test_update_permission_is_rechecked_when_confirming_an_exported_workbook(): void
    {
        $book = Buku::factory()->create();
        $user = User::factory()->create();
        foreach (['koleksi.buku.view', 'koleksi.buku.create'] as $permission) {
            $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($user);
        $path = tempnam(sys_get_temp_dir(), 'catalog-');
        try {
            file_put_contents($path, ExcelFacade::raw(new BukuWorkbookExport, Excel::XLSX));
            $response = $this->post(route('koleksi.buku.import.preview'), ['file' => new UploadedFile($path, 'buku.xlsx', null, UPLOAD_ERR_OK, true)]);
            $response->assertOk();
            $this->assertSame('skip', $response->viewData('preview')['rows'][0]['action']);
            $book->update(['judul' => 'Diubah setelah preview']);
            $this->post(route('koleksi.buku.import.confirm'), ['token' => $response->viewData('token')])->assertForbidden();
            $this->assertSame('Diubah setelah preview', $book->fresh()->judul);
        } finally {
            @unlink($path);
        }
    }

    public function test_export_buttons_download_workbook_and_empty_companion_zip(): void
    {
        $this->admin();
        Buku::factory()->create();
        $this->get(route('koleksi.buku.index'))->assertOk()->assertSee('ZIP Cover / PDF');
        $this->get(route('koleksi.buku.import.create'))->assertOk()->assertSee('kode_koleksi');
        foreach (['koleksi.buku.export', 'koleksi.buku.export.assets'] as $route) {
            $response = $this->post(route($route));
            $response->assertOk()->assertDownload();
            @unlink($response->baseResponse->getFile()->getPathname());
        }
    }

    public function test_anonymous_or_unprivileged_operator_cannot_export_collection(): void
    {
        $this->get(route('koleksi.buku.index'))->assertRedirect(route('login'));
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('koleksi.buku.view', 'web'));
        $this->actingAs($user);
        foreach (['koleksi.buku.export', 'koleksi.buku.export.assets'] as $route) {
            $this->post(route($route))->assertForbidden();
        }
    }

    public function test_archived_collection_code_is_shown_as_preview_error(): void
    {
        $this->admin();
        $book = Buku::factory()->create();
        $code = $book->kode_koleksi;
        $book->delete();
        $csv = "judul,kode_koleksi\nJudul baru,{$code}\n";
        $response = $this->post(route('koleksi.buku.import.preview'), ['file' => UploadedFile::fake()->createWithContent('archived.csv', $csv)]);
        $response->assertOk()->assertSee('kode_koleksi berada di arsip')->assertDontSee('Konfirmasi Import');
    }
}
