<?php

namespace Tests\Feature\GLS;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Routing\Router;
use Spatie\Permission\Models\Permission;

class GLSDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function viewer(): User
    {
        Permission::findOrCreate('literasi.view', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('literasi.view');

        return $user;
    }

    public function test_dashboard_renders_when_empty(): void
    {
        $this->actingAs($this->viewer())
            ->get(route('gls.dashboard'))
            ->assertOk();
    }

    public function test_member_program_registration_route_requires_literasi_view_authorization(): void
    {
        $route = collect(app(Router::class)->getRoutes()->getRoutes())
            ->first(fn ($route): bool => $route->getName() === 'gls.program.register');

        $this->assertNotNull($route);
        $this->assertContains('menu:literasi.view', $route->gatherMiddleware());
    }
}
