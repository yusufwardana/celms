<?php

namespace Tests\Feature\Administrasi;

use App\Http\Middleware\CheckIfInstalled;
use App\Http\Middleware\DenyHeadmasterMutations;
use App\Http\Middleware\LoadTheme;
use App\Models\DokumenAdministrasi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AdministrasiDownloadAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([CheckIfInstalled::class, DenyHeadmasterMutations::class, LoadTheme::class]);
        Permission::findOrCreate('administrasi.sop.view', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('administrasi.sop.view');
        $this->actingAs($user);
        Storage::fake();
    }

    public function test_authorized_category_can_download_document(): void
    {
        $document = DokumenAdministrasi::withoutEvents(fn () => DokumenAdministrasi::create([
            'kategori_dokumen' => 'sop',
            'judul' => 'Panduan',
            'file_path' => 'private/administrasi/sop/document.pdf',
            'tipe_file' => 'pdf',
            'ukuran_file' => 1,
        ]));
        Storage::put($document->file_path, 'content');

        $this->get(route('administrasi.download', ['kategori' => 'sop', 'dokuman' => $document->id]))
            ->assertOk()->assertDownload('Panduan.pdf');
    }

    public function test_download_rejects_unauthorized_category(): void
    {
        $this->get(route('administrasi.download', ['kategori' => 'tata_tertib', 'dokuman' => 1]))->assertForbidden();
    }

    public function test_download_returns_not_found_for_missing_document(): void
    {
        $this->get(route('administrasi.download', ['kategori' => 'sop', 'dokuman' => 999]))->assertNotFound();
    }

    public function test_download_returns_not_found_for_missing_file(): void
    {
        $document = DokumenAdministrasi::withoutEvents(fn () => DokumenAdministrasi::create([
            'kategori_dokumen' => 'sop',
            'judul' => 'Panduan',
            'file_path' => 'private/administrasi/sop/missing.pdf',
            'tipe_file' => 'pdf',
            'ukuran_file' => 1,
        ]));

        $this->get(route('administrasi.download', ['kategori' => 'sop', 'dokuman' => $document->id]))->assertNotFound();
    }

    public function test_download_rejects_document_from_another_category(): void
    {
        $document = DokumenAdministrasi::withoutEvents(fn () => DokumenAdministrasi::create([
            'kategori_dokumen' => 'tata_tertib',
            'judul' => 'Dokumen rahasia',
            'file_path' => 'private/administrasi/tata_tertib/document.pdf',
            'tipe_file' => 'pdf',
            'ukuran_file' => 1,
        ]));
        Storage::put($document->file_path, 'private content');

        $this->get(route('administrasi.download', ['kategori' => 'sop', 'dokuman' => $document->id]))->assertNotFound();
    }
}
