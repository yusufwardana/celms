<?php

namespace Database\Seeders;

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\BukuTamu;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DummyDashboardSeeder extends Seeder
{
    public function run(): void
    {
        $anggota = Anggota::where('status', 'aktif')->get();
        $eksemplar = Eksemplar::where('status_sirkulasi', 'tersedia')->get();
        $pustakawan = User::whereHas('roles', fn ($q) => $q->whereIn('name', ['super_admin', 'pustakawan']))
            ->first();

        if ($anggota->isEmpty() || $eksemplar->isEmpty() || ! $pustakawan) {
            $this->command->warn('Jalankan DummyAnggotaSeeder dan DummyBukuSeeder terlebih dahulu.');

            return;
        }

        $this->seedPeminjaman($anggota, $eksemplar, $pustakawan);
        $this->seedBukuTamu();
        $this->seedAuditLog($pustakawan);
    }

    private function seedPeminjaman($anggota, $eksemplar, $pustakawan): void
    {
        $today = Carbon::today();
        $usedEksemplar = [];
        $trxCounter = 1;

        $scenarios = [
            // 60 transaksi tersebar Jan-Jul 2026 (dikembalikan)
            ...array_map(fn ($i) => [
                'month' => rand(1, 6),
                'day' => rand(1, 28),
                'status_peminjaman' => 'returned',
                'status_detail' => 'dikembalikan',
            ], range(1, 60)),

            // 20 transaksi aktif (dipinjam, belum jatuh tempo)
            ...array_map(fn ($i) => [
                'month' => 7,
                'day' => rand(15, 28),
                'status_peminjaman' => 'borrowed',
                'status_detail' => 'dipinjam',
                'due_offset' => rand(3, 14),
            ], range(1, 20)),

            // 10 transaksi terlambat
            ...array_map(fn ($i) => [
                'month' => 7,
                'day' => rand(1, 10),
                'status_peminjaman' => 'overdue',
                'status_detail' => 'dipinjam',
                'due_offset' => rand(-10, -1),
            ], range(1, 10)),

            // 10 transaksi di 2025
            ...array_map(fn ($i) => [
                'year' => 2025,
                'month' => rand(1, 12),
                'day' => rand(1, 28),
                'status_peminjaman' => 'returned',
                'status_detail' => 'dikembalikan',
            ], range(1, 10)),
        ];

        foreach ($scenarios as $scenario) {
            $member = $anggota->random();
            $copy = $eksemplar->whereNotIn('id', $usedEksemplar)->random();

            if (! $copy) {
                continue;
            }

            $year = $scenario['year'] ?? 2026;
            $tanggalPinjam = Carbon::create($year, $scenario['month'], $scenario['day']);
            $dueOffset = $scenario['due_offset'] ?? 14;
            $dueDate = $dueOffset > 0
                ? $tanggalPinjam->copy()->addDays($dueOffset)
                : $today->copy()->addDays($dueOffset);

            $nomorTrx = sprintf('TRX-%s-%04d', $tanggalPinjam->format('Ymd'), $trxCounter);

            $peminjaman = Peminjaman::create([
                'nomor_transaksi' => $nomorTrx,
                'anggota_id' => $member->id,
                'user_id' => $pustakawan->id,
                'tanggal_pinjam' => $tanggalPinjam,
                'due_date' => $dueDate,
                'status' => $scenario['status_peminjaman'],
                'perpanjangan_count' => 0,
                'keterangan' => null,
            ]);

            $tanggalKembali = null;
            $kondisiKembali = null;

            if ($scenario['status_detail'] === 'dikembalikan') {
                $tanggalKembali = $tanggalPinjam->copy()->addDays(rand(5, 13));
                $kondisiKembali = 'baik';
            }

            $detail = DetailPeminjaman::create([
                'peminjaman_id' => $peminjaman->id,
                'eksemplar_id' => $copy->id,
                'tanggal_kembali' => $tanggalKembali,
                'kondisi_kembali' => $kondisiKembali,
                'status' => $scenario['status_detail'],
            ]);

            if ($scenario['status_detail'] === 'dipinjam') {
                $usedEksemplar[] = $copy->id;
                $copy->update(['status_sirkulasi' => 'dipinjam']);
            }

            // Create denda for overdue
            if ($scenario['status_detail'] === 'dipinjam' && isset($scenario['due_offset']) && $scenario['due_offset'] < 0) {
                $hariTerlambat = abs($scenario['due_offset']);
                Denda::create([
                    'detail_peminjaman_id' => $detail->id,
                    'anggota_id' => $member->id,
                    'jumlah_hari_terlambat' => $hariTerlambat,
                    'tarif_per_hari' => 1000,
                    'total_denda' => $hariTerlambat * 1000,
                    'status_pembayaran' => 'belum_lunas',
                    'tanggal_bayar' => null,
                    'user_id' => null,
                ]);
            }

            $trxCounter++;
        }
    }

    private function seedBukuTamu(): void
    {
        $today = Carbon::today();
        $tipeDistribusi = [
            'siswa' => 70,
            'guru' => 20,
            'umum' => 10,
        ];

        $tujuan = [
            'Membaca buku',
            'Meminjam buku',
            'Mengerjakan tugas',
            'Diskusi kelompok',
            'Mencari referensi',
        ];

        // Today visitors
        foreach ($tipeDistribusi as $tipe => $count) {
            for ($i = 0; $i < $count; $i++) {
                BukuTamu::create([
                    'nama' => ucfirst($tipe).' '.($i + 1),
                    'tipe_pengunjung' => $tipe,
                    'no_identitas' => strtoupper($tipe).'-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                    'tujuan_kunjungan' => $tujuan[array_rand($tujuan)],
                    'tanggal_kunjungan' => $today->copy()->addHours(rand(7, 15))->addMinutes(rand(0, 59)),
                ]);
            }
        }

        // Past 30 days visitors
        for ($day = 1; $day <= 30; $day++) {
            $date = $today->copy()->subDays($day);
            $totalVisitors = rand(40, 120);

            for ($i = 0; $i < $totalVisitors; $i++) {
                $tipe = match (true) {
                    $i < (int) ($totalVisitors * 0.7) => 'siswa',
                    $i < (int) ($totalVisitors * 0.9) => 'guru',
                    default => 'umum',
                };

                BukuTamu::create([
                    'nama' => ucfirst($tipe).' Pengunjung '.$i,
                    'tipe_pengunjung' => $tipe,
                    'no_identitas' => strtoupper($tipe).'-D'.$day.'-'.$i,
                    'tujuan_kunjungan' => $tujuan[array_rand($tujuan)],
                    'tanggal_kunjungan' => $date->copy()->addHours(rand(7, 15))->addMinutes(rand(0, 59)),
                ]);
            }
        }
    }

    private function seedAuditLog($pustakawan): void
    {
        $now = Carbon::now();

        $activities = [
            ['action' => 'created', 'model_type' => 'App\\Models\\DetailPeminjaman', 'model_id' => 1, 'after_data' => ['action' => 'Pengembalian buku Fisika Kelas XII'], 'minutes_ago' => 10],
            ['action' => 'updated', 'model_type' => 'App\\Models\\Denda', 'model_id' => 1, 'after_data' => ['action' => 'Pembayaran denda keterlambatan Rp 15.000'], 'minutes_ago' => 60],
            ['action' => 'created', 'model_type' => 'App\\Models\\Eksemplar', 'model_id' => 1, 'after_data' => ['action' => 'Menambahkan 12 eksemplar buku baru ke rak sejarah'], 'minutes_ago' => 1470],
            ['action' => 'created', 'model_type' => 'App\\Models\\Peminjaman', 'model_id' => 1, 'after_data' => ['action' => 'Peminjaman buku Laskar Pelangi'], 'minutes_ago' => 2880],
            ['action' => 'updated', 'model_type' => 'App\\Models\\Anggota', 'model_id' => 1, 'after_data' => ['action' => 'Update data anggota baru'], 'minutes_ago' => 4320],
        ];

        foreach ($activities as $activity) {
            AuditLog::create([
                'user_id' => $pustakawan->id,
                'action' => $activity['action'],
                'model_type' => $activity['model_type'],
                'model_id' => $activity['model_id'],
                'before_data' => null,
                'after_data' => $activity['after_data'],
                'ip_address' => '127.0.0.1',
                'user_agent' => 'Seeder',
                'created_at' => $now->copy()->subMinutes($activity['minutes_ago']),
            ]);
        }
    }
}
