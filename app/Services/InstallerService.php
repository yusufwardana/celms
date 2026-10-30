<?php

namespace App\Services;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class InstallerService
{
    /**
     * Check if minimal requirements are met
     */
    public function checkRequirements()
    {
        $requirements = [
            'PHP >= 8.3' => version_compare(PHP_VERSION, '8.3.0', '>='),
            'BCMath' => extension_loaded('bcmath'),
            'Ctype' => extension_loaded('ctype'),
            'Fileinfo' => extension_loaded('fileinfo'),
            'JSON' => extension_loaded('json'),
            'Mbstring' => extension_loaded('mbstring'),
            'OpenSSL' => extension_loaded('openssl'),
            'PDO' => extension_loaded('pdo'),
            'PDO MySQL' => extension_loaded('pdo_mysql'),
            'Tokenizer' => extension_loaded('tokenizer'),
            'XML' => extension_loaded('xml'),
            'ZIP' => extension_loaded('zip'),
            'GD' => extension_loaded('gd'),
            'Intl' => extension_loaded('intl'),
        ];

        // READ-ONLY: jangan generate APP_KEY / menulis .env di sini.
        // APP_KEY dibuat di phase config (processEnv), bukan dari health check.
        return $requirements;
    }

    /**
     * Check directory permissions
     */
    public function checkPermissions()
    {
        return [
            'storage/' => is_writable(storage_path()),
            'bootstrap/cache/' => is_writable(base_path('bootstrap/cache')),
        ];
    }

    /**
     * Test database connection
     */
    public function testDbConnection($host, $port, $database, $username, $password): bool|string
    {
        try {
            if (! is_string($host) || ! preg_match('/^[A-Za-z0-9.-]+$/', $host)
                || ! is_numeric($port) || (int) $port < 1 || (int) $port > 65535
                || ! is_string($database) || ! preg_match('/^[A-Za-z0-9_$-]+$/', $database)
                || ! is_string($username) || $username === '') {
                return 'Format koneksi database tidak valid.';
            }

            $dsn = "mysql:host={$host};port={$port};dbname={$database}";
            new \PDO($dsn, $username, $password, [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_TIMEOUT => 5,
            ]);

            return true;
        } catch (\PDOException $e) {
            Log::warning('Installer: koneksi database gagal.', [
                'host' => is_string($host) ? $host : 'invalid',
                'port' => is_scalar($port) ? (string) $port : 'invalid',
                'database' => is_string($database) ? $database : 'invalid',
                'username_present' => is_string($username) && $username !== '',
                'exception' => get_class($e),
            ]);

            return 'Koneksi database gagal. Periksa host, port, database, username, dan password.';
        }
    }

    /**
     * Execute one installer mutation while holding an atomic filesystem lock.
     * The lock is intentionally request-scoped because PHP shared hosting does
     * not guarantee a persistent worker or Redis service.
     */
    public function withInstallationLock(Closure $callback, ?string $sessionToken = null): mixed
    {
        $lockPath = config('installer.lock_path', storage_path('framework/installer.lock'));
        $handle = @fopen($lockPath, 'c+');

        if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) {
                fclose($handle);
            }

            throw new RuntimeException('Instalasi sedang diproses oleh sesi lain. Silakan coba lagi.');
        }

        try {
            if (File::exists(config('installer.marker_path', storage_path('.installed')))) {
                throw new RuntimeException('Aplikasi sudah terpasang.');
            }

            if ($sessionToken !== null && $sessionToken !== '') {
                $ownerPath = config('installer.owner_path', storage_path('framework/installer.owner'));
                $owner = File::exists($ownerPath) ? json_decode(File::get($ownerPath), true) : null;
                $createdAt = is_array($owner) ? (int) ($owner['created_at'] ?? 0) : 0;
                if (is_array($owner) && time() - $createdAt < 1800 && ($owner['token'] ?? null) !== $sessionToken) {
                    throw new RuntimeException('Instalasi sedang dimiliki sesi lain. Silakan gunakan sesi instalasi yang sama.');
                }

                File::put($ownerPath, json_encode([
                    'token' => $sessionToken,
                    'created_at' => $createdAt > 0 && time() - $createdAt < 1800 ? $createdAt : time(),
                ], JSON_THROW_ON_ERROR));
            }

            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function releaseInstallationOwnership(): void
    {
        File::delete(config('installer.owner_path', storage_path('framework/installer.owner')));
    }

    /**
     * Write/update .env file with the given configuration.
     *
     * Selalu menulis (bukan skip saat .env sudah ada): .env yang ada bisa
     * kosong / belum lengkap (mis. hanya berisi APP_KEY dari bootstrap lama).
     * Key dalam $data di-update, key lain yang sudah ada dipertahankan.
     *
     * Returns status: 'SUCCESS' atau error message.
     */
    public function setEnv($data): array
    {
        $envPath = config('installer.env_path', base_path('.env'));

        // Fresh install: jika .env belum ada, buat dari .env.example
        if (! File::exists($envPath)) {
            // Fallback: If .env doesn't exist, copy from .env.example
            if (! File::exists(base_path('.env.example'))) {
                return [
                    'success' => false,
                    'status' => 'ERROR',
                    'message' => '.env.example not found.',
                ];
            }

            File::copy(base_path('.env.example'), $envPath);
        }

        // Only write non-sensitive config to new .env
        $allowedKeys = [
            'APP_NAME',
            'APP_URL',
            'APP_LOCALE',
            'APP_FALLBACK_LOCALE',
            'APP_TIMEZONE',
            'APP_MAINTENANCE_DRIVER',
            'BCRYPT_ROUNDS',
            'LOG_CHANNEL',
            'LOG_STACK',
            'LOG_LEVEL',
            'DB_CONNECTION',
            'DB_HOST',
            'DB_PORT',
            'DB_DATABASE',
            'DB_USERNAME',
            'DB_PASSWORD',
            'SESSION_DRIVER',
            'SESSION_LIFETIME',
            'SESSION_ENCRYPT',
            'SESSION_COOKIE',
            'SESSION_PATH',
            'SESSION_DOMAIN',
            'SESSION_SECURE_COOKIE',
            'SESSION_HTTP_ONLY',
            'SESSION_SAME_SITE',
            'SESSION_PARTITIONED_COOKIE',
            'CACHE_DRIVER',
            'QUEUE_CONNECTION',
            'MAIL_MAILER',
            'MAIL_HOST',
            'MAIL_PORT',
            'MAIL_USERNAME',
            'MAIL_PASSWORD',
            'MAIL_FROM_ADDRESS',
            'MAIL_FROM_NAME',
        ];

        $envContent = File::get($envPath);

        foreach ($data as $key => $value) {
            // Only write allowed keys
            if (! in_array($key, $allowedKeys)) {
                continue;
            }

            // Properly escape value for .env format:
            //   - Nested quotes: escape " → \"  and  \ → \\ inside double-quoted values
            //   - Quote-wrap when value contains whitespace, #, ", \, or is empty
            //   - Plain values left unquoted (avoids phpdotenv comment-trigger on leading #)
            $needsQuoting = $value === '' || preg_match('/[\s#"\\\\]/', $value);
            if ($needsQuoting) {
                $escaped = '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
            } else {
                $escaped = $value;
            }

            // Replace existing key or append.
            // CRITICAL: use preg_replace_callback to avoid $N backreference
            // interpretation when value contains $ followed by digits.
            if (preg_match("/^{$key}=/m", $envContent)) {
                $envContent = preg_replace_callback(
                    "/^{$key}=.*/m",
                    fn () => $key.'='.$escaped,
                    $envContent,
                );
            } else {
                $envContent .= "\n{$key}={$escaped}";
            }
        }

        try {
            File::put($envPath, $envContent);

            return [
                'success' => true,
                'status' => 'SUCCESS',
                'message' => '✔ .env file generated.',
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'status' => 'ERROR',
                'message' => 'Gagal menulis .env. Periksa permission: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Perbaiki nilai SESSION_SECURE_COOKIE pada .env yang sudah ada
     * (mode upgrade) agar cocok dengan protokol koneksi aktual (HTTPS/HTTP).
     *
     * Hanya key tersebut yang diubah atau disisipkan; konfigurasi lain tidak
     * disentuh. Bila key sudah ada, posisinya dipertahankan.
     *
     * Status: 'UPDATED' (nilai berubah), 'NO_CHANGE' (sudah sesuai),
     * 'SKIPPED' (.env tidak ada), atau 'ERROR'.
     *
     * @param  bool  $isHttps  Apakah browser mengakses via HTTPS
     * @param  string|null  $envPath  Path file .env (default: base_path('.env'))
     */
    public function correctSessionSecureCookie(bool $isHttps, ?string $envPath = null): array
    {
        $envPath ??= config('installer.env_path', base_path('.env'));

        if (! File::exists($envPath)) {
            return [
                'success' => true,
                'status' => 'SKIPPED',
                'message' => 'File .env tidak ditemukan. Jalankan instalasi fresh untuk membuatnya.',
            ];
        }

        $expected = $isHttps ? 'true' : 'false';

        try {
            $envContent = File::get($envPath);

            // Baca nilai lama (jika key sudah ada)
            $oldValue = null;
            if (preg_match('/^SESSION_SECURE_COOKIE=(.*)$/m', $envContent, $matches)) {
                $oldValue = trim($matches[1]);
            }

            if ($oldValue !== null && strtolower($oldValue) === $expected) {
                return [
                    'success' => true,
                    'status' => 'NO_CHANGE',
                    'message' => '✔ SESSION_SECURE_COOKIE sudah sesuai ('.$expected.').',
                ];
            }

            // Ganti di posisi semula, atau sisipkan di akhir bila belum ada
            if ($oldValue !== null) {
                $newContent = preg_replace(
                    '/^SESSION_SECURE_COOKIE=.*$/m',
                    'SESSION_SECURE_COOKIE='.$expected,
                    $envContent
                );
            } else {
                $newContent = rtrim($envContent).PHP_EOL.'SESSION_SECURE_COOKIE='.$expected.PHP_EOL;
            }

            File::put($envPath, $newContent);

            return [
                'success' => true,
                'status' => 'UPDATED',
                'message' => '✔ SESSION_SECURE_COOKIE dikoreksi menjadi '.$expected
                    .' sesuai protokol '.($isHttps ? 'HTTPS' : 'HTTP').' yang terdeteksi.',
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'status' => 'ERROR',
                'message' => 'Gagal memperbaiki .env: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Deteksi apakah browser benar-benar mengakses aplikasi lewat HTTPS.
     *
     * Tidak bergantung pada skema APP_URL, melainkan pada protokol koneksi
     * aktual termasuk header proxy (X-Forwarded-*) yang dipasang oleh
     * cPanel/Cloudflare/nginx di depan aplikasi.
     */
    public function isHttpsRequest(Request $request): bool
    {
        // Deteksi utama - sudah memperhitungkan TrustProxies (X-Forwarded-Proto)
        if ($request->isSecure()) {
            return true;
        }

        // Fallback: baca header proxy langsung bila TrustProxies belum aktif
        if (strtolower((string) $request->header('X-Forwarded-Proto')) === 'https') {
            return true;
        }
        if (strtolower((string) $request->header('X-Forwarded-Ssl')) === 'on') {
            return true;
        }

        // Fallback: server variables (Apache mod_ssl, IIS)
        $https = $request->server('HTTPS');
        if ($https !== null && $https !== '' && strtolower((string) $https) !== 'off') {
            return true;
        }
        if ((int) $request->server('SERVER_PORT') === 443) {
            return true;
        }

        return false;
    }

    /**
     * Koreksi SESSION_SECURE_COOKIE pada .env yang sudah ada (mode upgrade)
     * berdasarkan protokol koneksi request aktual, lalu bersihkan config cache
     * agar perubahan langsung terbaca. Gabungan dari isHttpsRequest() +
     * correctSessionSecureCookie() + config:clear.
     */
    public function correctSessionCookieForRequest(Request $request): array
    {
        if (! File::exists(base_path('.env'))) {
            return [
                'success' => true,
                'status' => 'SKIPPED',
                'message' => 'File .env tidak ditemukan. Jalankan instalasi fresh untuk membuatnya.',
            ];
        }

        $result = $this->correctSessionSecureCookie($this->isHttpsRequest($request));

        // Bersihkan config cache (jika ada) agar nilai .env benar-benar yang
        // dipakai pada request berikutnya - termasuk saat nilai sudah sesuai,
        // karena cache bisa saja menyimpan nilai lama yang berbeda.
        try {
            Artisan::call('config:clear');
        } catch (\Exception $e) {
            Log::warning('Gagal menjalankan config:clear: '.$e->getMessage());
        }

        return $result;
    }

    /**
     * Generate APP_KEY - ONLY if not exists
     * Returns status: 'SUCCESS', 'SKIPPED', or error message
     */
    public function generateKey(): array
    {
        // RULE 3: Skip if APP_KEY already exists
        if (env('APP_KEY')) {
            return [
                'success' => true,
                'status' => 'SKIPPED',
                'message' => '✔ APP_KEY already exists.',
            ];
        }

        // Persist bootstrap key (dibuat AppServiceProvider saat boot tanpa
        // APP_KEY) ke .env. Memakai key yang SAMA sangat penting: kalau
        // diganti key baru di tengah wizard, session cookie yang sudah
        // ter-enkripsi dengan key lama tidak bisa didekripsi lagi dan session
        // (db_host, app_name, dll.) hilang di langkah berikutnya.
        $bootstrapKey = config('app.key');
        if (! empty($bootstrapKey)) {
            $result = $this->persistBootstrapKey($bootstrapKey);
            if ($result['success']) {
                return $result;
            }
            // Gagal menulis (mis. .env belum ada) -> fall through ke
            // artisan key:generate sebagai cadangan.
        }

        try {
            Artisan::call('key:generate', ['--force' => true]);

            return [
                'success' => true,
                'status' => 'SUCCESS',
                'message' => '✔ APP_KEY generated.',
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'status' => 'ERROR',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Tulis APP_KEY (biasanya bootstrap key dari AppServiceProvider) ke file
     * .env: ganti baris APP_KEY yang ada, atau sisipkan di akhir bila belum ada.
     *
     * @param  string  $key  Key lengkap, format Laravel (base64:...)
     * @param  string|null  $envPath  Path file .env (default: base_path('.env'))
     */
    public function persistBootstrapKey(string $key, ?string $envPath = null): array
    {
        $envPath ??= config('installer.env_path', base_path('.env'));

        try {
            if (! File::exists($envPath)) {
                return [
                    'success' => false,
                    'status' => 'ERROR',
                    'message' => 'File .env tidak ditemukan.',
                ];
            }

            $envContent = File::get($envPath);

            if (preg_match('/^APP_KEY=.*$/m', $envContent)) {
                $envContent = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$key, $envContent);
            } else {
                $envContent = rtrim($envContent).PHP_EOL.'APP_KEY='.$key.PHP_EOL;
            }

            File::put($envPath, $envContent);

            return [
                'success' => true,
                'status' => 'SUCCESS',
                'message' => '✔ APP_KEY generated.',
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'status' => 'ERROR',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Create storage symlink - ONLY if not exists
     * Returns status: 'SUCCESS', 'SKIPPED', or error message
     */
    public function createSymlink(): array
    {
        $target = config('installer.storage_target_path', storage_path('app/public'));
        $link = config('installer.storage_link_path', public_path('storage'));

        // RULE 6: Skip if symlink already exists
        if (is_dir($link) && is_readable($link)) {
            return [
                'success' => true,
                'status' => 'SKIPPED',
                'message' => '✔ Storage symlink already exists.',
            ];
        }

        try {
            $result = $this->createSymlinkDirect($target, $link);

            if ($result && is_dir($link) && is_readable($link)) {
                return [
                    'success' => true,
                    'status' => 'SUCCESS',
                    'message' => '✔ Storage symlink created.',
                ];
            }

            return [
                'success' => false,
                'status' => 'ERROR',
                'message' => 'Gagal membuat symlink. Buat manual di cPanel.',
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'status' => 'ERROR',
                'message' => 'Error: '.$e->getMessage(),
            ];
        }
    }

    /**
     * Create symlink with fallback methods
     */
    private function createSymlinkDirect($target, $link): bool
    {
        // On Windows, use mklink /J (no admin required)
        if (PHP_OS_FAMILY === 'Windows') {
            try {
                $quoteForCmd = static fn (string $path): string => '"'.str_replace('"', '""', $path).'"';
                exec('cmd.exe /c mklink /J '.$quoteForCmd($link).' '.$quoteForCmd($target), $output, $returnVar);

                if ($returnVar === 0 && is_dir($link) && is_readable($link)) {
                    return true;
                }
            } catch (\Exception $e) {
                // Continue to final fallback
            }
        } else {
            // Try standard symlink (Linux, macOS)
            try {
                if (symlink($target, $link)) {
                    return true;
                }
            } catch (\Exception $e) {
                // Continue to fallback
            }
        }

        // Final fallback: copy directory structure
        try {
            File::makeDirectory($link, 0755, true);
            $files = File::allFiles($target);
            foreach ($files as $file) {
                $relativePath = str_replace($target, '', $file->getPathname());
                $dest = $link.$relativePath;
                if ($file->isDir()) {
                    File::makeDirectory($dest, 0755, true);
                } else {
                    File::copy($file->getPathname(), $dest);
                }
            }

            return is_dir($link) && is_readable($link);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Run migrations - ONLY if not already run
     * Returns status: 'SUCCESS', 'SKIPPED', or error message
     */
    public function runMigrations(array $dbConfig = []): array
    {
        try {
            // Satu koneksi: installer selalu memakai 'mysql' sebagai default.
            // Tanpa ini, Artisan::call('migrate') memakai koneksi default yang
            // bisa berbeda (dulu SQLite) sehingga migrasi jalan ke DB salah.
            config(['database.default' => 'mysql']);

            // If custom DB config provided, set it temporarily
            if (! empty($dbConfig)) {
                config(['database.connections.mysql' => $dbConfig]);
            }

            // Purge and reconnect to ensure we use the new configuration
            DB::purge('mysql');
            DB::reconnect('mysql');

            // Test connection first
            try {
                DB::connection('mysql')->getPdo();
            } catch (\PDOException $e) {
                $errorMsg = $e->getMessage();
                // case-insensitive: pesan MySQL memakai huruf kecil
                // "using password: NO".
                $errorMsg = preg_replace('/Using password: (YES|NO)/i', '', $errorMsg);

                return [
                    'success' => false,
                    'status' => 'ERROR',
                    'message' => 'Gagal terhubung ke database: '.$errorMsg,
                ];
            }

            // Run migrations
            Artisan::call('migrate', ['--force' => true]);
            $output = Artisan::output();

            if (str_contains($output, 'ERROR') || str_contains($output, 'PDOException')) {
                return [
                    'success' => false,
                    'status' => 'ERROR',
                    'message' => 'Migration failed: '.$output,
                ];
            }

            return [
                'success' => true,
                'status' => 'SUCCESS',
                'message' => '✔ Database migrated successfully.',
            ];
        } catch (\Exception $e) {
            $errorMsg = $e->getMessage();
            $errorMsg = preg_replace('/Using password: (YES|NO)/', '', $errorMsg);

            return [
                'success' => false,
                'status' => 'ERROR',
                'message' => $errorMsg,
            ];
        }
    }

    /**
     * Run seeders - ONLY if not already run
     * Returns status: 'SUCCESS', 'SKIPPED', or error message
     */
    public function runSeeders(): array
    {
        try {
            // Check if super_admin user already exists — koneksi eksplisit
            // 'mysql' agar konsisten dengan migrasi & finish (bukan default).
            $superAdminExists = DB::connection('mysql')->table('users')
                ->join('model_has_roles', 'users.id', '=', 'model_has_roles.model_id')
                ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
                ->where('roles.name', 'super_admin')
                ->exists();

            if ($superAdminExists) {
                return [
                    'success' => true,
                    'status' => 'SKIPPED',
                    'message' => '✔ Database already seeded.',
                ];
            }

            config(['installer.skip_demo_data' => true]);
            Artisan::call('db:seed', ['--force' => true]);

            return [
                'success' => true,
                'status' => 'SUCCESS',
                'message' => '✔ Database seeded successfully.',
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'status' => 'ERROR',
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Production health check
     */
    public function healthCheck(): array
    {
        $checks = [];

        // 1. .env exists and has APP_KEY
        $checks['env_file'] = [
            'label' => '.env file exists',
            'ok' => File::exists(base_path('.env')),
        ];

        $checks['app_key'] = [
            'label' => 'APP_KEY is set',
            'ok' => ! empty(config('app.key')),
        ];

        // 2. Database connection — koneksi eksplisit 'mysql' (konsisten dengan
        // migrasi). Read-only: hanya test koneksi, tidak menulis apa pun.
        try {
            DB::connection('mysql')->getPdo();
            $checks['database'] = ['label' => 'Database connection', 'ok' => true];
        } catch (\Exception $e) {
            $checks['database'] = ['label' => 'Database connection', 'ok' => false, 'error' => $e->getMessage()];
        }

        // 3. Storage directories writable
        $storageDirs = [
            'storage/app' => storage_path('app'),
            'storage/framework' => storage_path('framework'),
            'storage/logs' => storage_path('logs'),
            'bootstrap/cache' => base_path('bootstrap/cache'),
        ];

        foreach ($storageDirs as $name => $path) {
            $checks['writable_'.str_replace('/', '_', $name)] = [
                'label' => "$name writable",
                'ok' => is_dir($path) && is_writable($path),
            ];
        }

        // 4. Storage link
        $checks['storage_link'] = [
            'label' => 'public/storage symlink',
            // Windows junction (mklink /J) TIDAK terdeteksi sebagai symlink
            // oleh is_link(), meskipun berfungsi untuk menyajikan file.
            // file_exists() + is_readable() adalah pengecekan seragam untuk:
            // symlink asli (Linux), junction (Windows), dan folder hasil copy
            // fallback (cPanel di mana symlink() ditolak). Konsisten dengan
            // validasi finish() - satu definisi "storage siap".
            'ok' => file_exists(public_path('storage')) && is_readable(public_path('storage')),
        ];

        // 6. installed marker — SATU canonical: storage/.installed.
        // MARKER ADA = INSTALLED, MARKER TIDAK ADA = NOT INSTALLED.
        $checks['installed'] = [
            'label' => 'Application installed',
            'ok' => File::exists(config('installer.marker_path', storage_path('.installed'))),
        ];

        // Overall status
        $allOk = collect($checks)->every(fn ($c) => $c['ok']);

        return [
            'status' => $allOk ? 'healthy' : 'unhealthy',
            'checks' => $checks,
        ];
    }
}
