<?php

namespace Tests\Feature;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;

class NonTestingValidateCsrfToken extends ValidateCsrfToken
{
    protected function runningUnitTests(): bool
    {
        return false;
    }
}

class InstallerSecurityTest extends TestCase
{
    private string $testRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testRoot = sys_get_temp_dir().'\\devlib-installer-security-'.bin2hex(random_bytes(8));
        File::makeDirectory($this->testRoot.'/storage/framework/sessions', 0755, true);
        config([
            'installer.marker_path' => $this->testRoot.'/storage/.installed',
            'session.files' => $this->testRoot.'/storage/framework/sessions',
            'session.driver' => 'file',
            'installer.lock_path' => $this->testRoot.'/storage/framework/installer.lock',
            'installer.owner_path' => $this->testRoot.'/storage/framework/installer.owner',
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->testRoot);

        parent::tearDown();
    }

    public function test_installer_post_without_csrf_token_is_rejected_by_real_middleware(): void
    {
        $this->app->instance(
            ValidateCsrfToken::class,
            new NonTestingValidateCsrfToken($this->app, $this->app['encrypter']),
        );

        $this->withMiddleware()
            ->get(route('installer.database'))
            ->assertOk();

        $this->withMiddleware()
            ->post(route('installer.app.store'), [
                'app_name' => 'Rejected',
                'app_url' => 'https://example.test',
            ])
            ->assertStatus(419);
    }

    public function test_installed_marker_blocks_installer_without_side_effect(): void
    {
        File::put($this->testRoot.'/storage/.installed', 'installed');

        $this->withMiddleware()
            ->get(route('installer.welcome'))
            ->assertRedirect(route('login'));
    }
}
