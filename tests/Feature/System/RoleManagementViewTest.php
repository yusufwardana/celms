<?php

namespace Tests\Feature\System;

use Illuminate\Foundation\Testing\TestCase;

class RoleManagementViewTest extends TestCase
{
    /**
     * A basic feature test example.
     */
    public function test_example(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
