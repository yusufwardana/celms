<?php

namespace Tests\Feature\Authorization;

use Illuminate\Foundation\Testing\TestCase;

class MutationAuthorizationMatrixTest extends TestCase
{
    public function test_mutation_matrix_has_a_declared_matrix_contract(): void
    {
        $matrix = require base_path('tests/Support/mutation-authorization-matrix.php');

        $this->assertArrayHasKey('kepala_sekolah', $matrix);
        $this->assertArrayHasKey('pustakawan', $matrix);
        $this->assertArrayHasKey('kepala_perpustakaan', $matrix);
        $this->assertArrayHasKey('super_admin', $matrix);
        $this->assertNotEmpty($matrix['kepala_sekolah']['denied']);
        $this->assertNotEmpty($matrix['pustakawan']['allowed']);
    }
}
