# CELMS — Centralized e-Library Management System

Sistem perpustakaan digital terpusat untuk SMA Negeri 1 Nguntoronadi.

Situs: https://perpus.smanegeri1nguntoronadi.sch.id/

Koleksi per 4 Desember 2026: 483 judul buku, 13.351 eksemplar, 471 anggota aktif.

## Tentang

CELMS (Centralized e-Library Management System) adalah aplikasi perpustakaan digital yang mengelola katalog buku, peminjaman, anggota, dan konten publik perpustakaan dalam satu sistem. Pengunjung dapat mencari dan menemukan koleksi melalui OPAC, sedangkan petugas dan admin mengelola seluruh operasional perpustakaan dari panel admin.

## Fitur

- **Katalog dan OPAC** — pencarian koleksi buku untuk pengunjung
- **Sirkulasi** — peminjaman, pengembalian, perpanjangan, dan denda
- **Manajemen anggota** — data anggota dan pengguna
- **Koleksi** — data buku dan eksemplar (barcode), impor dan ekspor via Excel
- **Dashboard** — statistik perpustakaan
- **Konten publik** — beranda, berita, layanan, literasi, banner, galeri, dan FAQ
- **Pengaturan** — nama dan logo perpustakaan, identitas sekolah, kontak, dan SEO
- **PWA** — dapat dipasang sebagai aplikasi di perangkat

Panel admin tersedia di `/admin`. Akses setiap menu mengikuti peran akun: Super Admin, Admin, Petugas, dan Anggota.

Panduan penggunaan untuk admin: [PANDUAN-CELMS.md](PANDUAN-CELMS.md).

## Teknologi

- Laravel 12, PHP 8.3
- Panel admin custom berbasis Laravel dan Spatie Permission
- MariaDB/MySQL
- Spatie CSP, Maatwebsite Excel, Yajra DataTables

## Instalasi

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Untuk pengembangan:

```bash
composer run dev
```

Pengujian:

```bash
php artisan test --compact
```

Catatan: akun dummy dari seeder hanya untuk lingkungan non-production dan memerlukan `DEFAULT_SEED_PASSWORD` di `.env` — tidak ada password default di dalam kode.

## Struktur

```
app/       # Controller, Model, Service, dan logika aplikasi
config/    # Konfigurasi aplikasi
database/  # Migration, seeder, dan factory
public/    # Document root dan aset publik
resources/ # Tampilan (Blade), CSS, dan JavaScript
routes/    # Rute web, API, dan modul
tests/     # Pengujian otomatis (PHPUnit)
```

## Rilis

Rilis dilakukan dari branch `production`. Aplikasi berjalan di server produksi sekolah.

## Lisensi

MIT — lihat [LICENSE](LICENSE).
