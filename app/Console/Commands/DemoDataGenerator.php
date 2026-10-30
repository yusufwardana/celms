<?php

namespace App\Console\Commands;

use Faker\Factory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

/**
 * Membangun package demo data (smangunlib-demo.zip) ke storage/app/demo.
 * Data 100% fiktif. Password demo ditandai DEVELOPMENT/DEMO.
 */
class DemoDataGenerator extends Command
{
    protected $signature = 'demo:package {--output=smangunlib-demo.zip} {--books=500} {--loans=80}';

    protected $description = 'Generate package demo data ZIP untuk SMANGUNLIB';

    private const DATA = [];

    public function handle(): int
    {
        $faker = Factory::create('id_ID');

        $categories = $this->categories();
        $racks = $this->racks();
        $authors = $this->authors($faker);
        $publishers = $this->publishers($faker);

        // ---- Buku + Eksemplar + Kategori pivot ----
        $books = [];
        $eksemplar = [];
        $bookIdx = 0;
        $bookCount = (int) $this->option('books');

        $dcs = ['000', '100', '200', '300', '400', '500', '600', '700', '800', '900'];

        for ($b = 1; $b <= $bookCount; $b++) {
            $title = $this->bookTitle($faker, $b);
            $ddc = $dcs[$b % 10];
            $catKey = $ddc.'-'.(($b % 5) + 1);
            $bookIdx++;
            $kategoriDemoIds = [$categories[$catKey]['demo_id']];

            if ($b % 4 === 0) {
                $kategoriDemoIds[] = $categories[$dcs[($b + 3) % 10].'-'.((($b + 3) % 5) + 1)]['demo_id'];
            }

            $rack = $racks[($b - 1) % count($racks)];
            $isDigital = $b % 17 === 0;
            $books[] = [
                'demo_id' => sprintf('demo_buku_%04d', $b),
                'isbn' => $faker->isbn13(),
                'judul' => $title,
                'pengarang' => Str::title($authors[($b - 1) % count($authors)]['nama_penulis']),
                'penerbit' => $publishers[($b - 1) % count($publishers)]['nama'],
                'tahun_terbit' => $faker->numberBetween(2008, 2025),
                'edisi' => $b % 3 === 0 ? 'Edisi ke-'.($b % 6 + 1) : null,
                'halaman' => $faker->numberBetween(48, 640),
                'bahasa' => in_array($b % 9, [0, 1, 2]) ? 'Inggris' : 'Indonesia',
                'deskripsi' => $faker->paragraph(2),
                'cover_image' => null,
                'is_digital' => $isDigital,
                'file_digital' => $isDigital ? 'demo/digital/'.sprintf('buku_%04d.pdf', $b) : null,
                'rak_lokasi_demo_id' => $rack['demo_id'],
                'kategori_demo_ids' => $kategoriDemoIds,
            ];

            // 1-3 eksemplar per buku
            $copies = $b % 4 === 0 ? 3 : ($b % 3 === 0 ? 2 : 1);
            for ($c = 1; $c <= $copies; $c++) {
                $eksemplar[] = [
                    'demo_id' => sprintf('demo_eksemplar_%04d_%d', $b, $c),
                    'buku_demo_id' => sprintf('demo_buku_%04d', $b),
                    'nomor_barcode' => sprintf('SMG-%04d-%03d', $b, $c),
                    'tanggal_pengadaan' => $faker->dateTimeBetween('-5 years', 'now')->format('Y-m-d'),
                    'asal_pengadaan' => $faker->randomElement(['Pembelian APBD', 'Bantuan BOS', 'Hibah', 'Donasi Pustaka']),
                    'harga' => $faker->randomFloat(2, 30000, 250000),
                    'kondisi' => $faker->randomElement(['baik', 'baik', 'baik', 'rusak_ringan']),
                    'status_sirkulasi' => 'tersedia',
                ];
            }
        }

        // ---- Rak: kirim as map, importer hanya baca data/rak_lokasi ----
        $this->line('Rak: '.count($racks));

        $users = $this->users($faker);
        $anggota = $this->anggota($faker);
        $loans = $this->loans($faker, (int) $this->option('loans'), count($eksemplar));
        $details = $loans['details'];
        $denda = $loans['denda'];
        $reservasi = $this->reservasi($faker, count($anggota), $bookCount);
        $landingContents = $this->landingContents($faker);
        $landingMenus = $this->landingMenus();
        $dokumen = $this->dokumen($faker);
        $programs = $this->programs($faker);
        $peserta = $this->peserta($faker, count($programs), count($anggota));
        $visits = $this->visits($faker);
        $inventaris = $this->inventaris($faker);

        $data = [
            'kategori' => array_values($categories),
            'rak_lokasi' => array_values($racks),
            'penulis' => $authors,
            'penerbit' => $publishers,
            'buku' => $books,
            'eksemplar' => $eksemplar,
            'inventaris' => $inventaris,
            'users' => $users,
            'anggota' => $anggota,
            'peminjaman' => $loans['loans'],
            'detail_peminjaman' => $details,
            'denda' => $denda,
            'reservasi' => $reservasi,
            'landing_contents' => $landingContents,
            'landing_menus' => $landingMenus,
            'dokumen_administrasi' => $dokumen,
            'program_literasi' => $programs,
            'peserta_literasi' => $peserta,
            'visits' => $visits,
        ];

        // ---- Manifest ----
        $manifest = [
            'package' => 'smangunlib-demo',
            'version' => '1.0.0',
            'format_version' => 1,
            'application' => 'SMANGUNLIB',
            'type' => 'demo-data',
            'created_at' => now()->toIso8601String(),
            'entities' => array_map('count', $data),
        ];

        // ---- Tulis ZIP ----
        $path = 'demo/'.$this->option('output');
        $dir = storage_path('app/demo');
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            $this->error("Tidak dapat membuat direktori: {$dir}");

            return self::FAILURE;
        }
        $tmp = storage_path('app/'.$path);
        $zip = new ZipArchive;
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $this->error("Tidak dapat membuka ZIP: {$tmp}");

            return self::FAILURE;
        }
        $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        foreach ($data as $name => $rows) {
            $zip->addFromString("data/{$name}.json", json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        }
        $zip->close();

        $this->info("Package dibuat: storage/app/{$path}");
        $this->table(['Entity', 'Count'], collect($manifest['entities'])->map(fn ($c, $k) => [$k, $c])->all());

        return self::SUCCESS;
    }

    // ========== DATASET ==========

    private function categories(): array
    {
        $names = [
            '000' => 'Karya Umum', '100' => 'Filsafat & Psikologi', '200' => 'Agama',
            '300' => 'Ilmu Sosial', '400' => 'Bahasa', '500' => 'Ilmu Murni',
            '600' => 'Teknologi & Ilmu Terapan', '700' => 'Kesenian & Olahraga',
            '800' => 'Sastra', '900' => 'Geografi & Sejarah',
        ];
        $cats = [];
        foreach ($names as $dc => $name) {
            for ($i = 1; $i <= 5; $i++) {
                $cats["$dc-$i"] = [
                    'demo_id' => sprintf('demo_kategori_%s_%d', $dc, $i),
                    'kode_ddc' => sprintf('%s.%d', $dc, $i),
                    'nama_kategori' => $i === 1 ? $name : ($name.' Sub-'.$i),
                ];
            }
        }

        return $cats;
    }

    private function racks(): array
    {
        $racks = [];
        foreach ([1, 2, 3, 4] as $r) {
            foreach (['A', 'B', 'C'] as $s) {
                $racks[] = [
                    'demo_id' => "demo_rak_{$r}{$s}",
                    'kode_rak' => "RAK-{$r}{$s}",
                    'nama_lokasi' => "Rak {$r}{$s} — Lantai ".($r <= 2 ? 1 : 2),
                    'deskripsi' => "Rak penyimpanan koleksi {$r}{$s}",
                ];
            }
        }

        return $racks;
    }

    private function authors($faker): array
    {
        $authors = [];
        for ($i = 1; $i <= 90; $i++) {
            $authors[] = [
                'demo_id' => sprintf('demo_penulis_%03d', $i),
                'nama_penulis' => $faker->name(),
                'bio' => $i % 5 === 0 ? $faker->sentence(6) : null,
            ];
        }

        return $authors;
    }

    private function publishers($faker): array
    {
        $names = ['Nusantara Pustaka', 'Graha Ilmu', 'Mitra Media', 'Cendekia Press', 'Bumi Aksara', 'Mandiri Edu', 'Sinar Wawasan', 'Pustaka Prima'];
        $list = [];
        foreach ($names as $i => $n) {
            $list[] = [
                'demo_id' => sprintf('demo_penerbit_%02d', $i + 1),
                'nama' => $n,
                'alamat' => $faker->address(),
                'kota' => $faker->city(),
                'telepon' => $faker->phoneNumber(),
                'email' => Str::slug($n).'@example.test',
                'keterangan' => null,
            ];
        }

        return $list;
    }

    private function bookTitle($faker, int $b): string
    {
        $prefix = ['Dasar-dasar', 'Pengantar', 'Konsep', 'Implementasi', 'Strategi', 'Inovasi', 'Mengenal', 'Praktik', 'Teori', 'Manajemen'];
        $topic = ['Matematika', 'Fisika', 'Biologi', 'Ekonomi', 'Pendidikan', 'Teknologi', 'Sejarah', 'Sastra', 'Agama', 'Kesehatan', 'Sosial', 'Seni', 'Komputer', 'Lingkungan', 'Hukum'];
        $suffix = ['Modern', 'Terpadu', 'Terapan', 'Digital', 'Kreatif', 'Lengkap', 'Interaktif', 'Berkelanjutan', 'Komprehensif', 'Praktis'];

        return "{$prefix[$b % 10]} {$topic[$b % 15]} {$suffix[($b * 7) % 10]}".($b % 11 === 0 ? ' Jilid 2' : '');
    }

    private function users($faker): array
    {
        $users = [];

        $byRole = [
            ['demo_user_super_admin', 'Super Admin Demo', 'super_admin'],
            ['demo_user_kepala_sekolah', 'Kepala Sekolah Demo', 'kepala_sekolah'],
            ['demo_user_kepala_perpustakaan', 'Kepala Perpustakaan Demo', 'kepala_perpustakaan'],
            ['demo_user_pustakawan', 'Pustakawan Demo', 'pustakawan'],
            ['demo_user_tendik', 'Tenaga Kependidikan Demo', 'tendik'],
            ['demo_user_guru', 'Guru Demo', 'guru'],
            ['demo_user_siswa', 'Siswa Demo', 'siswa'],
            ['demo_user_guest', 'Tamu Demo', 'guest'],
        ];

        foreach ($byRole as [$demoId, $name, $role]) {
            $users[] = [
                'demo_id' => $demoId,
                'name' => $name,
                'email' => $demoId.'@demo.smangunlib.test',
                'password' => bcrypt('Demo@1234'),
                'roles' => [$role],
                'demo_password' => 'Demo@1234', // HANYA DEVELOPMENT/DEMO
            ];
        }

        // Siswa & guru tambahan untuk data peminjaman yang lebih ramai.
        for ($i = 1; $i <= 4; $i++) {
            $users[] = [
                'demo_id' => "demo_user_siswa_{$i}",
                'name' => $faker->name(),
                'email' => "siswa{$i}@demo.smangunlib.test",
                'password' => bcrypt('Demo@1234'),
                'roles' => ['siswa'],
                'demo_password' => 'Demo@1234',
            ];
        }
        for ($i = 1; $i <= 2; $i++) {
            $users[] = [
                'demo_id' => "demo_user_guru_{$i}",
                'name' => $faker->name(),
                'email' => "guru{$i}@demo.smangunlib.test",
                'password' => bcrypt('Demo@1234'),
                'roles' => ['guru'],
                'demo_password' => 'Demo@1234',
            ];
        }

        return $users;
    }

    private function anggota($faker): array
    {
        $anggota = [];
        $tipe = ['siswa', 'guru', 'tendik'];
        // Relasi ke user demo siswa/guru
        $map = [
            'siswa' => ['demo_user_siswa', 'demo_user_siswa_1', 'demo_user_siswa_2', 'demo_user_siswa_3', 'demo_user_siswa_4'],
            'guru' => ['demo_user_guru', 'demo_user_guru_1', 'demo_user_guru_2'],
            'tendik' => ['demo_user_tendik'],
        ];
        $idx = 1;
        foreach ($tipe as $t) {
            foreach ($map[$t] as $userDemoId) {
                $anggota[] = [
                    'demo_id' => sprintf('demo_anggota_%03d', $idx),
                    'user_demo_id' => $userDemoId,
                    'nomor_anggota' => sprintf('AGT-%03d', $idx),
                    'tipe_anggota' => $t,
                    'no_identitas' => $faker->numerify($t === 'siswa' ? '##########' : '################'),
                    'jenis_kelamin' => $faker->randomElement(['L', 'P']),
                    'tempat_lahir' => $faker->city(),
                    'tanggal_lahir' => $faker->dateTimeBetween('-25 years', '-10 years')->format('Y-m-d'),
                    'alamat' => $faker->address(),
                    'no_telepon' => $faker->phoneNumber(),
                    'status' => 'aktif',
                    'foto' => null,
                    'masa_berlaku_sampai' => now()->addYear()->format('Y-m-d'),
                ];
                $idx++;
            }
        }
        // Anggota tanpa user akun
        for ($i = $idx; $i <= $idx + 6; $i++) {
            $anggota[] = [
                'demo_id' => sprintf('demo_anggota_%03d', $i),
                'user_demo_id' => null,
                'nomor_anggota' => sprintf('AGT-%03d', $i),
                'tipe_anggota' => $faker->randomElement(['siswa', 'siswa', 'guru']),
                'no_identitas' => $faker->numerify('################'),
                'jenis_kelamin' => $faker->randomElement(['L', 'P']),
                'tempat_lahir' => $faker->city(),
                'tanggal_lahir' => $faker->dateTimeBetween('-25 years', '-10 years')->format('Y-m-d'),
                'alamat' => $faker->address(),
                'no_telepon' => $faker->phoneNumber(),
                'status' => 'aktif',
                'foto' => null,
                'masa_berlaku_sampai' => now()->addYear()->format('Y-m-d'),
            ];
        }

        return $anggota;
    }

    private function loans($faker, int $count, int $eksCount): array
    {
        $loans = [];
        $details = [];
        $denda = [];
        $now = now();
        $dendaPerHari = 2000;

        for ($i = 1; $i <= $count; $i++) {
            $memberIdx = (($i - 1) % 12) + 1;
            $anggotaDemoId = sprintf('demo_anggota_%03d', $memberIdx);
            $eksIdx = (($i * 3) % max($eksCount, 1)) + 1;
            $eksemplarDemoId = sprintf('demo_eksemplar_%04d_1', $eksIdx);
            $tanggalPinjam = $now->copy()->subDays(($i * 5) % 45);
            $dueDate = $tanggalPinjam->copy()->addDays(7);
            $userDemoIds = ['demo_user_pustakawan'];

            $mode = 'active';
            if ($i % 10 === 0) {
                $mode = 'overdue';
            } elseif ($i % 8 === 0) {
                $mode = 'due_soon';
            } elseif ($i % 5 === 0) {
                $mode = 'returned';
            } elseif ($i % 6 === 0) {
                $mode = 'returned_fined';
            } elseif ($i % 12 === 0) {
                $mode = 'cancelled';
            }

            $status = 'borrowed';
            $peminjaman = [
                'demo_id' => sprintf('demo_peminjaman_%04d', $i),
                'nomor_transaksi' => sprintf('SMG-PJ-%04d', $i),
                'anggota_demo_id' => $anggotaDemoId,
                'user_demo_id' => null,
                'requested_by_demo_id' => $userDemoIds[0],
                'processed_by_demo_id' => null,
                'tanggal_pinjam' => $tanggalPinjam->format('Y-m-d'),
                'due_date' => $dueDate->format('Y-m-d'),
                'status' => $status,
                'perpanjangan_count' => $i % 9 === 0 ? 1 : 0,
                'keterangan' => null,
                'requested_at' => $tanggalPinjam->copy()->subDays(1)->format('Y-m-d H:i:s'),
                'approved_at' => $tanggalPinjam->copy()->subHours(2)->format('Y-m-d H:i:s'),
                'ready_at' => $tanggalPinjam->copy()->subHour()->format('Y-m-d H:i:s'),
                'borrowed_at' => $tanggalPinjam->format('Y-m-d H:i:s'),
                'rejected_at' => null,
                'rejected_reason' => null,
            ];

            $detailStatus = 'dipinjam';
            $tanggalKembali = null;
            $kondisi = null;

            if ($mode === 'returned' || $mode === 'returned_fined') {
                $status = 'returned';
                $peminjaman['status'] = $status;
                $tanggalKembali = $dueDate->copy()->subDays(($i * 2) % 4)->format('Y-m-d');
                $detailStatus = 'dikembalikan';
                $kondisi = 'baik';
                $dendaJumlah = 0;
                if ($mode === 'returned_fined') {
                    $terlambat = ($i % 7) + 1;
                    $tanggalKembali = $dueDate->copy()->addDays($terlambat)->format('Y-m-d');
                    $dendaJumlah = $terlambat * $dendaPerHari;
                    $denda[] = [
                        'demo_id' => sprintf('demo_denda_%04d', $i),
                        'detail_peminjaman_demo_id' => sprintf('demo_detail_%04d', $i),
                        'anggota_demo_id' => $anggotaDemoId,
                        'jumlah_hari_terlambat' => $terlambat,
                        'tarif_per_hari' => $dendaPerHari,
                        'total_denda' => $dendaJumlah,
                        'status_pembayaran' => $i % 15 === 0 ? 'waived' : ($i % 20 === 0 ? 'lunas' : 'belum_lunas'),
                        'tanggal_bayar' => $i % 20 === 0 ? $now->copy()->subDays(3)->format('Y-m-d H:i:s') : null,
                        'user_demo_id' => 'demo_user_pustakawan',
                        'alasan_waive' => $i % 15 === 0 ? 'Pertimbangan siswa berprestasi' : null,
                    ];
                }
            }

            if ($mode === 'overdue') {
                $status = 'overdue';
                $peminjaman['status'] = $status;
                $peminjaman['due_date'] = $now->copy()->subDays(($i % 6) + 1)->format('Y-m-d');
            }

            if ($mode === 'due_soon') {
                $peminjaman['due_date'] = $now->copy()->addDays(($i % 3) + 1)->format('Y-m-d');
            }

            if ($mode === 'cancelled') {
                $status = 'rejected';
                $peminjaman['status'] = $status;
                $peminjaman['rejected_at'] = $tanggalPinjam->copy()->addHours(4)->format('Y-m-d H:i:s');
                $peminjaman['rejected_reason'] = 'Koleksi sedang diproses ulang';
                $peminjaman['approved_at'] = null;
                $peminjaman['ready_at'] = null;
                $peminjaman['borrowed_at'] = null;
            }

            $details[] = [
                'demo_id' => sprintf('demo_detail_%04d', $i),
                'peminjaman_demo_id' => $peminjaman['demo_id'],
                'eksemplar_demo_id' => $eksemplarDemoId,
                'tanggal_kembali' => $tanggalKembali,
                'kondisi_kembali' => $kondisi,
                'status' => $detailStatus,
            ];

            unset($peminjaman['user_demo_id']);
            $peminjaman['requested_by_demo_id'] = $peminjaman['requested_by_demo_id'];
            $loans[] = $peminjaman;
        }

        return ['loans' => $loans, 'details' => $details, 'denda' => $denda];
    }

    private function reservasi($faker, int $memberCount, int $bookCount): array
    {
        $res = [];
        for ($i = 1; $i <= 15; $i++) {
            $bookingDate = $faker->dateTimeBetween('-10 days', '+3 days');
            $res[] = [
                'demo_id' => sprintf('demo_reservasi_%03d', $i),
                'anggota_demo_id' => sprintf('demo_anggota_%03d', (($i * 3) % $memberCount) + 1),
                'buku_demo_id' => sprintf('demo_buku_%04d', (($i * 7) % $bookCount) + 1),
                'tanggal_reservasi' => $bookingDate->format('Y-m-d'),
                'tanggal_kadaluarsa' => (clone $bookingDate)->modify('+7 days')->format('Y-m-d'),
                'status' => $i % 12 === 0 ? 'batal' : 'menunggu',
            ];
        }

        return $res;
    }

    private function landingContents($faker): array
    {
        $contents = [];
        $specs = [
            ['hero', 'Membaca Membuka Jendela Dunia', 1],
            ['banner', 'Selamat Datang di Perpustakaan SMANGUNLIB', 2],
            ['berita', 'Kegiatan Bulan Bahasa dan Sastra', 3, 'Kegiatan'],
            ['berita', 'Perpustakaan Raih Akreditasi A', 4, 'Prestasi'],
            ['berita', 'Donasi Buku dari Alumni', 5, 'Kegiatan'],
            ['artikel', 'Tips Memilih Buku Bacaan Bermutu', 6, 'Artikel'],
            ['artikel', 'Cara Efektif Membangun Kebiasaan Membaca', 7, 'Artikel'],
            ['artikel', 'Digitalisasi Koleksi Perpustakaan', 8, 'Artikel'],
            ['pengumuman', 'Jadwal Layanan Perpustakaan Libur Hari Raya', 9],
            ['pengumuman', 'Pemeliharaan Sistem OPAC', 10],
            ['sop', 'SOP Peminjaman Buku', 11],
            ['sop', 'SOP Pengembalian Buku', 12],
            ['tata_tertib', 'Tata Tertib Perpustakaan', 13],
            ['struktur', 'Struktur Organisasi Perpustakaan', 14],
            ['info', 'Lokasi dan Jam Layanan', 15],
            ['info', 'Fasilitas Perpustakaan', 16],
        ];

        foreach ($specs as $i => [$type, $title, $sort]) {
            $contents[] = [
                'demo_id' => sprintf('demo_content_%03d', $i + 1),
                'type' => $type,
                'title' => $title,
                'slug' => Str::slug($title),
                'subtitle' => $type === 'hero' ? 'Perpustakaan digital untuk seluruh warga sekolah' : null,
                'body' => $faker->paragraphs(3, true),
                'description' => $faker->sentence(),
                'category' => $specs[$i][3] ?? null,
                'icon' => null,
                'image' => null,
                'attachment' => null,
                'video_url' => null,
                'button_text' => $type === 'hero' ? 'Jelajahi Koleksi' : null,
                'button_url' => $type === 'hero' ? route('opac.index', [], false) : null,
                'author' => 'Perpustakaan SMANGUNLIB',
                'content_date' => $faker->dateTimeBetween('-8 months', 'now')->format('Y-m-d'),
                'published_at' => now()->subDays($i * 5)->format('Y-m-d H:i:s'),
                'status' => 'published',
                'sort_order' => $sort,
                'seo_title' => null,
                'seo_description' => null,
                'metadata' => null,
            ];
        }

        return $contents;
    }

    private function landingMenus(): array
    {
        return [
            ['demo_id' => 'demo_menu_home', 'parent_id' => null, 'name' => 'Beranda', 'url' => '/', 'icon' => 'home', 'sort_order' => 1, 'is_active' => true],
            ['demo_id' => 'demo_menu_opac', 'parent_id' => null, 'name' => 'OPAC', 'url' => '/opac', 'icon' => 'search', 'sort_order' => 2, 'is_active' => true],
            ['demo_id' => 'demo_menu_tentang', 'parent_id' => null, 'name' => 'Tentang', 'url' => '/tentang', 'icon' => 'info', 'sort_order' => 3, 'is_active' => true],
            ['demo_id' => 'demo_menu_kontak', 'parent_id' => null, 'name' => 'Kontak', 'url' => '/kontak', 'icon' => 'phone', 'sort_order' => 4, 'is_active' => true],
        ];
    }

    private function dokumen($faker): array
    {
        $docs = [];
        $list = [
            ['SOP Layanan Perpustakaan', 'sop'],
            ['Tata Tertib Perpustakaan', 'tata_tertib'],
            ['Panduan OPAC', 'panduan'],
            ['Formulir Keanggotaan', 'formulir'],
            ['Rencana Kerja Tahunan', 'laporan'],
            ['Profil Perpustakaan', 'profil'],
        ];
        foreach ($list as $i => [$judul, $kat]) {
            $docs[] = [
                'demo_id' => sprintf('demo_dokumen_%02d', $i + 1),
                'judul' => $judul,
                'deskripsi' => $faker->sentence(),
                'kategori_dokumen' => $kat,
                'versi' => '1.'.$i,
                'file_path' => 'demo/documents/'.Str::slug($judul).'.pdf',
                'tipe_file' => 'application/pdf',
                'ukuran_file' => $faker->numberBetween(150, 900),
                'status' => 'aktif',
                'masa_berlaku_sampai' => now()->addYear()->format('Y-m-d'),
                'user_demo_id' => null,
                'parent_id' => null,
            ];
        }

        return $docs;
    }

    private function programs($faker): array
    {
        $list = [
            ['Gerakan Literasi Sekolah', 120],
            ['Satu Siswa Satu Buku', 100],
            ['Pojok Baca Kelas', 80],
            ['Lomba Resensi Buku', 60],
        ];
        $programs = [];
        foreach ($list as $i => [$nama, $target]) {
            $programs[] = [
                'demo_id' => sprintf('demo_program_%02d', $i + 1),
                'nama_program' => $nama,
                'periode_mulai' => now()->startOfYear()->format('Y-m-d'),
                'periode_selesai' => now()->endOfYear()->format('Y-m-d'),
                'deskripsi' => $faker->paragraph(),
                'target_baca' => $target,
                'status' => 'aktif',
            ];
        }

        return $programs;
    }

    private function peserta($faker, int $programCount, int $memberCount): array
    {
        // Pasangan (program, anggota) harus unik (constrained di tabel).
        // Kombinasi program 4 x anggota 14 = 56; ambil 40 pertama secara deterministik.
        $peserta = [];
        $i = 0;
        for ($p = 1; $p <= $programCount && $i < 40; $p++) {
            for ($a = 1; $a <= $memberCount && $i < 40; $a++) {
                $i++;
                $peserta[] = [
                    'demo_id' => sprintf('demo_peserta_%03d', $i),
                    'program_demo_id' => sprintf('demo_program_%02d', $p),
                    'anggota_demo_id' => sprintf('demo_anggota_%03d', $a),
                    'total_poin' => $faker->numberBetween(10, 200),
                    'status' => 'aktif',
                    'tanggal_daftar' => $faker->dateTimeBetween('-6 months', 'now')->format('Y-m-d'),
                ];
            }
        }

        return $peserta;
    }

    private function visits($faker): array
    {
        $visits = [];
        for ($i = 1; $i <= 300; $i++) {
            $visits[] = [
                'demo_id' => sprintf('demo_visit_%04d', $i),
                'visitor_token' => (string) Str::uuid(),
                'visited_date' => $faker->dateTimeBetween('-90 days', 'now')->format('Y-m-d H:i:s'),
                'user_agent' => $faker->randomElement(['Mozilla/5.0 (Windows NT 10.0; Win64; x64)', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5)', 'Mozilla/5.0 (Linux; Android 14)']),
            ];
        }

        return $visits;
    }

    private function inventaris($faker): array
    {
        $inv = [];
        $list = [
            ['Meja Baca', 'Meubelair'], ['Kursi Lipat', 'Meubelair'], ['Rak Laptop', 'Elektronik'],
            ['Proyektor', 'Elektronik'], ['AC Split', 'Elektronik'], ['Papan Tulis', 'Alat Peraga'],
            ['Globe', 'Alat Peraga'], ['Scanner', 'Elektronik'], ['Lemari Arsip', 'Meubelair'], ['Kipas Angin', 'Elektronik'],
        ];
        foreach ($list as $i => [$nama, $kat]) {
            $inv[] = [
                'demo_id' => sprintf('demo_inventaris_%02d', $i + 1),
                'nomor_inventaris' => sprintf('INV-%04d', $i + 1),
                'nama_barang' => $nama,
                'kategori_barang' => $kat,
                'jumlah' => $faker->numberBetween(1, 30),
                'kondisi' => 'baik',
                'tahun_pengadaan' => $faker->numberBetween(2018, 2025),
                'sumber_dana' => $faker->randomElement(['APBD', 'BOS', 'Hibah', 'Swadaya']),
                'keterangan' => null,
            ];
        }

        return $inv;
    }
}
