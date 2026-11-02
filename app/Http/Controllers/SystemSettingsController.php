<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSystemSettingsRequest;
use App\Models\LandingContent;
use App\Models\LandingMenu;
use App\Models\MediaAsset;
use App\Models\Setting;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;

class SystemSettingsController extends Controller
{
    /**
     * Whitelist key per group. Key di luar daftar tidak akan disimpan,
     * mencegah penulisan setting arbitrary oleh user ber-permission.
     *
     * ponytail: daftar duplikat dengan form settings/index.blade.php;
     * if drift-prone, pindah ke satu sumber kebenaran (mis. array di file config).
     */
    public const ALLOWED_KEYS = [
        'school' => ['nama_sekolah', 'npsn', 'nss', 'alamat', 'kecamatan', 'kabupaten_kota', 'provinsi', 'kode_pos', 'telepon', 'email', 'website', 'kepala_sekolah', 'kepala_perpustakaan', 'tahun_berdiri', 'akreditasi', 'deskripsi', 'logo_sekolah', 'logo_perpustakaan', 'favicon'],
        'app' => ['nama_aplikasi', 'versi', 'copyright', 'timezone', 'bahasa', 'format_tanggal', 'format_nomor', 'footer_text', 'dark_mode_default', 'sidebar_collapse', 'logo_login', 'background_login'],
        'smtp' => ['host', 'port', 'username', 'password', 'encryption', 'from_name', 'from_email'],
        'whatsapp' => ['provider', 'api_url', 'api_key', 'sender_number', 'status'],
        'library' => ['nama_perpustakaan', 'lama_pinjam', 'maksimal_buku', 'denda_per_hari', 'maksimal_perpanjangan', 'hari_libur', 'jam_operasional', 'hari_operasional', 'info_libur', 'reservasi_aktif', 'auto_hitung_denda'],
        'landing' => ['hero_title', 'hero_subtitle', 'hero_button_1', 'hero_link_1', 'hero_button_2', 'hero_link_2', 'profile_title', 'profile_description', 'profile_history', 'profile_vision', 'profile_mission', 'profile_goal', 'running_text', 'buku_populer_list', 'buku_populer_aktif', 'hero_image', 'literasi_image', 'profile_photo'],
        'seo' => ['meta_title', 'meta_description', 'meta_keyword', 'google_analytics', 'google_search_console', 'robots_txt', 'sitemap', 'og_image'],
        'contact' => ['google_maps', 'alamat', 'telepon', 'email', 'whatsapp', 'facebook', 'instagram', 'youtube'],
        'footer' => ['copyright', 'quick_links', 'social_media', 'description'],
    ];

    public function index()
    {
        $settings = Setting::query()->pluck('value', 'key')->toArray();
        $contentCounts = LandingContent::selectRaw('type, COUNT(*) as total')->groupBy('type')->pluck('total', 'type');
        $menuCount = LandingMenu::count();
        $mediaCount = MediaAsset::count();

        return view('system.settings.index', compact('settings', 'contentCounts', 'menuCount', 'mediaCount'));
    }

    public function update(UpdateSystemSettingsRequest $request)
    {
        $group = $request->string('group')->toString();
        $allowed = self::ALLOWED_KEYS[$group] ?? [];
        $before = Setting::query()->where('key', 'like', $group.'.%')->pluck('value', 'key')->toArray();

        foreach ($request->input('settings', []) as $key => $value) {
            if (! in_array($key, $allowed, true)) {
                continue;
            }
            Setting::set($group.'.'.$key, is_bool($value) ? (int) $value : $value);
        }

        foreach ($request->file('uploads', []) as $key => $file) {
            if (! $file || ! in_array($key, $allowed, true)) {
                continue;
            }

            $path = $file->store('settings/'.$group, 'public');
            Setting::set($group.'.'.$key, $path);
        }

        $after = Setting::query()->where('key', 'like', $group.'.%')->pluck('value', 'key')->toArray();
        ActivityLogger::log('update_settings', 'settings:'.$group, 0, $before, $after);

        return back()->with('success', 'Pengaturan berhasil disimpan.');
    }

    public function testSmtp(Request $request)
    {
        ActivityLogger::log('test_smtp', 'settings:smtp');

        return back()->with('success', 'Konfigurasi SMTP tersimpan. Pengiriman email uji dapat diaktifkan setelah alamat tujuan disediakan.');
    }

    public function testWhatsapp(Request $request)
    {
        ActivityLogger::log('test_whatsapp', 'settings:whatsapp');

        return back()->with('success', 'Konfigurasi WhatsApp Gateway tersimpan. Pengujian pesan dapat diaktifkan setelah nomor tujuan disediakan.');
    }
}
