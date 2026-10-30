<?php

namespace Tests\Feature\Administrasi;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Spatie\Permission\Models\Permission;

class AdministrasiRouteTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(string $permission): User
    {
        Permission::findOrCreate($permission, 'web');
        $user = User::factory()->create();
        $user->givePermissionTo($permission);

        return $user;
    }

    public function test_tata_tertib_route_does_not_404(): void
    {
        $this->actingAs($this->userWith('administrasi.tata_tertib.view'))
            ->get(route('administrasi.tata_tertib'))
            ->assertOk();
    }

    public function test_struktur_route_does_not_404(): void
    {
        $this->actingAs($this->userWith('administrasi.struktur.view'))
            ->get(route('administrasi.struktur'))
            ->assertOk();
    }

    public function test_sop_route_does_not_404(): void
    {
        $this->actingAs($this->userWith('administrasi.sop.view'))
            ->get(route('administrasi.sop'))
            ->assertOk();
    }
}
