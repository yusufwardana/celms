<?php

use App\Http\Middleware\CheckAdministrasiViewPermission;
use App\Http\Middleware\CheckIfInstalled;
use App\Http\Middleware\CheckMenuPermission;
use App\Http\Middleware\DenyHeadmasterMutations;
use App\Http\Middleware\EnsureMemberAccountActive;
use App\Http\Middleware\InstallerLock;
use App\Http\Middleware\LoadTheme;
use App\Http\Middleware\RedirectIfInstalled;
use App\Http\Middleware\RequirePasswordChange;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule) {
        $schedule->command('gls:finalize-programs')->dailyAt('23:55');
    })
    ->withMiddleware(function (Middleware $middleware) {
        // Percayai reverse proxy (cPanel SSL proxy, Cloudflare, nginx) agar
        // deteksi HTTPS (X-Forwarded-Proto) dan pembuatan URL (route()/url())
        // akurat. Tanpa ini, di belakang proxy Laravel menganggap semua request
        // HTTP, sehingga URL form login & redirect dibuat dengan skema http://
        // padahal browser memakai HTTPS. Kombinasi dengan SESSION_SECURE_COOKIE=true
        // membuat cookie session ditolak browser dan login "hilang" setelah
        // redirect ke /dashboard (Auth::check() false).
        $middleware->trustProxies(at: '*');

        // Gunakan rate limiter Redis hanya jika ekstensi PhpRedis tersedia.
        // Lingkungan XAMPP lokal memakai cache file dan tidak memiliki kelas Redis.
        if (extension_loaded('redis')) {
            $middleware->throttleWithRedis();
        }

        // Global web middleware
        $middleware->web(append: [
            EnsureMemberAccountActive::class,
            RequirePasswordChange::class,
            LoadTheme::class,
            DenyHeadmasterMutations::class,
        ]);

        // Middleware aliases
        $middleware->alias([
            'installed' => CheckIfInstalled::class,
            'not.installed' => RedirectIfInstalled::class,
            'installer.lock' => InstallerLock::class,
            'menu' => CheckMenuPermission::class,
            'administrasi.view' => CheckAdministrasiViewPermission::class,
            'menu.permission' => CheckMenuPermission::class,
            'read-only.headmaster' => DenyHeadmasterMutations::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
