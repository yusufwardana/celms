<?php

namespace App\Providers;

use App\Models\Buku;
use App\Models\Eksemplar;
use App\Models\Inventaris;
use App\Models\Kategori;
use App\Models\Menu;
use App\Models\Penerbit;
use App\Models\Penulis;
use App\Models\RakLokasi;
use App\Models\ThemeSetting;
use App\Models\User;
use App\Policies\BukuPolicy;
use App\Policies\EksemplarPolicy;
use App\Policies\InventarisPolicy;
use App\Policies\KategoriPolicy;
use App\Policies\MenuPermissionPolicy;
use App\Policies\PenerbitPolicy;
use App\Policies\PenulisPolicy;
use App\Policies\RakLokasiPolicy;
use App\Policies\RolePolicy;
use App\Policies\ThemePolicy;
use App\Policies\UserPolicy;
use App\Services\SystemUpdateService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->ensureBootstrapAppKey();
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->ensureSqliteBootstrapFile();
        config(['version.app' => app(SystemUpdateService::class)->currentVersion()]);

        Paginator::useBootstrapFive();

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->ip());
        });

        // Registrasi Policy modul Theme Manager
        Gate::policy(ThemeSetting::class, ThemePolicy::class);

        // Registrasi Policy modul Pengaturan Hak Akses Menu (RBAC)
        Gate::policy(Menu::class, MenuPermissionPolicy::class);

        // Registrasi Policy master data koleksi
        Gate::policy(Kategori::class, KategoriPolicy::class);
        Gate::policy(RakLokasi::class, RakLokasiPolicy::class);
        Gate::policy(Penulis::class, PenulisPolicy::class);
        Gate::policy(Penerbit::class, PenerbitPolicy::class);
        Gate::policy(Inventaris::class, InventarisPolicy::class);
        Gate::policy(Eksemplar::class, EksemplarPolicy::class);
        Gate::policy(Buku::class, BukuPolicy::class);

        // Registrasi Policy RBAC (BUG-802) — defense-in-depth
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);

        // Super Admin secara implisit mendapat seluruh akses (Gate interception)
        Gate::before(function ($user, $ability) {
            return $user->hasRole('super_admin') ? true : null;
        });

        // Contoh Custom Gate lainnya
        Gate::define('waive-denda', function ($user) {
            return $user->hasAnyRole(['super_admin', 'kepala_perpustakaan']);
        });

        Gate::define('akses-laporan-akreditasi', function ($user) {
            return $user->hasAnyRole(['super_admin', 'kepala_sekolah', 'kepala_perpustakaan']);
        });
    }

    /**
     * Bootstrap fallback APP_KEY.
     *
     * Pada fresh install dari ZIP, .env belum ada sehingga APP_KEY kosong.
     * Tanpa APP_KEY, EncryptionServiceProvider melempar MissingAppKeyException
     * dan aplikasi 500 SEBELUM wizard installer sempat dijalankan
     * (chicken-and-egg yang sama seperti SQLite bootstrap).
     *
     * Solusi: generate key base64:... acak, simpan DI LUAR .env (di
     * storage/framework/app.key - area writable yang dijamin preflight), lalu
     * injeksi ke config('app.key'). Key ini PERSISTEN antar request sehingga
     * session cookie wizard tetap valid dari langkah ke langkah. Setelah
     * installer selesai, .env berisi APP_KEY asli yang otomatis menang
     * (config('app.key') tidak kosong lagi -> fallback tidak aktif).
     *
     * @param  string|null  $keyFile  Path file key (injectable untuk test)
     */
    public function ensureBootstrapAppKey(?string $keyFile = null): void
    {
        if (! empty(config('app.key'))) {
            return;
        }

        $keyFile ??= storage_path('framework/app.key');

        try {
            $key = null;

            if (is_file($keyFile)) {
                $existing = trim((string) file_get_contents($keyFile));
                // Hanya pakai ulang key yang formatnya valid (base64:...).
                if (preg_match('/^base64:[A-Za-z0-9+\/=]+$/', $existing)) {
                    $key = $existing;
                }
            }

            if ($key === null) {
                $key = 'base64:'.base64_encode(random_bytes(32));
                @file_put_contents($keyFile, $key);
            }

            config(['app.key' => $key]);
        } catch (\Throwable $e) {
            // Best effort: kalau gagal menulis (permission), biarkan Laravel
            // menangani MissingAppKeyException seperti biasanya.
        }
    }

    /**
     * Bootstrap fallback SQLite.
     *
     * Bila koneksi default masih "sqlite" (konfigurasi MySQL dari wizard
     * installer belum ditulis ke .env), pastikan file database/database.sqlite
     * ada. File ini KOSONG dan hanya berfungsi sebagai fallback agar Laravel
     * bisa boot sebelum installer selesai. Database asli aplikasi adalah MySQL
     * (cPanel), bukan SQLite.
     */
    public function ensureSqliteBootstrapFile(): void
    {
        $defaultConnection = config('database.default');
        if ($defaultConnection !== 'sqlite') {
            return;
        }

        $sqlitePath = config('database.connections.sqlite.database');
        if (is_string($sqlitePath) && $sqlitePath !== ':memory:' && ! file_exists($sqlitePath)) {
            @touch($sqlitePath);
        }
    }
}
