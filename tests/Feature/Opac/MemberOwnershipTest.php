<?php

namespace Tests\Feature\Opac;

use Illuminate\Foundation\Testing\TestCase;

class MemberOwnershipTest extends TestCase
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
