<?php

namespace Tests\Feature\System;

use App\Services\RuntimeAuthorizationScanner;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

class RuntimeAuthorizationScannerTest extends TestCase
{
    public function test_runtime_scanner_command_exists_and_returns_json(): void
    {
        $exitCode = Artisan::call('devlib:audit-runtime-authorization', ['--json' => true]);
        $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(0, $exitCode);
        $this->assertTrue($payload['meta']['read_only']);
        $this->assertArrayHasKey('findings', $payload);
        $this->assertArrayHasKey('summary', $payload);
        $this->assertSame(0, $payload['summary']['authorization_legacy']);
        $this->assertContains('compatibility', array_column($payload['findings'], 'classification'));
    }

    public function test_scanner_detects_legacy_authorization_in_a_fixture(): void
    {
        $fixturePath = base_path('app/RuntimeAuthorizationScannerFixture.php');
        File::put($fixturePath, "<?php\nif (auth()->user()->hasRole('siswa')) { return true; }\n");

        try {
            $report = app(RuntimeAuthorizationScanner::class)->scan(base_path());

            $finding = collect($report['findings'])->firstWhere('file', str_replace('\\', '/', $fixturePath));
            $this->assertSame('authorization_legacy', $finding['classification']);
            $this->assertSame('siswa', $finding['legacy_role']);
        } finally {
            File::delete($fixturePath);
        }
    }
}
