<?php

namespace Tests\Feature\System;

use App\Services\SystemInfoService;
use Illuminate\Foundation\Testing\TestCase;

class SystemInfoTest extends TestCase
{
    public function test_application_info_uses_celms_release_metadata(): void
    {
        config([
            'app.name' => 'Cosmic E-Library Management System (CELMS)',
            'version.app' => '1.1',
            'version.build' => '1000',
            'version.release_date' => '2026-09-14',
        ]);

        $info = app(SystemInfoService::class)->getAppInfo();

        $this->assertSame('Cosmic E-Library Management System (CELMS)', $info['app_name']);
        $this->assertSame('1.1', $info['app_version']);
        $this->assertSame('1000', $info['build_number']);
        $this->assertSame('2026-09-14', $info['release_date']);
    }
}
