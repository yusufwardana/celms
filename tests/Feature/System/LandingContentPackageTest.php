<?php

namespace Tests\Feature\System;

use App\Models\LandingContent;
use App\Models\LandingMenu;
use App\Models\Setting;
use App\Models\User;
use App\Services\LandingContentPackage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use ZipArchive;

class LandingContentPackageTest extends TestCase
{
    use DatabaseTransactions;

    private ?string $root = null;

    private string $privateKey = '';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->root = sys_get_temp_dir().'/celms-landing-test-'.Str::uuid();
        File::makeDirectory($this->root, 0755, true);
        $openssl = (new ExecutableFinder)->find('openssl');
        $this->assertNotNull($openssl);
        (new Process([$openssl, 'genrsa', '-out', $this->root.'/private.pem', '2048']))->mustRun();
        $this->privateKey = file_get_contents($this->root.'/private.pem');
        $key = openssl_pkey_get_private($this->privateKey);
        file_put_contents($this->root.'/installed', 'test');
        config(['version.update_public_key' => openssl_pkey_get_details($key)['key'], 'installer.marker_path' => $this->root.'/installed']);
        LandingContent::withTrashed()->forceDelete();
        LandingMenu::withTrashed()->forceDelete();
        Setting::whereIn('key', app(LandingContentPackage::class)->allowedSettings())->delete();
        Setting::where('key', 'like', 'landing_sync.%')->delete();
    }

    protected function tearDown(): void
    {
        if ($this->root && str_starts_with(basename($this->root), 'celms-landing-test-')) {
            File::deleteDirectory($this->root);
        }
        parent::tearDown();
    }

    private function fixture(): array
    {
        Storage::disk('public')->put('landing/test.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jp1sAAAAASUVORK5CYII='));
        $content = LandingContent::create(['type' => 'news', 'title' => 'Berita literasi', 'slug' => 'berita-literasi', 'body' => '<p>Belajar bersama</p><img src="/storage/landing/test.png">', 'image' => 'landing/test.png', 'status' => 'published', 'sort_order' => 0]);
        $parent = LandingMenu::create(['name' => 'Beranda', 'url' => '#beranda', 'sort_order' => 0, 'is_active' => true]);
        LandingMenu::create(['name' => 'Berita', 'url' => '#berita', 'parent_id' => $parent->id, 'sort_order' => 1, 'is_active' => true]);
        Setting::set('landing.hero_title', 'Selamat membaca');
        Setting::set('smtp.password', 'must-never-export');

        return [$content, $parent];
    }

    private function package(string $name = 'content.zip'): string
    {
        $path = $this->root.'/'.$name;
        app(LandingContentPackage::class)->export($path, $this->root.'/private.pem', 'Pembaruan beranda');

        return $path;
    }

    private function rewrite(string $path, callable $change, bool $sign = true): void
    {
        $zip = new ZipArchive;
        $zip->open($path);
        $manifest = json_decode($zip->getFromName('content.json'), true);
        unset($manifest['signature']);
        $manifest = $change($manifest);
        $sort = function (mixed $value) use (&$sort): mixed {
            if (! is_array($value)) {
                return $value;
            }
            if (! array_is_list($value)) {
                ksort($value, SORT_STRING);
            }

            return array_map($sort, $value);
        };
        if ($sign) {
            openssl_sign(json_encode($sort($manifest), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $signature, $this->privateKey, OPENSSL_ALGO_SHA256);
            $manifest['signature'] = base64_encode($signature);
        } else {
            $manifest['signature'] = base64_encode('invalid');
        }
        $zip->addFromString('content.json', json_encode($manifest));
        $zip->close();
    }

    public function test_export_contains_only_public_landing_data_and_referenced_media(): void
    {
        $this->fixture();
        $path = $this->package();
        $zip = new ZipArchive;
        $zip->open($path);
        $manifest = json_decode($zip->getFromName('content.json'), true);
        $this->assertArrayNotHasKey('users', $manifest);
        $this->assertArrayNotHasKey('smtp.password', $manifest['settings']);
        $this->assertStringNotContainsString('must-never-export', $zip->getFromName('content.json'));
        $this->assertSame(2, $zip->numFiles);
        $this->assertNotFalse($zip->getFromName('media/landing/test.png'));
        $zip->close();
        $this->assertSame(1, app(LandingContentPackage::class)->preview($path)['media_count']);
    }

    public function test_import_maps_different_destination_ids_and_replay_does_not_duplicate_data(): void
    {
        [$source] = $this->fixture();
        $path = $this->package();
        LandingContent::withTrashed()->forceDelete();
        LandingMenu::withTrashed()->forceDelete();
        $target = LandingContent::create(['type' => 'news', 'slug' => 'berita-literasi', 'title' => 'Judul lama', 'status' => 'draft', 'sort_order' => 0]);
        LandingContent::create(['type' => 'faq', 'title' => 'Konten khusus hosting', 'slug' => 'khusus-hosting', 'status' => 'active', 'sort_order' => 0]);
        $this->assertNotSame($source->id, $target->id);
        $service = app(LandingContentPackage::class);
        $preview = $service->preview($path);
        $result = $service->apply($path, $preview['target_digest']);
        $this->assertFileExists($result['backup']);
        $backup = new ZipArchive;
        $backup->open($result['backup']);
        $metadata = json_decode($backup->getFromName('backup.json'), true);
        $sql = $backup->getFromName($metadata['sql_file']);
        $this->assertStringContainsString('SET FOREIGN_KEY_CHECKS=0;', $sql);
        $this->assertStringContainsString('SET FOREIGN_KEY_CHECKS=1;', $sql);
        $this->assertSame($metadata['sql_sha256'], hash('sha256', $sql));
        $backup->close();
        $this->assertSame('Berita literasi', $target->fresh()->title);
        $this->assertSame(2, LandingContent::count());
        $this->assertSame(2, LandingMenu::count());
        $this->assertSame(LandingMenu::where('name', 'Beranda')->firstOrFail()->id, LandingMenu::where('name', 'Berita')->firstOrFail()->parent_id);
        $this->assertStringStartsWith('landing-sync/', $target->fresh()->image);
        Storage::disk('public')->assertExists($target->fresh()->image);
        $replay = $service->preview($path);
        $this->assertSame(['skip' => count($replay['rows'])], $replay['counts']);
        $this->assertNull($service->apply($path, $replay['target_digest'])['backup']);
        $this->assertSame(2, LandingContent::count());
    }

    public function test_source_identity_updates_renamed_slug_without_adding_a_second_content(): void
    {
        [$content] = $this->fixture();
        $service = app(LandingContentPackage::class);
        $path = $this->package();
        $service->apply($path, $service->preview($path)['target_digest']);
        $this->rewrite($path, function (array $manifest): array {
            $manifest['contents'][0]['data']['title'] = 'Judul baru';
            $manifest['contents'][0]['data']['slug'] = 'slug-baru';

            return $manifest;
        });
        $service->apply($path, $service->preview($path)['target_digest']);
        $this->assertSame(1, LandingContent::count());
        $this->assertSame('slug-baru', $content->fresh()->slug);
    }

    public function test_tampered_signature_is_rejected(): void
    {
        $this->fixture();
        $path = $this->package();
        $this->rewrite($path, fn (array $m): array => $m, false);
        $this->expectExceptionMessage('Tanda tangan');
        app(LandingContentPackage::class)->preview($path);
    }

    public function test_local_image_urls_are_portable_and_publication_dates_keep_their_timezone(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        [$content] = $this->fixture();
        $content->update(['image' => rtrim(config('app.url'), '/').'/storage/landing/test.png', 'content_date' => '2026-11-06', 'published_at' => '2026-11-06 10:00:00']);
        $path = $this->package();
        $zip = new ZipArchive;
        $zip->open($path);
        $manifest = json_decode($zip->getFromName('content.json'), true);
        $zip->close();
        $this->assertSame('landing/test.png', $manifest['contents'][0]['data']['image']);
        $service = app(LandingContentPackage::class);
        $service->apply($path, $service->preview($path)['target_digest']);
        $this->assertSame('2026-11-06', $content->fresh()->getRawOriginal('content_date'));
        $this->assertSame('2026-11-06 10:00:00', $content->fresh()->getRawOriginal('published_at'));
    }

    public function test_signed_private_settings_are_rejected(): void
    {
        $this->fixture();
        $path = $this->package();
        $this->rewrite($path, function (array $m): array {
            $m['settings']['smtp.password'] = ['value' => 'bad', 'type' => 'string'];

            return $m;
        });
        $this->expectExceptionMessage('di luar cakupan');
        app(LandingContentPackage::class)->preview($path);
    }

    public function test_unlisted_archive_entries_are_rejected(): void
    {
        $this->fixture();
        $path = $this->package();
        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('../escape.php', 'bad');
        $zip->close();
        $this->expectExceptionMessage('File tambahan');
        app(LandingContentPackage::class)->preview($path);
    }

    public function test_changed_media_bytes_are_rejected(): void
    {
        $this->fixture();
        $path = $this->package();
        $zip = new ZipArchive;
        $zip->open($path);
        $zip->addFromString('media/landing/test.png', 'corrupt');
        $zip->close();
        $this->expectException(RuntimeException::class);
        app(LandingContentPackage::class)->preview($path);
    }

    public function test_html_is_sanitized_and_missing_imported_media_can_be_repaired(): void
    {
        [$content] = $this->fixture();
        $path = $this->package();
        $this->rewrite($path, function (array $m): array {
            $m['contents'][0]['data']['body'] = '<script>alert(1)</script><p>Aman</p>';

            return $m;
        });
        $service = app(LandingContentPackage::class);
        $service->apply($path, $service->preview($path)['target_digest']);
        $this->assertStringNotContainsString('<script', $content->fresh()->body);
        $this->assertStringContainsString('Aman', $content->fresh()->body);
        $image = $content->fresh()->image;
        Storage::disk('public')->delete($image);
        $service->apply($path, $service->preview($path)['target_digest']);
        Storage::disk('public')->assertExists($image);
        $this->assertSame(1, LandingContent::count());
    }

    public function test_menu_cycles_are_rejected_before_any_writes(): void
    {
        $this->fixture();
        $path = $this->package();
        $this->rewrite($path, function (array $m): array {
            $m['menus'][0]['parent_source_id'] = $m['menus'][0]['source_id'];

            return $m;
        });
        $this->expectExceptionMessage('siklus');
        app(LandingContentPackage::class)->preview($path);
    }

    public function test_target_changes_after_preview_require_a_new_review(): void
    {
        [$content] = $this->fixture();
        $path = $this->package();
        $service = app(LandingContentPackage::class);
        $preview = $service->preview($path);
        $content->update(['title' => 'Perubahan admin hosting']);
        $this->expectExceptionMessage('berubah sejak preview');
        $service->apply($path, $preview['target_digest']);
    }

    public function test_archived_destination_content_is_explicitly_previewed_and_restored(): void
    {
        [$content] = $this->fixture();
        $path = $this->package();
        $content->delete();
        $service = app(LandingContentPackage::class);
        $preview = $service->preview($path);
        $this->assertSame(1, $preview['counts']['restore']);
        $service->apply($path, $preview['target_digest']);
        $this->assertFalse($content->fresh()->trashed());
    }

    public function test_failed_import_rolls_back_database_and_new_media(): void
    {
        [$content] = $this->fixture();
        $path = $this->package();
        $service = app(LandingContentPackage::class);
        $preview = $service->preview($path);
        $dispatcher = LandingContent::getEventDispatcher();
        LandingContent::setEventDispatcher(clone $dispatcher);
        LandingContent::saving(function (): void {
            throw new RuntimeException('simulated landing save failure');
        });
        try {
            $service->apply($path, $preview['target_digest']);
            $this->fail('Import must fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('simulated landing save failure', $exception->getMessage());
        } finally {
            LandingContent::setEventDispatcher($dispatcher);
        }
        $this->assertSame('landing/test.png', $content->fresh()->image);
        $this->assertSame([], Storage::disk('public')->files('landing-sync'));
    }

    public function test_admin_can_preview_and_apply_while_other_users_are_denied(): void
    {
        $this->fixture();
        $path = $this->package();
        $user = User::factory()->create(['must_change_password' => false]);
        $this->actingAs($user)->get(route('system.landing-package.index'))->assertForbidden();
        $user->assignRole(Role::findOrCreate('super_admin', 'web'));
        $this->actingAs($user)->post(route('system.landing-package.preview'), ['package' => new UploadedFile($path, 'content.zip', 'application/zip', null, true)])->assertSessionHasNoErrors()->assertRedirect(route('system.landing-package.index'));
        $this->get(route('system.landing-package.index'))->assertOk()->assertSee('Preview pembaruan');
        $token = session('landing_content_preview.token');
        $this->post(route('system.landing-package.apply'), ['token' => $token])->assertSessionHasNoErrors()->assertRedirect(route('system.landing-package.index'));
        $this->assertNull(session('landing_content_preview'));
    }
}
