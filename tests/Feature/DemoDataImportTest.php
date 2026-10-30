<?php

namespace Tests\Feature;

use App\Models\Anggota;
use App\Models\Buku;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\DokumenAdministrasi;
use App\Models\Eksemplar;
use App\Models\Inventaris;
use App\Models\Kategori;
use App\Models\LandingContent;
use App\Models\LandingMenu;
use App\Models\MediaAsset;
use App\Models\Peminjaman;
use App\Models\Penerbit;
use App\Models\Penulis;
use App\Models\PesertaLiterasi;
use App\Models\ProgramLiterasi;
use App\Models\RakLokasi;
use App\Models\Reservasi;
use App\Models\User;
use App\Models\Visit;
use App\Services\Demo\DemoPackageService;
use App\Services\Demo\InvalidPackageException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use ZipArchive;

class DemoDataImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_is_idempotent_and_relationships_valid(): void
    {
        $zip = storage_path('app/demo/smangunlib-demo.zip');
        $this->assertFileExists($zip);

        $service = app(DemoPackageService::class);
        $file = new UploadedFile($zip, 'smangunlib-demo.zip', 'application/zip', null, true);

        // Package valid.
        $validated = $service->validate($file);
        $this->assertSame('smangunlib-demo', $validated['package']);
        $this->assertGreaterThan(0, $validated['counts']['buku'] ?? 0);
        $this->assertGreaterThan(0, $validated['counts']['kategori'] ?? 0);

        $before = $this->counts();

        // ---- Import pertama ----
        $first = $service->import($file);
        $this->assertTrue($first['ok']);
        $this->assertGreaterThan(0, $first['imported']['kategori'] ?? 0, 'import pertama harus membuat kategori');
        $this->assertGreaterThan(0, $first['imported']['buku'] ?? 0, 'import pertama harus membuat buku');
        $this->assertGreaterThan(0, $first['imported']['eksemplar'] ?? 0, 'import pertama harus membuat eksemplar');
        $this->assertGreaterThan(0, $first['imported']['users'] ?? 0, 'import pertama harus membuat user demo');

        $afterFirst = $this->counts();
        foreach ($first['imported'] as $entity => $count) {
            $this->assertEquals($count, $afterFirst[$entity] - $before[$entity], "jumlah record {$entity} setelah import pertama");
        }

        $this->assertNoDuplicateDemoIds();

        // ---- Import kedua: semua harus di-skip, tidak ada tambahan ----
        $second = $service->import($file);
        $this->assertTrue($second['ok']);
        $this->assertSame([], $second['imported'], 'import kedua harus 0 record baru');
        foreach ($first['imported'] as $entity => $count) {
            $this->assertEquals($count, $second['skipped'][$entity] ?? 0, "import kedua harus skip {$count} {$entity}");
        }
        $this->assertEquals($afterFirst, $this->counts(), 'tidak ada record baru setelah import kedua');

        // ---- Import ketiga: tetap idempotent ----
        $third = $service->import($file);
        $this->assertTrue($third['ok']);
        $this->assertSame([], $third['imported'], 'import ketiga harus 0 record baru');
        foreach ($first['imported'] as $entity => $count) {
            $this->assertEquals($count, $third['skipped'][$entity] ?? 0, "import ketiga harus skip {$count} {$entity}");
        }
        $this->assertEquals($afterFirst, $this->counts(), 'tidak ada record baru setelah import ketiga');

        // ---- Integrity: FK & relationships valid ----
        $this->assertForeignKeysValid();
        $this->assertEquals(0, Buku::query()->whereNotNull('demo_id')->whereDoesntHave('kategori')->count(), 'setiap buku demo harus punya minimal 1 kategori');
    }

    public function test_failed_import_leaves_no_partial_data(): void
    {
        $zipPath = storage_path('app/demo/_corrupt_test.zip');

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $zip->addFromString('manifest.json', json_encode([
            'package' => 'corrupt-package',
            'application' => 'SMANGUNLIB',
            'format_version' => 1,
        ]));
        $zip->addFromString('data/kategori.json', '{bukan json}');
        $zip->close();

        $before = $this->counts();

        $file = new UploadedFile($zipPath, '_corrupt_test.zip', 'application/zip', null, true);

        try {
            app(DemoPackageService::class)->import($file);
            $this->fail('Import package korup harus melempar InvalidPackageException');
        } catch (InvalidPackageException) {
            // Diharapkan: validasi gagal sebelum menulis data apa pun.
        } finally {
            @unlink($zipPath);
        }

        $this->assertEquals($before, $this->counts(), 'import gagal tidak boleh meninggalkan data parsial');
    }

    public function test_primary_demo_member_accounts_are_linked_to_member_profiles(): void
    {
        $zip = storage_path('app/demo/smangunlib-demo.zip');
        $this->assertFileExists($zip);

        $file = new UploadedFile($zip, 'smangunlib-demo.zip', 'application/zip', null, true);
        app(DemoPackageService::class)->import($file);

        foreach (['demo_user_siswa', 'demo_user_guru', 'demo_user_tendik'] as $demoId) {
            $user = User::where('demo_id', $demoId)->firstOrFail();

            $this->assertNotNull($user->anggota, "{$demoId} harus memiliki profil anggota");
            $this->assertSame($user->id, $user->anggota->user_id);
        }
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        return [
            'users' => User::count(),
            'anggota' => Anggota::count(),
            'kategori' => Kategori::count(),
            'rak_lokasi' => RakLokasi::count(),
            'penulis' => Penulis::count(),
            'penerbit' => Penerbit::count(),
            'buku' => Buku::count(),
            'eksemplar' => Eksemplar::count(),
            'inventaris' => Inventaris::count(),
            'peminjaman' => Peminjaman::count(),
            'detail_peminjaman' => DetailPeminjaman::count(),
            'denda' => Denda::count(),
            'reservasi' => Reservasi::count(),
            'landing_contents' => LandingContent::count(),
            'landing_menus' => LandingMenu::count(),
            'dokumen_administrasi' => DokumenAdministrasi::count(),
            'program_literasi' => ProgramLiterasi::count(),
            'peserta_literasi' => PesertaLiterasi::count(),
            'visits' => Visit::count(),
            'media_assets' => MediaAsset::count(),
        ];
    }

    private function assertNoDuplicateDemoIds(): void
    {
        $models = [
            User::class, Anggota::class, Kategori::class, RakLokasi::class,
            Penulis::class, Penerbit::class, Buku::class, Eksemplar::class,
            Inventaris::class, Peminjaman::class, DetailPeminjaman::class,
            Denda::class, Reservasi::class, LandingContent::class, LandingMenu::class,
            DokumenAdministrasi::class, ProgramLiterasi::class, PesertaLiterasi::class,
            Visit::class, MediaAsset::class,
        ];

        foreach ($models as $model) {
            $duplicates = $model::query()
                ->whereNotNull('demo_id')
                ->select('demo_id')
                ->groupBy('demo_id')
                ->havingRaw('COUNT(*) > 1')
                ->get()
                ->count();

            $this->assertEquals(0, $duplicates, "duplicate demo_id di {$model}");
        }
    }

    private function assertForeignKeysValid(): void
    {
        $this->assertEquals(0, Eksemplar::query()->whereNotNull('demo_id')->whereNotIn('buku_id', Buku::select('id'))->count(), 'eksemplar mengacu buku yang tidak ada');
        $this->assertEquals(0, DetailPeminjaman::query()->whereNotNull('demo_id')->whereNotIn('peminjaman_id', Peminjaman::select('id'))->count(), 'detail_peminjaman mengacu peminjaman yang tidak ada');
        $this->assertEquals(0, DetailPeminjaman::query()->whereNotNull('demo_id')->whereNotIn('eksemplar_id', Eksemplar::select('id'))->count(), 'detail_peminjaman mengacu eksemplar yang tidak ada');
        $this->assertEquals(0, Peminjaman::query()->whereNotNull('demo_id')->whereNotIn('anggota_id', Anggota::select('id'))->count(), 'peminjaman mengacu anggota yang tidak ada');
        $this->assertEquals(0, Denda::query()->whereNotNull('demo_id')->whereNotIn('detail_peminjaman_id', DetailPeminjaman::select('id'))->count(), 'denda mengacu detail_peminjaman yang tidak ada');
        $this->assertEquals(0, Reservasi::query()->whereNotNull('demo_id')->whereNotIn('anggota_id', Anggota::select('id'))->count(), 'reservasi mengacu anggota yang tidak ada');
        $this->assertEquals(0, Reservasi::query()->whereNotNull('demo_id')->whereNotIn('buku_id', Buku::select('id'))->count(), 'reservasi mengacu buku yang tidak ada');
        $this->assertEquals(0, PesertaLiterasi::query()->whereNotNull('demo_id')->whereNotIn('program_literasi_id', ProgramLiterasi::select('id'))->count(), 'peserta_literasi mengacu program yang tidak ada');
        $this->assertEquals(0, PesertaLiterasi::query()->whereNotNull('demo_id')->whereNotIn('anggota_id', Anggota::select('id'))->count(), 'peserta_literasi mengacu anggota yang tidak ada');

        // Kolom user nullable: hanya nilainya yang terisi harus valid.
        $this->assertEquals(0, Anggota::query()->whereNotNull('user_id')->whereNotIn('user_id', User::select('id'))->count(), 'anggota mengacu user yang tidak ada');
        $this->assertEquals(0, DokumenAdministrasi::query()->whereNotNull('user_id')->whereNotIn('user_id', User::select('id'))->count(), 'dokumen_administrasi mengacu user yang tidak ada');
        $this->assertEquals(0, Denda::query()->whereNotNull('user_id')->whereNotIn('user_id', User::select('id'))->count(), 'denda mengacu user yang tidak ada');
    }
}
