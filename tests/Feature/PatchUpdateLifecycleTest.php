<?php

namespace Tests\Feature;

use App\Models\SystemUpdate;
use App\Models\User;
use App\Services\SystemUpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PatchUpdateLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private string $source;

    private string $zip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/celms-patch-'.bin2hex(random_bytes(6));
        $this->source = $this->root.'/source';
        File::makeDirectory($this->source.'/app', 0755, true);
        File::makeDirectory($this->source.'/bootstrap/cache', 0755, true);
        File::put($this->source.'/app/Old.php', 'old');
        File::put($this->source.'/composer.json', '{}');
        File::put($this->source.'/composer.lock', '{}');
        $this->cli(['keygen']);
        $this->cli(['baseline', '--source', $this->source, '--id', 'fixture', '--version', '1.1.0']);
        File::put($this->source.'/app/Old.php', 'new');
        File::put($this->source.'/app/New.php', 'added');
        $result = $this->cli(['build', '--source', $this->source, '--baseline', 'fixture', '--version', '1.1.1', '--description', 'Perbaikan é', '--allow-untested', 'yes']);
        $this->zip = $result['zipPath'];
        File::put($this->source.'/app/Old.php', 'old');
        File::delete($this->source.'/app/New.php');
        config([
            'version.app' => '1.1',
            'version.application_root' => $this->source,
            'version.storage_root' => $this->root.'/storage',
            'version.update_root' => $this->root.'/storage/updates',
            'version.backup_root' => $this->root.'/storage/updates/backups',
            'version.temp_root' => $this->root.'/storage/updates/temp',
            'version.update_public_key' => File::get($this->root.'/keys/update-private.pem.public.pem'),
            'version.artisan_runner' => static function (): void {},
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_node_package_installs_and_persists_version_across_service_instances(): void
    {
        $service = app(SystemUpdateService::class);
        $service->preview($this->zip);
        $update = $service->install(User::factory()->create(), $this->zip);
        $this->assertSame('success', $update->status);
        $this->assertSame('new', File::get($this->source.'/app/Old.php'));
        $this->assertSame('added', File::get($this->source.'/app/New.php'));
        $this->assertSame('1.1.1', (new SystemUpdateService)->currentVersion());
        $boot = new Process([PHP_BINARY, '-r', 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); echo config("version.app");'], base_path(), ['UPDATE_STORAGE_ROOT' => $this->root.'/storage']);
        $boot->mustRun();
        $this->assertSame('1.1.1', trim($boot->getOutput()));
        $service->rollback($update);
        $this->assertSame('old', File::get($this->source.'/app/Old.php'));
        $this->assertFileDoesNotExist($this->source.'/app/New.php');
        $this->assertSame('1.1', (new SystemUpdateService)->currentVersion());
    }

    public function test_install_rechecks_drift_after_preview(): void
    {
        $service = app(SystemUpdateService::class);
        $service->preview($this->zip);
        File::put($this->source.'/app/Old.php', 'changed-on-host');
        try {
            $service->install(User::factory()->create(), $this->zip);
            $this->fail('Drift must reject install.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('baseline', $exception->getMessage());
        }
        $this->assertSame('changed-on-host', File::get($this->source.'/app/Old.php'));
        $this->assertFileDoesNotExist($this->source.'/app/New.php');
    }

    public function test_cache_failure_restores_files_and_version(): void
    {
        config(['version.artisan_runner' => static function (string $command): int {
            return $command === 'optimize:clear' ? 1 : 0;
        }]);
        try {
            app(SystemUpdateService::class)->install(User::factory()->create(), $this->zip);
            $this->fail('Cache failure must abort.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('optimize:clear', $exception->getMessage());
        }
        $this->assertSame('old', File::get($this->source.'/app/Old.php'));
        $this->assertFileDoesNotExist($this->source.'/app/New.php');
        $this->assertSame('1.1', (new SystemUpdateService)->currentVersion());
    }

    public function test_concurrent_install_is_rejected_even_with_array_cache(): void
    {
        File::makeDirectory($this->root.'/storage/updates', 0755, true);
        $lock = fopen($this->root.'/storage/updates/install.lock', 'c');
        flock($lock, LOCK_EX);
        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('administrator lain');
            app(SystemUpdateService::class)->install(User::factory()->create(), $this->zip);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function test_package_replacement_since_preview_is_rejected(): void
    {
        $preview = app(SystemUpdateService::class)->preview($this->zip);
        File::append($this->zip, 'changed');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Paket berubah sejak preview');
        app(SystemUpdateService::class)->install(User::factory()->create(), $this->zip, $preview['package_sha256']);
    }

    public function test_corrupt_backup_is_reported_and_not_used_for_restoration(): void
    {
        config(['version.filesystem_copy' => function (string $source, string $target, string $relative): bool {
            if ($relative === 'app/New.php') {
                $backups = glob($this->root.'/storage/updates/backups/*/app/Old.php');
                File::put($backups[0], 'corrupted');
                throw new \RuntimeException('Copy fault');
            }

            return copy($source, $target);
        }]);
        try {
            app(SystemUpdateService::class)->install(User::factory()->create(), $this->zip);
            $this->fail('Copy should fail.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Copy fault', $exception->getMessage());
        }
        $this->assertStringContainsString('rollback gagal', SystemUpdate::latest('id')->firstOrFail()->log);
        $this->assertNotSame('corrupted', File::get($this->source.'/app/Old.php'));
    }

    public function test_backup_index_tracks_new_files_for_rollback(): void
    {
        $archive = new \ZipArchive;
        $archive->open($this->zip);
        $manifest = json_decode($archive->getFromName('update.json'), true);
        $archive->close();
        $this->assertNull($manifest['before']['app/New.php']);
        $update = app(SystemUpdateService::class)->install(User::factory()->create(), $this->zip);
        $this->assertDirectoryExists($update->backup_path);
        $this->assertFileExists($update->backup_path.'/.backup-index.json');
        app(SystemUpdateService::class)->rollback($update);
        $this->assertFileDoesNotExist($this->source.'/app/New.php');
    }

    public function test_public_key_file_can_be_used_without_environment_configuration(): void
    {
        File::ensureDirectoryExists($this->root.'/storage/app');
        File::copy($this->root.'/keys/update-private.pem.public.pem', $this->root.'/storage/app/update-public.pem');
        config(['version.update_public_key' => null]);
        $preview = app(SystemUpdateService::class)->preview($this->zip);
        $this->assertCount(2, $preview['files']);
    }

    public function test_failed_health_check_restores_files_without_advancing_version(): void
    {
        File::deleteDirectory($this->source.'/bootstrap/cache');
        try {
            app(SystemUpdateService::class)->install(User::factory()->create(), $this->zip);
            $this->fail('Health check should fail.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('kesehatan', $exception->getMessage());
        }
        $this->assertSame('old', File::get($this->source.'/app/Old.php'));
        $this->assertFileDoesNotExist($this->source.'/app/New.php');
        $this->assertSame('1.1', app(SystemUpdateService::class)->currentVersion());
    }

    public function test_database_migration_patch_requires_verified_backup_and_runs_migrate(): void
    {
        $migrationPackage = $this->createMigrationPatch();
        $retryPackage = $this->root.'/migration-retry.zip';
        File::copy($migrationPackage, $retryPackage);
        $preview = app(SystemUpdateService::class)->preview($migrationPackage);
        $this->assertTrue($preview['manifest']['migrations']);

        config(['version.database_backup_path' => null]);
        try {
            app(SystemUpdateService::class)->install(User::factory()->create(), $migrationPackage);
            $this->fail('A migration patch must require a verified database backup.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('backup database DEVLIB', $exception->getMessage());
        }

        $backupPath = $this->createVerifiedDatabaseBackup();
        $commands = [];
        config([
            'version.database_backup_path' => $backupPath,
            'version.database_backup_database' => 'celms_test',
            'version.artisan_runner' => static function (string $command, array $parameters = []) use (&$commands): void {
                $commands[] = $command;
            },
        ]);
        $update = app(SystemUpdateService::class)->install(User::factory()->create(), $retryPackage);

        $this->assertSame('success', $update->status);
        $this->assertContains('migrate', $commands);
        $this->assertSame('<?php return new class {};', File::get($this->source.'/database/migrations/2026_11_02_120000_add_catalog_index.php'));
        $this->assertTrue($update->metadata['migrations']);

        $nextBaseline = 'database-failure-'.bin2hex(random_bytes(4));
        $this->cli(['baseline', '--source', $this->source, '--id', $nextBaseline, '--version', '1.1.1']);
        $failedMigration = 'database/migrations/2026_11_03_120000_add_checkout_index.php';
        File::put($this->source.'/'.$failedMigration, '<?php return new class {};');
        $failedPackage = $this->cli([
            'build', '--source', $this->source, '--baseline', $nextBaseline, '--version', '1.1.2',
            '--description', 'Uji pemulihan migrasi', '--allow-untested', 'yes',
        ])['zipPath'];
        File::delete($this->source.'/'.$failedMigration);
        config(['version.artisan_runner' => static function (string $command): int {
            return $command === 'migrate' ? 1 : 0;
        }]);

        try {
            app(SystemUpdateService::class)->install(User::factory()->create(), $failedPackage);
            $this->fail('A failed migration must fail the update.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('migrate', $exception->getMessage());
        }
        $failedUpdate = SystemUpdate::latest('id')->firstOrFail();
        $this->assertSame('failed', $failedUpdate->status);
        $this->assertStringContainsString($backupPath, $failedUpdate->log);
        $this->assertFileDoesNotExist($this->source.'/'.$failedMigration);
    }

    /** @param array<int, string> $arguments @return array<string, mixed> */
    private function cli(array $arguments): array
    {
        $process = new Process(array_merge(['node', base_path('../celms-dev-center/scripts/patch.mjs')], $arguments, ['--data', $this->root]));
        $process->mustRun();

        return json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function createMigrationPatch(): string
    {
        $baselineId = 'database-fixture-'.bin2hex(random_bytes(4));
        $this->cli(['baseline', '--source', $this->source, '--id', $baselineId, '--version', '1.1.0']);
        File::ensureDirectoryExists($this->source.'/database/migrations');
        File::put($this->source.'/database/migrations/2026_11_02_120000_add_catalog_index.php', '<?php return new class {};');
        $result = $this->cli([
            'build', '--source', $this->source, '--baseline', $baselineId, '--version', '1.1.1',
            '--description', 'Paket migrasi database', '--allow-untested', 'yes',
        ]);
        File::delete($this->source.'/database/migrations/2026_11_02_120000_add_catalog_index.php');

        return $result['zipPath'];
    }

    private function createVerifiedDatabaseBackup(): string
    {
        $sql = '-- isolated test backup';
        $path = $this->root.'/database-backup.zip';
        $archive = new \ZipArchive;
        $archive->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $archive->addFromString('database.sql', $sql);
        $archive->addFromString('backup.json', json_encode([
            'format' => 'devlib-database-backup-v1',
            'database' => 'celms_test',
            'sql_file' => 'database.sql',
            'sql_sha256' => hash('sha256', $sql),
        ], JSON_THROW_ON_ERROR));
        $archive->close();

        return $path;
    }
}
