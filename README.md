# CELMS — Centralized e-Library Management System

**Perpustakaan Digital Terpusat** — SMANGUNLIB, SMA Negeri 1 Nguntoronadi.

Situs live: https://perpus.smanegeri1nguntoronadi.sch.id/

Statistik saat dicek 4 Des 2026: **483 judul buku, 13.351 eksemplar, 471 anggota aktif, 0 buku sedang dipinjam.**

## Fitur

- Katalog buku dan OPAC (pencarian koleksi untuk pengunjung)
- Peminjaman, pengembalian, perpanjangan, dan denda (sirkulasi)
- Manajemen anggota dan pengguna, dashboard statistik
- Impor dan ekspor koleksi via Excel (template, preview, `kode_koleksi` dan barcode dipertahankan)
- Pengelolaan konten beranda: landing page, berita, layanan, literasi, banner, slider, galeri, FAQ, menu, dan media
- Pengaturan sistem: nama dan logo perpustakaan/sekolah, identitas, kontak, footer, SEO
- Ekspor Excel/PDF, DataTables, dan pembaruan aplikasi via paket (System Update)
- PWA: manifest dan service worker

Panel admin: `/admin`. Peran yang dikenal sistem antara lain Super Admin, Admin, Petugas, dan Anggota; menu yang terlihat bergantung pada hak akses akun.

Panduan admin lengkap: [PANDUAN-CELMS.md](PANDUAN-CELMS.md).

## Teknologi

- Laravel 12 (`laravel/framework ^12.0`), PHP `^8.3`, ekstensi `ext-gd`
- Filament v4, Tailwind CSS v4
- MariaDB/MySQL
- Spatie Permission (`^6.0`) dan Spatie CSP (`^3.26`)
- Maatwebsite Excel (`^4.0`), Yajra DataTables (`^12.0`)
- Dev: Laravel Boost (`^2.5`), Pint, PHPUnit (`^11.5`)

## Struktur

```
app/            # Controllers, Models, Services, Requests, dsb.
bootstrap/      # app.php, providers.php
config/         # Konfigurasi aplikasi
database/       # Factories, migrations, seeders
public/         # Document root (index.php, aset, manifest, service worker)
resources/      # Blade views, CSS, JS
routes/         # web.php, api.php, console.php, installer.php, modules/
tests/          # Unit dan Feature (PHPUnit)
.cpanel.yml     # Aturan deploy ke cPanel (lihat Deployment)
AGENTS.md       # Aturan kerja agen (Laravel Boost)
PANDUAN-CELMS.md # Panduan admin
```

## Instalasi lokal

Catatan: repo ini **tidak menyertakan `.env.example`**. Buat `.env` secara manual (atau salin dari `.env` server yang sudah berjalan — jangan commit `.env`).

```bash
composer install
# buat .env, isi koneksi database dan APP_KEY
php artisan key:generate
php artisan migrate --force
php artisan serve
```

Pengembangan (server, queue, log, Vite sekaligus):

```bash
composer run dev
```

## Pengujian

```bash
php artisan test --compact
```

Untuk satu file: `php artisan test --compact tests/Feature/ExampleTest.php`.
Untuk satu nama test: `php artisan test --compact --filter=testName`.

Jangan menghapus file test tanpa persetujuan. Test yang ada adalah bagian inti aplikasi.

## Deployment

Branch default: **`production`**. Situs live berjalan di cPanel, bukan di Railway maupun Vercel.

- Deploy ke Railway **dibatalkan** 4 Des 2026 (2 deployment Railway hari itu gagal).
- Tidak ada `vercel.json` di repo.

Alur deploy yang berlaku (sudah terpasang dan terverifikasi 4 Des 2026):

1. Edit fitur → commit dan push ke branch `production` di GitHub.
2. Di cPanel, buka **Git Version Control → Manage `celms-compare` → Pull or Deploy**.
3. Klik **Update from Remote**, lalu **Deploy HEAD Commit**.

Deploy dijalankan dari file [`.cpanel.yml`](.cpanel.yml) di root repo, yang menyalin folder `app`, `bootstrap`, `config`, `database`, `public`, `resources`, `routes`, `tests` beserta file top-level ke folder live:

`/home/sma1nguntoronadi/public_html/perpus.smanegeri1nguntoronadi.sch.id/`

Deploy **tidak menghapus** file khusus live: `.env`, `vendor/`, `storage/`, `.htaccess`, `.user.ini`, dan `php.ini`. Backup live terakhir: `celms-backup-20261204.zip` (57,72 MB) di home akun cPanel.

Catatan: cPanel Git bersifat pull-only — push ke GitHub saja tidak otomatis deploy. Langkah tarik dan deploy di cPanel tetap dilakukan manual setiap kali ada perubahan.

## Status

- Live di cPanel: https://perpus.smanegeri1nguntoronadi.sch.id/
- Repo publik: https://github.com/yusufwardana/celms (branch `production`)
- Deploy terakhir terverifikasi: 4 Des 2026, 17:51 WIB, commit `b814c95a` (`.cpanel.yml`)
