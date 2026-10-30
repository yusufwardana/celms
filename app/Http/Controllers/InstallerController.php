<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use App\Services\InstallerService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

class InstallerController extends Controller
{
    protected $installerService;

    public function __construct(InstallerService $installerService)
    {
        $this->installerService = $installerService;
    }

    public function index()
    {
        // Mode upgrade: begitu /install dibuka pada aplikasi yang sudah
        // ter-install, koreksi SESSION_SECURE_COOKIE dilakukan otomatis agar
        // cocok dengan protokol koneksi aktual - tanpa perlu mengikuti wizard
        // sampai halaman proses.
        // Marker SATU canonical: storage/.installed.
        if (File::exists(config('installer.marker_path', storage_path('.installed')))) {
            $result = $this->installerService->correctSessionCookieForRequest(request());

            if (($result['status'] ?? null) === 'UPDATED') {
                session()->flash('installer_notice', [
                    'type' => 'success',
                    'message' => $result['message'] ?? 'Konfigurasi session cookie diperbaiki.',
                ]);
            } elseif (($result['status'] ?? null) === 'ERROR') {
                session()->flash('installer_notice', [
                    'type' => 'danger',
                    'message' => $result['message'] ?? 'Gagal memperbaiki konfigurasi session cookie.',
                ]);
            }
        }

        return view('installer.welcome');
    }

    public function requirements()
    {
        $requirements = $this->installerService->checkRequirements();
        $allPassed = ! in_array(false, $requirements, true);

        return view('installer.requirements', compact('requirements', 'allPassed'));
    }

    public function permissions()
    {
        $permissions = $this->installerService->checkPermissions();
        $allPassed = ! in_array(false, $permissions, true);

        return view('installer.permissions', compact('permissions', 'allPassed'));
    }

    public function database()
    {
        return view('installer.database');
    }

    public function databaseTest(Request $request)
    {
        $result = $this->installerService->testDbConnection(
            $request->db_host,
            $request->db_port,
            $request->db_name,
            $request->db_user,
            $request->db_password ?? ''
        );

        if ($result === true) {
            session([
                'db_host' => $request->db_host,
                'db_port' => $request->db_port,
                'db_name' => $request->db_name,
                'db_user' => $request->db_user,
                'db_password' => $request->db_password ?? '',
            ]);

            return response()->json(['success' => true]);
        }

        return response()->json([
            'success' => false,
            'message' => is_string($result) ? $result : 'Koneksi database gagal.',
        ], 422);
    }

    public function appConfig()
    {
        return view('installer.app');
    }

    public function appConfigStore(Request $request)
    {
        $request->validate([
            'app_name' => 'required|string',
            'app_url' => 'required|url',
        ]);

        session([
            'app_name' => $request->app_name,
            'app_url' => $request->app_url,
        ]);

        return redirect()->route('installer.process');
    }

    public function process()
    {
        if (! session('app_name') || ! session('app_url')) {
            return redirect()->route('installer.app');
        }

        return view('installer.process');
    }

    // --- AJAX Processing Routes ---

    public function processEnv()
    {
        return response()->json($this->processEnvUnlocked());
    }

    private function processEnvUnlocked(): array
    {
        // Mode upgrade (aplikasi SUDAH terinstall, ditandai storage/.installed):
        // jangan tulis ulang .env, cukup koreksi SESSION_SECURE_COOKIE sesuai
        // protokol koneksi aktual - memperbaiki bug "login hilang setelah
        // redirect" tanpa perlu re-install.
        if (File::exists(config('installer.marker_path', storage_path('.installed')))) {
            return $this->installerService->correctSessionCookieForRequest(request());
        }

        // Fresh install: tanpa kredensial DB yang tersimpan (langkah
        // "Database" belum dilalui dengan tes sukses), jangan menulis .env
        // dengan nilai default - suruh user kembali ke langkah Database dulu.
        if (empty(session('db_name'))) {
            return [
                'success' => false,
                'status' => 'ERROR',
                'message' => 'Konfigurasi database belum lengkap. Kembali ke langkah "Database" dan tes koneksi sampai sukses.',
            ];
        }

        $appUrl = session('app_url', url('/'));

        // Deteksi HTTPS dari koneksi browser yang SEBENARNYA dipakai, bukan dari
        // skema APP_URL yang diketik user. Skema APP_URL tidak selalu sama dengan
        // protokol koneksi aktual (mis. di belakang reverse proxy cPanel,
        // Cloudflare, atau nginx). Jika salah, cookie session ber-flag Secure
        // akan ditolak browser dan login gagal setelah redirect ke /dashboard.
        $isHttps = $this->installerService->isHttpsRequest(request());

        $data = [
            'APP_NAME' => session('app_name', 'SMANGUNLIB'),
            'APP_URL' => $appUrl,
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => session('db_host', '127.0.0.1'),
            'DB_PORT' => session('db_port', '3306'),
            'DB_DATABASE' => session('db_name', 'laravel'),
            'DB_USERNAME' => session('db_user', 'root'),
            'DB_PASSWORD' => session('db_password', ''),
            'CACHE_DRIVER' => 'file',
            'SESSION_DRIVER' => 'file',
            'SESSION_LIFETIME' => '120',
            'SESSION_ENCRYPT' => 'false',
            // Nama cookie session dipin (nilai default config/session.php)
            // supaya TIDAK berubah saat APP_NAME ditulis ke .env di tengah
            // wizard - kalau berubah, session hilang dan data wizard lenyap.
            'SESSION_COOKIE' => 'smangunlib-session',
            'SESSION_PATH' => '/',
            'SESSION_DOMAIN' => 'null',
            'SESSION_SECURE_COOKIE' => $isHttps ? 'true' : 'false',
            'SESSION_HTTP_ONLY' => 'true',
            'SESSION_SAME_SITE' => 'lax',
            'SESSION_PARTITIONED_COOKIE' => 'false',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'smtp',
        ];

        $result = $this->installerService->setEnv($data);

        if (! ($result['success'] ?? false)) {
            return $result;
        }

        // .env BERUBAH -> segarkan konfigurasi Laravel SEKARANG, bukan
        // menunggu request berikutnya. Tanpa config:clear, Laravel masih
        // memakai nilai DB lama (dari cache boot) sehingga migrasi menyambung
        // ke database yang salah - inilah sumber loop ".env error".
        try {
            Artisan::call('config:clear');
        } catch (\Throwable $e) {
            Log::error('Installer: config:clear gagal setelah .env ditulis.', ['exception' => get_class($e)]);

            return [
                'success' => false,
                'status' => 'ERROR',
                'message' => 'Gagal membersihkan cache konfigurasi setelah .env ditulis.',
            ];
        }

        try {
            Artisan::call('cache:clear');
        } catch (\Throwable $e) {
            Log::warning('Installer: cache:clear gagal (non-blokir).', ['exception' => get_class($e)]);
        }

        // Muat nilai baru ke koneksi 'mysql' untuk request ini, purge &
        // reconnect, lalu UJI koneksi SEBELUM migrasi. Jika gagal -> STOP,
        // migrasi tidak dijalankan, marker tidak dibuat.
        try {
            config(['database.default' => 'mysql']);
            config(['database.connections.mysql' => [
                'driver' => 'mysql',
                'host' => $data['DB_HOST'],
                'port' => $data['DB_PORT'],
                'database' => $data['DB_DATABASE'],
                'username' => $data['DB_USERNAME'],
                'password' => $data['DB_PASSWORD'],
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'strict' => true,
                'engine' => null,
            ]]);

            DB::purge('mysql');
            DB::reconnect('mysql');
            DB::connection('mysql')->getPdo();
        } catch (\Throwable $e) {
            Log::error('Installer: koneksi database gagal setelah .env ditulis.', ['exception' => get_class($e)]);

            return [
                'success' => false,
                'status' => 'ERROR',
                'message' => 'Koneksi database gagal setelah konfigurasi diterapkan.',
            ];
        }

        session(['installer.env' => true]);

        return [
            'success' => true,
            'status' => 'SUCCESS',
            'message' => '✔ Environment configuration diterapkan dan koneksi database terverifikasi.',
        ];
    }

    public function processKey()
    {
        if (! session('installer.env')) {
            return response()->json($this->installerStepError('Environment configuration belum berhasil.'));
        }

        $result = $this->installerService->generateKey();

        if ($result['success'] ?? false) {
            session(['installer.key' => true]);
        }

        return $result;
    }

    public function processSymlink()
    {
        if (! session('installer.key')) {
            return response()->json($this->installerStepError('APP_KEY belum berhasil dibuat.'));
        }

        $result = $this->installerService->createSymlink();

        if ($result['success'] ?? false) {
            session(['installer.symlink' => true]);
        }

        return response()->json($result);
    }

    public function processMigrate()
    {
        if (! session('installer.symlink')) {
            return response()->json($this->installerStepError('Storage link belum berhasil dibuat.'));
        }

        // Sumber kredensial utama: session - satu-satunya tempat yang berisi
        // nilai hasil TES KONEKSI SUKSES (databaseTest()). .env hanya fallback;
        // memakai env() sebagai sumber utama berbahaya karena di beberapa
        // environment (mis. saat test, atau template) env DB bisa berisi nilai
        // default/placeholder yang bukan berasal dari wizard.
        $dbConfig = [
            'driver' => 'mysql',
            'host' => session('db_host', env('DB_HOST', '127.0.0.1')),
            'port' => session('db_port', env('DB_PORT', '3306')),
            'database' => session('db_name', env('DB_DATABASE', 'laravel')),
            'username' => session('db_user', env('DB_USERNAME', 'root')),
            'password' => session('db_password', env('DB_PASSWORD', '')),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'strict' => true,
            'engine' => null,
        ];

        // Validasi: user dianggap sudah mengkonfigurasi database HANYA bila
        // lulus langkah "Database" (databaseTest() menyimpan kredensial ke
        // session SETELAH koneksi berhasil). Tanpa itu, jangan lanjut - nilai
        // di .env bisa jadi default template (root/laravel) yang membuat
        // migrasi gagal dengan error cryptic "Access denied for user
        // 'root'@'localhost' (using password: NO)".
        if (empty(session('db_name'))) {
            return response()->json([
                'success' => false,
                'status' => 'ERROR',
                'message' => 'Kredensial database belum terkonfigurasi. Kembali ke langkah "Database", isi kredensial MySQL cPanel Anda (bukan root), dan tes koneksi sampai sukses.',
            ]);
        }

        $result = $this->installerService->runMigrations($dbConfig);

        if ($result['success'] ?? false) {
            session(['installer.migrate' => true]);
        }

        return response()->json($result);
    }

    public function processSeed()
    {
        if (! session('installer.migrate')) {
            return response()->json($this->installerStepError('Migration belum berhasil dijalankan.'));
        }

        $result = $this->installerService->runSeeders();

        if ($result['success'] ?? false) {
            session(['installer.seed' => true]);
        }

        return response()->json($result);
    }

    // --- End AJAX ---

    public function admin()
    {
        if (! session('installer.seed')) {
            return redirect()->route('installer.process')->with('error', 'Jalankan proses instalasi sampai seeding berhasil terlebih dahulu.');
        }

        return view('installer.admin');
    }

    public function adminStore(Request $request)
    {
        // Guard: akun admin baru boleh dibuat setelah migration & seeder jalan.
        // Tanpa guard ini, fresh install yang belum migrasi akan 500 saat
        // tabel users/roles belum ada.
        if (! session('installer.seed') || ! $this->installerTableReady('users') || ! $this->installerTableReady('roles')) {
            return back()->withErrors([
                'error' => 'Tabel users/roles belum tersedia. Jalankan migrasi & seeding terlebih dahulu.',
            ])->withInput();
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8|confirmed',
        ]);

        try {
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
            ]);

            $user->assignRole(Role::findByName('super_admin', 'web'));

            // Simpan hanya email, TIDAK menyimpan password di session
            session(['admin_email' => $user->email, 'installer.admin' => true]);

            return redirect()->route('installer.config');
        } catch (\Throwable $e) {
            Log::error('Installer: pembuatan super admin gagal - '.$e->getMessage());

            return back()->withErrors(['error' => 'Akun super admin gagal dibuat. Periksa data dan coba lagi.'])->withInput();
        }
    }

    public function initialConfig()
    {
        if (! session('installer.admin')) {
            return redirect()->route('installer.admin');
        }

        return view('installer.config');
    }

    public function initialConfigStore(Request $request)
    {
        // Guard: Setting::set membutuhkan tabel settings; fresh install yang
        // belum migrasi akan 500 tanpa guard ini.
        if (! session('installer.admin') || ! $this->installerTableReady('settings')) {
            return back()->withErrors([
                'error' => 'Tabel settings belum tersedia. Jalankan migrasi terlebih dahulu.',
            ])->withInput();
        }

        $request->validate([
            'tahun_ajaran' => 'required|string',
            'semester' => 'required|in:ganjil,genap',
            'timezone' => 'required|timezone',
            'locale' => 'required|string|max:10',
            'denda_per_hari' => 'required|integer|min:0',
            'lama_pinjam_default' => 'required|integer|min:1',
            'maksimal_pinjam' => 'required|integer|min:1',
        ]);

        Setting::set('tahun_ajaran', $request->tahun_ajaran);
        Setting::set('semester', $request->semester);
        Setting::set('timezone', $request->timezone);
        Setting::set('locale', $request->locale);
        Setting::set('denda_per_hari', $request->denda_per_hari, 'integer');
        Setting::set('lama_pinjam_default', $request->lama_pinjam_default, 'integer');
        Setting::set('maksimal_pinjam', $request->maksimal_pinjam, 'integer');

        session(['installer.config' => true]);

        return redirect()->route('installer.finish');
    }

    /**
     * Guard aman: cek keberadaan tabel tanpa melempar 500 saat koneksi
     * mysql belum dikonfigurasi/tersambung (state fresh pre-migration).
     * Koneksi gagal / tabel belum ada = "belum siap" -> pernah dianggap
     * error berantai saat adminStore dipanggil sebelum migrasi.
     */
    protected function installerTableReady(string $table): bool
    {
        try {
            return Schema::connection('mysql')->hasTable($table);
        } catch (\Throwable $e) {
            Log::warning('Installer: guard tabel tidak dapat diverifikasi (belum siap) - '.$e->getMessage());

            return false;
        }
    }

    public function finish()
    {
        if (! session('installer.config')) {
            return redirect()->route('installer.config')->with('error', 'Konfigurasi awal belum disimpan.');
        }

        Log::info('FINISH START');

        // Validasi bahwa semua proses instalasi selesai dengan sukses
        Log::info('FINISH ENV CHECK');
        $envPath = config('installer.env_path', base_path('.env'));
        $envExists = File::exists($envPath);
        if (! $envExists) {
            Log::warning('FINISH FAILED: .env not found');

            return redirect()->back()->with('error', 'File .env tidak ditemukan. Instalasi tidak lengkap.');
        }

        Log::info('FINISH DATABASE CHECK');
        try {
            // Koneksi eksplisit 'mysql' - konsisten dengan migrasi & processEnv.
            DB::connection('mysql')->getPdo();
        } catch (\Exception $e) {
            Log::warning('FINISH FAILED: database connection failed - '.$e->getMessage());

            return redirect()->back()->with('error', 'Koneksi database gagal. Instalasi tidak lengkap.');
        }

        Log::info('FINISH MIGRATION CHECK');
        try {
            // Koneksi eksplisit 'mysql' - konsisten dengan migrasi & processEnv.
            config(['database.default' => 'mysql']);
            DB::purge('mysql');
            DB::reconnect('mysql');

            if (! Schema::connection('mysql')->hasTable('migrations')) {
                Log::warning('FINISH FAILED: migrations table not found');

                return redirect()->back()->with('error', 'Migrasi belum dijalankan. Instalasi tidak lengkap.');
            }

            // Bandingkan migration tercatat vs file tersedia secara deterministik
            // (tanpa parsing output CLI migrate:status yang rapuh antar OS/versi).
            $migrator = app('migrator');
            $migrator->setConnection('mysql');
            $ran = $migrator->getRepository()->getRan();
            $ran = $ran instanceof Collection ? $ran->all() : (array) $ran;
            $available = array_keys($migrator->getMigrationFiles(database_path('migrations')));
            $pending = array_values(array_diff($available, $ran));

            if (count($pending) > 0) {
                Log::warning('FINISH FAILED: pending migrations detected', ['pending' => $pending]);

                return redirect()->back()->with('error', 'Beberapa migration belum dijalankan. Instalasi tidak lengkap.');
            }
        } catch (\Exception $e) {
            Log::warning('FINISH FAILED: migration check failed - '.$e->getMessage());

            return redirect()->back()->with('error', 'Gagal memverifikasi status migrasi. Instalasi tidak lengkap.');
        }

        Log::info('FINISH SUPER ADMIN CHECK');
        $superAdminExists = User::join('model_has_roles', 'users.id', '=', 'model_has_roles.model_id')
            ->join('roles', 'model_has_roles.role_id', '=', 'roles.id')
            ->where('roles.name', 'super_admin')
            ->exists();

        if (! $superAdminExists) {
            Log::warning('FINISH FAILED: super admin not found');

            return redirect()->back()->with('error', 'Akun super admin tidak ditemukan. Instalasi tidak lengkap.');
        }

        Log::info('FINISH STORAGE SYMLINK CHECK');
        $storagePath = config('installer.storage_link_path', public_path('storage'));
        // Windows junction (mklink /J) TIDAK terdeteksi sebagai symlink oleh
        // is_link(), dan is_dir() tidak konsisten pada junction di beberapa
        // konteks PHP. File::exists() + is_readable() adalah satu-satunya
        // pengecekan yang seragam untuk: symlink asli (Linux), junction
        // (Windows), dan folder hasil copy fallback (cPanel di mana symlink()
        // ditolak). Folder readable = public/storage berfungsi untuk serve
        // file. Kami tidak menghapus apa pun di sini - hanya validasi akses.
        $storageLinkExists = is_dir($storagePath) && is_readable($storagePath);
        if (! $storageLinkExists) {
            Log::warning('FINISH FAILED: storage link not found at '.$storagePath);

            return redirect()->back()->with('error', 'Storage link tidak ditemukan. Instalasi tidak lengkap.');
        }

        // SATU canonical marker: storage/.installed. Dibaca oleh healthCheck(),
        // middleware (RedirectIfInstalled/CheckIfInstalled), dan
        // public/installer-bootstrap.php. Titik ini HANYA tercapai setelah
        // SEMUA validasi lulus: env, koneksi DB, migration, super admin,
        // storage symlink. Marker lama storage/app/installed TIDAK lagi ditulis
        // dan TIDAK lagi dibaca (legacy dibiarkan untuk kompatibilitas data).
        Log::info('FINISH BEFORE MARKER WRITE');
        $markerPath = config('installer.marker_path', storage_path('.installed'));
        $markerCreated = File::put($markerPath, date('Y-m-d H:i:s'));

        Log::info('FINISH AFTER MARKER WRITE', [
            'marker_path' => $markerPath,
            'write_result' => $markerCreated,
            'file_exists' => file_exists($markerPath),
        ]);

        if (! $markerCreated || ! file_exists($markerPath)) {
            Log::warning('FINISH FAILED: installation marker creation failed');

            return redirect()->back()->with('error', 'Installation marker gagal dibuat. Pastikan direktori storage writable.');
        }

        $email = session('admin_email');

        Log::info('FINISH SESSION CLEANUP');
        session()->forget(['db_host', 'db_port', 'db_name', 'db_user', 'db_password', 'app_name', 'app_url', 'admin_email', 'installer']);

        Log::info('FINISH SUCCESS');

        return view('installer.finish', compact('email'));
    }

    /**
     * Return a non-sensitive error response when an installer step is skipped.
     */
    protected function installerStepError(string $message): array
    {
        return [
            'success' => false,
            'status' => 'ERROR',
            'message' => $message.' Instalasi dihentikan; kembali ke langkah sebelumnya.',
        ];
    }
}
