<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LandingContentController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

require __DIR__.'/installer.php';

// Protected routes - require installation marker
Route::middleware('installed')->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Landing Page (Publik)
    |--------------------------------------------------------------------------
    | Dapat diakses oleh semua pengunjung: Guest, Siswa, Guru, Pustakawan,
    | Kepala Perpustakaan, Kepala Sekolah, dan Super Admin. Tidak menggunakan
    | middleware `guest` dan tidak melakukan redirect otomatis ke dashboard.
    */
    Route::get('/', LandingController::class)->name('landing');
    Route::get('/kontak', fn () => redirect()->to(route('landing').'#kontak'))->name('kontak');
    Route::get('/home', LandingController::class)->name('home');
    Route::get('/beranda', LandingController::class)->name('beranda');
    Route::view('/offline', 'offline')->name('offline');
    Route::get('/manifest.webmanifest', function () {
        return response(file_get_contents(public_path('manifest.webmanifest')), 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'no-cache',
        ]);
    })->name('manifest');
    Route::get('/service-worker.js', function () {
        return response(file_get_contents(public_path('service-worker.js')), 200, [
            'Content-Type' => 'application/javascript',
            'Service-Worker-Allowed' => '/',
            'Cache-Control' => 'no-cache',
        ]);
    })->name('service-worker');
    Route::get('/celms-icon-{size}.png', function (string $size) {
        abort_unless(in_array($size, ['192', '512'], true), 404);

        return response()->file(public_path('celms-icon-'.$size.'.png'), [
            'Content-Type' => 'image/png',
        ]);
    })->name('pwa.icon');

    // Serve public images directly from storage, including deployments without a working symlink.
    Route::get('/media/{path}', function (string $path) {
        if (str_contains($path, '..') || str_contains($path, '\\') || str_starts_with($path, '/')) {
            abort(404);
        }

        if (! preg_match('/\.(svg|png|jpe?g|webp|gif)$/i', $path)) {
            abort(404);
        }

        $disk = Storage::disk('public');
        $root = realpath($disk->path(''));
        $resolved = realpath($disk->path($path));

        if ($root === false || $resolved === false || ! is_file($resolved)) {
            abort(404);
        }

        $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        if (! str_starts_with($resolved, $rootPrefix)) {
            abort(404);
        }

        return response()->file($resolved);
    })->where('path', '.*')->name('media.public');

    // Halaman publik detail berita
    Route::get('/berita/{slug}', [LandingContentController::class, 'showNews'])->name('berita.show');
    Route::get('/konten/{content}/lampiran', [LandingContentController::class, 'downloadAttachment'])->name('landing.attachment');

    // Route untuk serve logo dari storage/app/public/logo atau public/assets/logo
    // Hardening: tolak path traversal, absolute path, dan ekstensi di luar whitelist.
    Route::get('/logo/{filename}', function ($filename) {
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*\.(svg|png|jpe?g|webp|ico)$/', $filename)) {
            abort(404);
        }

        $allowedDirs = [
            storage_path('app/public/logo/'),
            storage_path('app/public/theme/logo/'),
            public_path('assets/logo/'),
        ];

        foreach ($allowedDirs as $dir) {
            $path = $dir.$filename;
            // Realpath memastikan hasil akhir benar-benar berada di dalam direktori izin.
            $resolved = realpath($path);
            if ($resolved !== false && str_starts_with($resolved, realpath($dir) ?: $dir) && is_file($resolved)) {
                return response()->file($resolved);
            }
        }

        abort(404);
    })->where('filename', '[A-Za-z0-9][A-Za-z0-9._-]*')->name('logo');

    /*
    |--------------------------------------------------------------------------
    | Autentikasi
    |--------------------------------------------------------------------------
    */
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
        Route::post('/login', [AuthController::class, 'login']);
    });
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout')
        ->middleware('auth');
    Route::middleware('auth')->group(function () {
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::get('/password/change', [AuthController::class, 'showPasswordChange'])->name('password.change');
        Route::post('/password/change', [AuthController::class, 'updatePassword'])->name('password.update');
    });

    /*
    |--------------------------------------------------------------------------
    | Dashboard (Terlindungi)
    |--------------------------------------------------------------------------
    | Hanya user yang sudah login yang dapat mengakses dashboard. Landing page
    | tetap dapat dibuka kembali tanpa dipaksa kembali ke dashboard.
    */
    Route::middleware(['auth', 'permission:dashboard.view'])->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('/dashboard/chart-data', [DashboardController::class, 'chartData'])->name('dashboard.chart-data');
    });

    // Modul Rute Lainnya
    foreach (glob(__DIR__.'/modules/*.php') as $filename) {
        require $filename;
    }
});
