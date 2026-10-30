<?php

namespace Tests\Feature\Authorization;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class MutationRouteMatrixTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_non_exempt_mutation_route_has_auth_and_authorization_middleware(): void
    {
        $exemptNames = [
            'installer.admin.store',
            'installer.app.store',
            'installer.config.store',
            'installer.database.test',
            'installer.process.env',
            'installer.process.key',
            'installer.process.migrate',
            'installer.process.seed',
            'installer.process.symlink',
            'logout',
            'notifications.markAllRead',
            'notifications.read',
            'notifications.destroy',
            // Laravel's local filesystem serving route is registered by the
            // framework provider, not by an application mutation endpoint.
            'storage.local.upload',
        ];

        $mutatingRoutes = collect(app(Router::class)->getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => collect($route->methods())->intersect(['POST', 'PUT', 'PATCH', 'DELETE'])->isNotEmpty())
            ->reject(fn (Route $route): bool => in_array($route->getName(), $exemptNames, true) || $route->uri() === 'login');

        $this->assertNotEmpty($mutatingRoutes);
        $violations = [];
        foreach ($mutatingRoutes as $route) {
            $middleware = $route->gatherMiddleware();

            $hasAuth = in_array('auth', $middleware, true)
                || collect($middleware)->contains(fn (string $item): bool => str_contains($item, 'Authenticate'));
            $hasAuthorization = collect($middleware)->contains(fn (string $item): bool => str_starts_with($item, 'permission:') || str_starts_with($item, 'menu:') || str_starts_with($item, 'can:') || $item === 'read-only.headmaster');

            $isSelfService = in_array($route->getName(), ['profile.update', 'password.update'], true);

            if (! $hasAuth || (! $isSelfService && ! $hasAuthorization)) {
                $violations[] = [
                    'name' => $route->getName(),
                    'uri' => $route->uri(),
                    'action' => $route->getActionName(),
                    'middleware' => $middleware,
                ];
            }
        }

        $this->assertSame([], $violations, json_encode($violations, JSON_PRETTY_PRINT));
    }

    public function test_guests_cannot_update_passwords(): void
    {
        $this->post(route('password.update'), [])->assertRedirect(route('login'));
    }

    public function test_kepala_sekolah_is_denied_on_representative_mutation_endpoints(): void
    {
        $role = Role::create(['name' => 'kepala_sekolah', 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::create(['name' => 'sistem.setting.view', 'guard_name' => 'web']));
        $principal = User::factory()->create();
        $principal->assignRole($role);

        $requests = [
            ['post', route('system.settings.update'), ['group' => 'app', 'settings' => ['nama_aplikasi' => 'blocked']]],
            ['post', route('koleksi.buku.store'), []],
            ['put', route('koleksi.buku.update', 999999), []],
            ['delete', route('koleksi.buku.destroy', 999999), []],
            ['put', route('anggota.update', 999999), []],
            ['post', route('sirkulasi.denda.bayar', 999999), []],
            ['post', route('permohonan.admin.approve', 999999), []],
            ['post', route('sirkulasi.reservasi.fulfill', 999999), []],
            ['post', route('opac.reserve', 999999), []],
        ];

        foreach ($requests as [$method, $uri, $payload]) {
            $response = $this->actingAs($principal)->{$method}($uri, $payload);
            $this->assertContains($response->getStatusCode(), [403, 404]);
        }
    }
}
