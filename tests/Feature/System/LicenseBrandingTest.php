<?php

namespace Tests\Feature\System;

use App\Services\LicenseService;
use Illuminate\Foundation\Testing\TestCase;

class LicenseBrandingTest extends TestCase
{
    public function test_celms_license_key_format_is_accepted(): void
    {
        $service = app(LicenseService::class);

        $this->assertTrue($service->validateFormat('CELMS-8F3A-91KD-72PL-4XQZ'));
        $this->assertFalse($service->validateFormat('LIBSYS-8F3A-91KD-72PL-4XQZ'));
    }
}
