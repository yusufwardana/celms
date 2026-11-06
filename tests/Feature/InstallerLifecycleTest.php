<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class InstallerLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private string $markerPath;

    private string $testRoot;

    protected function setUp(): void
    {
        if (env('DB_CONNECTION') !== 'mysql'
            || env('DB_HOST') !== '127.0.0.1'
            || (string) env('DB_PORT') !== (string) env('CELMS_INSTALLER_TEST_PORT', '3306')
            || env('DB_DATABASE') !== 'devlib_installer_test') {
            $this->markTestSkipped('Installer lifecycle requires the verified isolated MySQL database devlib_installer_test.');
        }

        parent::setUp();
        $this->testRoot = sys_get_temp_dir().'\\devlib-installer-'.bin2hex(random_bytes(8));
        $this->markerPath = $this->testRoot.'/storage/.installed';
        File::makeDirectory($this->testRoot.'/storage/app/public', 0755, true);
        File::makeDirectory($this->testRoot.'/storage/framework/sessions', 0755, true);
        File::makeDirectory($this->testRoot.'/storage/framework/cache/data', 0755, true);
        File::makeDirectory($this->testRoot.'/storage/framework/views', 0755, true);
        File::makeDirectory($this->testRoot.'/public', 0755, true);
        File::put($this->testRoot.'/.env', "APP_NAME=InstallerTest\nAPP_ENV=testing\nAPP_KEY=\nAPP_URL=http://localhost\nDB_CONNECTION=mysql\nSESSION_DRIVER=file\nCACHE_STORE=file\n");
        config([
            'installer.marker_path' => $this->markerPath,
            'installer.env_path' => $this->testRoot.'/.env',
            'installer.storage_target_path' => $this->testRoot.'/storage/app/public',
            'installer.storage_link_path' => $this->testRoot.'/public/storage',
            'installer.lock_path' => $this->testRoot.'/storage/framework/installer.lock',
            'installer.owner_path' => $this->testRoot.'/storage/framework/installer.owner',
            'view.compiled' => $this->testRoot.'/storage/framework/views',
            'session.files' => $this->testRoot.'/storage/framework/sessions',
            'cache.stores.file.path' => $this->testRoot.'/storage/framework/cache/data',
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->testRoot)) {
            File::deleteDirectory($this->testRoot);
        }

        parent::tearDown();
    }

    public function test_installer_completes_http_lifecycle_with_custom_super_admin_and_settings(): void
    {
        $this->get(route('installer.admin'))->assertRedirect(route('installer.process'));
        $this->get(route('installer.process'))->assertRedirect(route('installer.app'));
        $this->get(route('installer.finish'))->assertRedirect(route('installer.config'));

        session([
            'db_host' => env('DB_HOST'),
            'db_port' => env('DB_PORT'),
            'db_name' => env('DB_DATABASE'),
            'db_user' => env('DB_USERNAME'),
            'db_password' => env('DB_PASSWORD'),
        ]);

        $this->post(route('installer.app.store'), [
            'app_name' => 'SMANGUNLIB Test',
            'app_url' => 'http://localhost',
        ])->assertRedirect(route('installer.process'));

        $this->post(route('installer.process.env'))->assertOk()->assertJson(['success' => true]);
        $this->post(route('installer.process.key'))->assertOk()->assertJson(['success' => true]);
        $this->post(route('installer.process.symlink'))->assertOk()->assertJson(['success' => true]);
        $this->post(route('installer.process.migrate'))->assertOk()->assertJson(['success' => true]);
        $this->post(route('installer.process.seed'))->assertOk()->assertJson(['success' => true]);

        $this->get(route('installer.admin'))->assertOk();
        $this->post(route('installer.admin.store'), [
            'name' => 'Custom Administrator',
            'email' => 'custom-admin@example.test',
            'password' => 'custom-password',
            'password_confirmation' => 'custom-password',
        ])->assertRedirect(route('installer.config'));

        $this->post(route('installer.config.store'), [
            'tahun_ajaran' => '2026/2027',
            'semester' => 'ganjil',
            'timezone' => 'Asia/Jakarta',
            'locale' => 'id',
            'denda_per_hari' => 1500,
            'lama_pinjam_default' => 14,
            'maksimal_pinjam' => 5,
        ])->assertRedirect(route('installer.finish'));

        $this->get(route('installer.finish'))->assertOk();

        $admin = User::where('email', 'custom-admin@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('custom-password', $admin->password));
        $this->assertTrue($admin->hasRole(Role::findByName('super_admin', 'web')));
        $this->assertSame(1, User::role('super_admin')->count());
        $this->assertSame(1500, Setting::get('denda_per_hari'));
        $this->assertSame(14, Setting::get('lama_pinjam_default'));
        $this->assertSame(5, Setting::get('maksimal_pinjam'));
        $this->assertFileExists($this->markerPath);

        $this->get(route('installer.welcome'))->assertRedirect(route('login'));
        session()->forget('url.intended');
        $this->get(route('login'))->assertOk();
        $this->post('/login', [
            'identifier' => 'custom-admin@example.test',
            'password' => 'custom-password',
        ])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_failed_or_skipped_steps_do_not_create_marker(): void
    {
        $this->get(route('installer.finish'))->assertRedirect(route('installer.config'));
        $this->post(route('installer.process.key'))->assertJsonPath('success', false);
        $this->assertFileDoesNotExist($this->markerPath);
    }
}
