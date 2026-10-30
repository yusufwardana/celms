<?php

namespace App\Services;

use App\Models\ThemeSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * ThemeService
 *
 * Satu-satunya sumber kebenaran (single source of truth) untuk konfigurasi tema.
 * Seluruh nilai dibaca dari cache; database hanya di-query satu kali lalu disimpan
 * dalam cache selamanya (rememberForever) sampai ada perubahan yang meng-invalidasi.
 *
 * Struktur penyimpanan: theme_settings(group, key, value, type)
 * Akses via helper: theme('primary_color'), theme('logo_sekolah'), dll.
 */
class ThemeService
{
    /**
     * Kunci cache utama yang menampung seluruh setting tema dalam bentuk flat map
     * "group.key" => casted value.
     */
    public const CACHE_KEY = 'theme.settings';

    /**
     * Peta default seluruh tema. Digunakan sebagai fallback bila key belum ada di DB,
     * sekaligus dasar untuk seeder & fungsi reset.
     *
     * Format: 'group' => ['key' => ['value' => mixed, 'type' => string]]
     */
    public static function defaults(): array
    {
        return [
            // 1. General Theme
            // Palet "Ocean Teal" - segar & profesional: aksen teal di atas latar terang.
            'general' => [
                'theme_name' => ['value' => 'Ocean Teal SMANGUNLIB', 'type' => 'string'],
                'mode' => ['value' => 'light', 'type' => 'string'],   // light | dark | auto
                'border_radius' => ['value' => '14px', 'type' => 'string'],
                'shadow_style' => ['value' => '0 10px 35px rgba(35,61,69,0.08)', 'type' => 'string'],
                'animation' => ['value' => true, 'type' => 'boolean'],
                'font_family' => ['value' => "'Poppins', system-ui, sans-serif", 'type' => 'string'],
                'font_size' => ['value' => '16px', 'type' => 'string'],
            ],

            // 2. Color Theme
            // Ocean Teal: teal segar + slate gelap + latar terang, dengan hijau sebagai success.
            'color' => [
                'primary_color' => ['value' => '#1195AD', 'type' => 'color'], // teal
                'secondary_color' => ['value' => '#233D45', 'type' => 'color'], // slate gelap
                'success_color' => ['value' => '#2BB673', 'type' => 'color'], // green
                'danger_color' => ['value' => '#E63946', 'type' => 'color'], // red
                'warning_color' => ['value' => '#F4A261', 'type' => 'color'], // amber
                'info_color' => ['value' => '#4895EF', 'type' => 'color'], // blue
                'background_color' => ['value' => '#F7FAFC', 'type' => 'color'], // latar terang
                'sidebar_color' => ['value' => '#FFFFFF', 'type' => 'color'],
                'navbar_color' => ['value' => '#FFFFFF', 'type' => 'color'],
                'card_color' => ['value' => '#FFFFFF', 'type' => 'color'],
                'footer_color' => ['value' => '#233D45', 'type' => 'color'],
                'text_color' => ['value' => '#1B2A2F', 'type' => 'color'],
                'link_color' => ['value' => '#1195AD', 'type' => 'color'],
                'hover_color' => ['value' => '#0E7C90', 'type' => 'color'],
                'button_color' => ['value' => '#1195AD', 'type' => 'color'],
            ],

            // 3. Logo
            'logo' => [
                'logo_sekolah' => ['value' => null, 'type' => 'image'],
                'logo_perpustakaan' => ['value' => null, 'type' => 'image'],
                'logo_login' => ['value' => null, 'type' => 'image'],
                'logo_sidebar' => ['value' => null, 'type' => 'image'],
                'logo_footer' => ['value' => null, 'type' => 'image'],
            ],

            // 4. Favicon
            'favicon' => [
                'favicon' => ['value' => null, 'type' => 'image'],
            ],

            // 5. Login Theme
            'login' => [
                'background_color' => ['value' => '#1195AD', 'type' => 'color'],
                'overlay_color' => ['value' => 'rgba(35,61,69,0.55)', 'type' => 'string'],
                'card_color' => ['value' => '#FFFFFF', 'type' => 'color'],
                'button_color' => ['value' => '#1195AD', 'type' => 'color'],
                'background_image' => ['value' => null, 'type' => 'image'],
                'video_background' => ['value' => null, 'type' => 'image'],
            ],

            // 6. Dashboard Theme
            'dashboard' => [
                'sidebar_color' => ['value' => '#FFFFFF', 'type' => 'color'],
                'navbar_color' => ['value' => '#FFFFFF', 'type' => 'color'],
                'widget_color' => ['value' => '#1195AD', 'type' => 'color'],
                'chart_color' => ['value' => '#1195AD', 'type' => 'color'],
                'table_style' => ['value' => 'striped', 'type' => 'string'], // striped | bordered | hover | flat
                'card_style' => ['value' => 'shadow', 'type' => 'string'],  // flat | shadow | glass | bordered
            ],

            // 7. Landing Page Theme
            'landing' => [
                'hero_background' => ['value' => '#D7F4F9', 'type' => 'color'],
                'gradient' => ['value' => 'linear-gradient(135deg, #FFFFFF 0%, #EAF9FC 45%, #D7F4F9 100%)', 'type' => 'string'],
                'button_style' => ['value' => 'rounded', 'type' => 'string'],
                'section_background' => ['value' => '#FFFFFF', 'type' => 'color'],
                'footer_background' => ['value' => '#233D45', 'type' => 'color'],
                'typography' => ['value' => "'Poppins', system-ui, sans-serif", 'type' => 'string'],
            ],

            // 8. Typography
            // Ocean Teal pairing: Poppins (heading) + Inter (body).
            'typography' => [
                'google_fonts' => ['value' => 'Poppins', 'type' => 'string'],
                'system_fonts' => ['value' => 'sans-serif', 'type' => 'string'],
                'heading_font' => ['value' => "'Poppins', system-ui, sans-serif", 'type' => 'string'],
                'body_font' => ['value' => "'Inter', sans-serif", 'type' => 'string'],
                'font_weight' => ['value' => '400', 'type' => 'string'],
            ],

            // 9. Button Style
            'button' => [
                'shape' => ['value' => 'rounded', 'type' => 'string'], // rounded | square | pill
                'variant' => ['value' => 'filled', 'type' => 'string'],  // filled | outline
                'shadow' => ['value' => true, 'type' => 'boolean'],
            ],

            // 10. Card Style
            'card' => [
                'style' => ['value' => 'shadow', 'type' => 'string'], // flat | shadow | glass | bordered
                'radius' => ['value' => '20px', 'type' => 'string'],
            ],

            // 11. Sidebar
            'sidebar' => [
                'collapsed_default' => ['value' => false, 'type' => 'boolean'],
                'mini' => ['value' => false, 'type' => 'boolean'],
                'width' => ['value' => '260px', 'type' => 'string'],
                'position' => ['value' => 'left', 'type' => 'string'], // left | right
            ],

            // 12. Navbar
            'navbar' => [
                'sticky' => ['value' => true, 'type' => 'boolean'],
                'transparent' => ['value' => false, 'type' => 'boolean'],
                'style' => ['value' => 'solid', 'type' => 'string'], // solid | transparent | blur
            ],

            // 13. Layout
            'layout' => [
                'mode' => ['value' => 'full', 'type' => 'string'], // boxed | full
                'container_width' => ['value' => '1280px', 'type' => 'string'],
            ],

            // 14. Loading Screen
            'loading' => [
                'enable' => ['value' => false, 'type' => 'boolean'],
                'spinner_style' => ['value' => 'border', 'type' => 'string'], // border | grow | dots
                'logo' => ['value' => null, 'type' => 'image'],
            ],

            // 15 & 16. Custom CSS / JS
            'custom' => [
                'css' => ['value' => '', 'type' => 'css'],
                'js' => ['value' => '', 'type' => 'js'],
            ],
        ];
    }

    /**
     * Preset palet tema siap-pakai (accent-lock, shadow ter-tint, kontras cukup)
     * mengikuti prinsip Design Taste. Setiap preset hanya menimpa subset key yang
     * relevan (warna, tipografi, gradient landing, mode) agar aman & backward compatible.
     *
     * Format: 'key' => ['label' => .., 'description' => .., 'swatch' => [..4 warna..],
     *                    'settings' => ['group' => ['key' => value, ...]]]
     *
     * @return array<string,array<string,mixed>>
     */
    public static function presets(): array
    {
        return [
            // Preset alternatif — Hallmark editorial hangat.
            'almanac' => [
                'label' => 'Almanac',
                'description' => 'Editorial hangat: terracotta, kertas krem, tinta cokelat.',
                'swatch' => ['#B75C3C', '#3D2B1F', '#F1E4CF', '#5C7C4E'],
                'settings' => [
                    'general' => ['mode' => 'light', 'font_family' => "'Fraunces', 'Inter', serif"],
                    'color' => [
                        'primary_color' => '#B75C3C', 'secondary_color' => '#3D2B1F',
                        'success_color' => '#5C7C4E', 'danger_color' => '#B03A2E',
                        'warning_color' => '#C08A2D', 'info_color' => '#7A6A55',
                        'background_color' => '#F7F1E6', 'sidebar_color' => '#FBF7EF',
                        'navbar_color' => '#FBF7EF', 'card_color' => '#FFFDF8',
                        'footer_color' => '#3D2B1F', 'text_color' => '#2E2419',
                        'link_color' => '#B75C3C', 'hover_color' => '#9A4A2E',
                        'button_color' => '#B75C3C',
                    ],
                    'login' => ['background_color' => '#B75C3C', 'overlay_color' => 'rgba(61,43,31,0.55)', 'card_color' => '#FFFDF8', 'button_color' => '#B75C3C'],
                    'dashboard' => ['sidebar_color' => '#FBF7EF', 'navbar_color' => '#FBF7EF', 'widget_color' => '#B75C3C', 'chart_color' => '#B75C3C'],
                    'landing' => ['hero_background' => '#F1E4CF', 'gradient' => 'linear-gradient(135deg, #FFFDF8 0%, #F7F1E6 45%, #F1E4CF 100%)', 'section_background' => '#FFFDF8', 'footer_background' => '#3D2B1F', 'typography' => "'Fraunces', 'Inter', serif"],
                    'typography' => ['google_fonts' => 'Fraunces', 'heading_font' => "'Fraunces', 'Inter', serif", 'body_font' => "'Inter', sans-serif"],
                ],
            ],

            // Preset default aktif — segar & profesional.
            'ocean_teal' => [
                'label' => 'Ocean Teal',
                'description' => 'Segar & profesional: aksen teal di atas latar terang.',
                'swatch' => ['#1195AD', '#233D45', '#F7FAFC', '#2BB673'],
                'settings' => [
                    'general' => ['mode' => 'light', 'font_family' => "'Poppins', system-ui, sans-serif"],
                    'color' => [
                        'primary_color' => '#1195AD', 'secondary_color' => '#233D45',
                        'success_color' => '#2BB673', 'danger_color' => '#E63946',
                        'warning_color' => '#F4A261', 'info_color' => '#4895EF',
                        'background_color' => '#F7FAFC', 'sidebar_color' => '#FFFFFF',
                        'navbar_color' => '#FFFFFF', 'card_color' => '#FFFFFF',
                        'footer_color' => '#233D45', 'text_color' => '#1B2A2F',
                        'link_color' => '#1195AD', 'hover_color' => '#0E7C90',
                        'button_color' => '#1195AD',
                    ],
                    'login' => ['background_color' => '#1195AD', 'overlay_color' => 'rgba(35,61,69,0.55)', 'card_color' => '#FFFFFF', 'button_color' => '#1195AD'],
                    'dashboard' => ['sidebar_color' => '#FFFFFF', 'navbar_color' => '#FFFFFF', 'widget_color' => '#1195AD', 'chart_color' => '#1195AD'],
                    'landing' => ['hero_background' => '#D7F4F9', 'gradient' => 'linear-gradient(135deg, #FFFFFF 0%, #EAF9FC 45%, #D7F4F9 100%)', 'section_background' => '#FFFFFF', 'footer_background' => '#233D45', 'typography' => "'Poppins', system-ui, sans-serif"],
                    'typography' => ['google_fonts' => 'Poppins', 'heading_font' => "'Poppins', system-ui, sans-serif", 'body_font' => "'Inter', sans-serif"],
                ],
            ],

            // Dark mode elegan.
            'midnight' => [
                'label' => 'Midnight',
                'description' => 'Mode gelap elegan: indigo cerah di atas slate.',
                'swatch' => ['#6366F1', '#0F172A', '#1E293B', '#22C55E'],
                'settings' => [
                    'general' => ['mode' => 'dark', 'font_family' => "'Inter', system-ui, sans-serif"],
                    'color' => [
                        'primary_color' => '#6366F1', 'secondary_color' => '#94A3B8',
                        'success_color' => '#22C55E', 'danger_color' => '#F43F5E',
                        'warning_color' => '#F59E0B', 'info_color' => '#38BDF8',
                        'background_color' => '#0F172A', 'sidebar_color' => '#111C33',
                        'navbar_color' => '#111C33', 'card_color' => '#1E293B',
                        'footer_color' => '#0B1220', 'text_color' => '#E2E8F0',
                        'link_color' => '#818CF8', 'hover_color' => '#4F46E5',
                        'button_color' => '#6366F1',
                    ],
                    'login' => ['background_color' => '#0F172A', 'overlay_color' => 'rgba(2,6,23,0.65)', 'card_color' => '#1E293B', 'button_color' => '#6366F1'],
                    'dashboard' => ['sidebar_color' => '#111C33', 'navbar_color' => '#111C33', 'widget_color' => '#6366F1', 'chart_color' => '#818CF8'],
                    'landing' => ['hero_background' => '#0F172A', 'gradient' => 'linear-gradient(135deg, #0B1220 0%, #111C33 45%, #1E293B 100%)', 'section_background' => '#111C33', 'footer_background' => '#0B1220', 'typography' => "'Inter', system-ui, sans-serif"],
                    'typography' => ['google_fonts' => 'Inter', 'heading_font' => "'Inter', system-ui, sans-serif", 'body_font' => "'Inter', sans-serif"],
                ],
            ],

            // Hijau hutan, natural.
            'forest' => [
                'label' => 'Forest',
                'description' => 'Alami & menenangkan: hijau hutan dengan latar krem.',
                'swatch' => ['#2F855A', '#22543D', '#F0F5EE', '#D69E2E'],
                'settings' => [
                    'general' => ['mode' => 'light', 'font_family' => "'Fraunces', 'Inter', serif"],
                    'color' => [
                        'primary_color' => '#2F855A', 'secondary_color' => '#22543D',
                        'success_color' => '#38A169', 'danger_color' => '#C53030',
                        'warning_color' => '#D69E2E', 'info_color' => '#3182CE',
                        'background_color' => '#F0F5EE', 'sidebar_color' => '#F7FAF5',
                        'navbar_color' => '#F7FAF5', 'card_color' => '#FFFFFF',
                        'footer_color' => '#22543D', 'text_color' => '#1C2A22',
                        'link_color' => '#2F855A', 'hover_color' => '#276749',
                        'button_color' => '#2F855A',
                    ],
                    'login' => ['background_color' => '#2F855A', 'overlay_color' => 'rgba(34,84,61,0.55)', 'card_color' => '#FFFFFF', 'button_color' => '#2F855A'],
                    'dashboard' => ['sidebar_color' => '#F7FAF5', 'navbar_color' => '#F7FAF5', 'widget_color' => '#2F855A', 'chart_color' => '#2F855A'],
                    'landing' => ['hero_background' => '#DDEBD6', 'gradient' => 'linear-gradient(135deg, #FFFFFF 0%, #EEF5EA 45%, #DDEBD6 100%)', 'section_background' => '#FFFFFF', 'footer_background' => '#22543D', 'typography' => "'Fraunces', 'Inter', serif"],
                    'typography' => ['google_fonts' => 'Fraunces', 'heading_font' => "'Fraunces', 'Inter', serif", 'body_font' => "'Inter', sans-serif"],
                ],
            ],

            // Lembut, pink sakura.
            'sakura' => [
                'label' => 'Sakura',
                'description' => 'Lembut & ramah: pink sakura di atas off-white.',
                'swatch' => ['#D6567E', '#7A2E45', '#FFF5F8', '#8B5CF6'],
                'settings' => [
                    'general' => ['mode' => 'light', 'font_family' => "'Fraunces', 'Inter', serif"],
                    'color' => [
                        'primary_color' => '#D6567E', 'secondary_color' => '#7A2E45',
                        'success_color' => '#48A97B', 'danger_color' => '#E5484D',
                        'warning_color' => '#E0A83B', 'info_color' => '#8B5CF6',
                        'background_color' => '#FFF5F8', 'sidebar_color' => '#FFFAFC',
                        'navbar_color' => '#FFFAFC', 'card_color' => '#FFFFFF',
                        'footer_color' => '#7A2E45', 'text_color' => '#3A2129',
                        'link_color' => '#D6567E', 'hover_color' => '#B8446A',
                        'button_color' => '#D6567E',
                    ],
                    'login' => ['background_color' => '#D6567E', 'overlay_color' => 'rgba(122,46,69,0.5)', 'card_color' => '#FFFFFF', 'button_color' => '#D6567E'],
                    'dashboard' => ['sidebar_color' => '#FFFAFC', 'navbar_color' => '#FFFAFC', 'widget_color' => '#D6567E', 'chart_color' => '#D6567E'],
                    'landing' => ['hero_background' => '#FCE1EA', 'gradient' => 'linear-gradient(135deg, #FFFFFF 0%, #FFF0F5 45%, #FCE1EA 100%)', 'section_background' => '#FFFFFF', 'footer_background' => '#7A2E45', 'typography' => "'Fraunces', 'Inter', serif"],
                    'typography' => ['google_fonts' => 'Fraunces', 'heading_font' => "'Fraunces', 'Inter', serif", 'body_font' => "'Inter', sans-serif"],
                ],
            ],
        ];
    }

    /**
     * Terapkan sebuah preset ke database (menimpa subset key terkait), lalu flush cache.
     * Mengembalikan true bila preset dikenal & diterapkan.
     */
    public function applyPreset(string $key): bool
    {
        $presets = self::presets();

        if (! isset($presets[$key])) {
            return false;
        }

        foreach ($presets[$key]['settings'] as $group => $values) {
            $this->setGroup($group, $values);
        }

        $this->flush();

        return true;
    }

    /**
     * Ambil seluruh setting tema (flat map "group.key" => value) dari cache.
     * Query database hanya terjadi sekali; sisanya dilayani dari cache.
     */
    public function all(): array
    {
        try {
            $tableExists = Schema::hasTable('theme_settings');
        } catch (\Throwable $e) {
            // Database tidak tersedia sama sekali (mis. koneksi SQLite tanpa file
            // database/database.sqlite, atau MySQL belum dikonfigurasi). Jangan pernah
            // melempar 500 saat view dirender via helper theme() - kembali ke default.
            $tableExists = false;
        }

        if (! $tableExists) {
            return self::defaultsFlat();
        }

        return Cache::rememberForever(self::CACHE_KEY, function () {
            $stored = ThemeSetting::query()
                ->get()
                ->mapWithKeys(fn (ThemeSetting $s) => [
                    $s->group.'.'.$s->key => ThemeSetting::castValue($s->value, $s->type),
                ])
                ->toArray();

            // Gabungkan dengan default agar key baru tetap tersedia walau belum ada di DB.
            return array_merge(self::defaultsFlat(), $stored);
        });
    }

    /**
     * Flat map "group.key" => nilai default seluruh tema.
     *
     * @return array<string,mixed>
     */
    private static function defaultsFlat(): array
    {
        $flatDefaults = [];
        foreach (self::defaults() as $group => $keys) {
            foreach ($keys as $key => $meta) {
                $flatDefaults[$group.'.'.$key] = $meta['value'];
            }
        }

        return $flatDefaults;
    }

    /**
     * Ambil satu nilai tema.
     *
     * Mendukung dua bentuk kunci:
     *  - "group.key"  => pencarian tepat, contoh theme('color.primary_color')
     *  - "key"        => pencarian singkat, contoh theme('primary_color')
     *    (dicari pada seluruh grup, hasil pertama yang cocok)
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $all = $this->all();

        if (array_key_exists($key, $all)) {
            return $all[$key] ?? $default;
        }

        // Bentuk singkat: cari "*.key"
        foreach ($all as $flatKey => $value) {
            if (str_ends_with($flatKey, '.'.$key)) {
                return $value ?? $default;
            }
        }

        return $default;
    }

    /**
     * Simpan satu nilai tema lalu invalidasi cache.
     */
    public function set(string $group, string $key, mixed $value, string $type = 'string'): ThemeSetting
    {
        if (is_array($value)) {
            $value = json_encode($value);
            $type = 'json';
        } elseif (is_bool($value)) {
            $value = $value ? '1' : '0';
        }

        $setting = ThemeSetting::updateOrCreate(
            ['group' => $group, 'key' => $key],
            ['value' => $value, 'type' => $type],
        );

        $this->flush();

        return $setting;
    }

    /**
     * Simpan banyak nilai sekaligus untuk satu grup (efisien saat submit form).
     *
     * @param  array<string,mixed>  $values  [key => value]
     */
    public function setGroup(string $group, array $values): void
    {
        $defaults = self::defaults()[$group] ?? [];

        foreach ($values as $key => $value) {
            $type = $defaults[$key]['type'] ?? 'string';
            $this->set($group, $key, $value, $type);
        }
    }

    /**
     * Hapus cache tema. Dipanggil otomatis setiap set().
     */
    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Bangun string CSS variables (:root { ... }) dari nilai tema saat ini.
     * Digunakan di <head> layout agar seluruh Blade cukup memakai var(--primary-color).
     */
    public function cssVariables(): string
    {
        $map = [
            '--primary-color' => $this->get('color.primary_color'),
            '--secondary-color' => $this->get('color.secondary_color'),
            '--success-color' => $this->get('color.success_color'),
            '--danger-color' => $this->get('color.danger_color'),
            '--warning-color' => $this->get('color.warning_color'),
            '--info-color' => $this->get('color.info_color'),
            '--bg-color' => $this->get('color.background_color'),
            '--sidebar-color' => $this->get('color.sidebar_color'),
            '--navbar-color' => $this->get('color.navbar_color'),
            '--card-color' => $this->get('color.card_color'),
            '--footer-color' => $this->get('color.footer_color'),
            '--text-color' => $this->get('color.text_color'),
            '--link-color' => $this->get('color.link_color'),
            '--hover-color' => $this->get('color.hover_color'),
            '--button-color' => $this->get('color.button_color'),
            // Bootstrap 5 CSS variable overrides
            '--bs-primary' => $this->get('color.primary_color'),
            '--bs-secondary' => $this->get('color.secondary_color'),
            '--bs-success' => $this->get('color.success_color'),
            '--bs-danger' => $this->get('color.danger_color'),
            '--bs-warning' => $this->get('color.warning_color'),
            '--bs-info' => $this->get('color.info_color'),
            '--bs-body-bg' => $this->get('color.background_color'),
            '--bs-body-color' => $this->get('color.text_color'),
            '--bs-body-font-family' => $this->get('general.font_family'),
            // General / layout
            '--font-family' => $this->get('general.font_family'),
            '--font-size' => $this->get('general.font_size'),
            '--border-radius' => $this->get('general.border_radius'),
            '--shadow-style' => $this->get('general.shadow_style'),
            '--sidebar-width' => $this->get('sidebar.width'),
            '--container-width' => $this->get('layout.container_width'),
            '--heading-font' => $this->get('typography.heading_font'),
            '--body-font' => $this->get('typography.body_font'),
            // Design tokens (Design Taste brief) - dipakai landing & komponen premium
            // Palet Ocean Teal: primary-light = teal tint, border = slate terang, body = slate muted.
            '--primary-hover' => $this->get('color.hover_color'),
            '--primary-light' => '#D7F4F9',
            '--surface-color' => $this->get('color.card_color'),
            '--border-color' => '#E2E8F0',
            '--heading-color' => $this->get('color.text_color'),
            '--body-text' => '#55707A',

        ];

        $lines = [];
        foreach ($map as $var => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $lines[] = sprintf('    %s: %s;', $var, $value);
        }

        return ":root {\n".implode("\n", $lines)."\n}";
    }

    /**
     * Bangun URL Google Fonts berdasarkan font aktif (general.font_family).
     *
     * Layout dashboard & landing memakai satu sumber font yang sama
     * (general.font_family), sehingga URL di sini harus mengikuti font tersebut
     * agar font yang dipilih admin benar-benar termuat, bukan hanya Poppins/Inter
     * yang di-hardcode di <head>. Mengembalikan null bila fontnya font sistem
     * (tidak perlu dimuat dari Google Fonts).
     */
    public function googleFontsUrl(): ?string
    {
        $name = $this->extractFontName((string) $this->get('general.font_family', ''));

        // Fallback ke setting khusus "Google Fonts" bila font_family berupa font sistem.
        if (! $name) {
            $name = $this->extractFontName((string) $this->get('typography.google_fonts', ''));
        }

        if (! $name) {
            return null;
        }

        return 'https://fonts.googleapis.com/css2?family='.$name.':wght@300;400;500;600;700;800&display=swap';
    }

    /**
     * Ambil nama font pertama dari sebuah CSS font stack
     * (mis. "'Poppins', system-ui, sans-serif" -> "Poppins").
     * Mengembalikan null untuk stack yang hanya berisi font sistem.
     */
    private function extractFontName(string $stack): ?string
    {
        $stack = trim($stack);

        if ($stack === '') {
            return null;
        }

        if (preg_match("/^['\"]([^'\"]+)['\"]/", $stack, $m)) {
            $name = $m[1];
        } else {
            $name = trim((string) strtok($stack, ','));
        }

        // Hanya izinkan huruf, angka, dan spasi (aman untuk URL Google Fonts).
        $name = trim((string) preg_replace('/[^A-Za-z0-9 ]/', '', $name));

        // Bandingkan dalam bentuk ternormalisasi (tanpa hyphen/spasi) agar
        // "system-ui", "system ui", "sans-serif" dsb. ikut terdeteksi.
        $normalized = strtolower((string) preg_replace('/[^a-z0-9]/', '', $name));
        $systemFonts = [
            'systemui', 'sansserif', 'serif', 'monospace', 'cursive', 'fantasy',
            'arial', 'helvetica', 'georgia', 'timesnewroman', 'couriernew',
            'verdana', 'tahoma', 'trebuchetms', 'impact', 'comicsansms',
        ];

        if ($name === '' || in_array($normalized, $systemFonts, true)) {
            return null;
        }

        return str_replace(' ', '+', $name);
    }

    /**
     * Ekspor seluruh setting tema menjadi array (siap di-JSON-kan).
     *
     * @return array<string,mixed>
     */
    public function export(): array
    {
        $data = ThemeSetting::query()
            ->get()
            ->map(fn (ThemeSetting $s) => [
                'group' => $s->group,
                'key' => $s->key,
                'value' => $s->value,
                'type' => $s->type,
            ])
            ->values()
            ->toArray();

        return [
            'name' => $this->get('general.theme_name', 'Exported Theme'),
            'exported_at' => now()->toIso8601String(),
            'settings' => $data,
        ];
    }

    /**
     * Impor setting tema dari array hasil export().
     *
     * @param  array<string,mixed>  $payload
     */
    public function import(array $payload): void
    {
        $settings = $payload['settings'] ?? [];

        foreach ($settings as $item) {
            if (! isset($item['group'], $item['key'])) {
                continue;
            }

            ThemeSetting::updateOrCreate(
                ['group' => $item['group'], 'key' => $item['key']],
                ['value' => $item['value'] ?? null, 'type' => $item['type'] ?? 'string'],
            );
        }

        $this->flush();
    }

    /**
     * Kembalikan seluruh tema ke nilai default (menghapus seluruh baris lalu re-seed default).
     */
    public function reset(): void
    {
        ThemeSetting::query()->delete();

        $rows = [];
        foreach (self::defaults() as $group => $keys) {
            foreach ($keys as $key => $meta) {
                $value = $meta['value'];
                if (is_bool($value)) {
                    $value = $value ? '1' : '0';
                } elseif (is_array($value)) {
                    $value = json_encode($value);
                }

                $rows[] = [
                    'group' => $group,
                    'key' => $key,
                    'value' => $value,
                    'type' => $meta['type'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        ThemeSetting::query()->insert($rows);
        $this->flush();
    }
}
