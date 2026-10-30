<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\AuditLog;
use App\Models\BukuTamu;
use App\Models\Denda;
use App\Models\DetailPeminjaman;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    /**
     * Get stat cards data: total eksemplar, anggota, dipinjam, terlambat.
     */
    public function getStatCards(): array
    {
        $startOfMonth = Carbon::now()->startOfMonth();
        $today = Carbon::today();

        $totalEksemplar = Eksemplar::count();
        $eksemplarBulanIni = Eksemplar::where('created_at', '>=', $startOfMonth)->count();

        $totalAnggota = Anggota::where('status', 'aktif')->count();
        $anggotaBulanIni = Anggota::where('status', 'aktif')
            ->where('created_at', '>=', $startOfMonth)
            ->count();

        $bukuDipinjam = DetailPeminjaman::where('status', 'dipinjam')->count();

        $bukuTerlambat = DetailPeminjaman::where('status', 'dipinjam')
            ->whereHas('peminjaman', function ($q) use ($today) {
                $q->where('due_date', '<', $today);
            })
            ->count();

        return [
            'totalEksemplar' => $totalEksemplar,
            'eksemplarBulanIni' => $eksemplarBulanIni,
            'totalAnggota' => $totalAnggota,
            'anggotaBulanIni' => $anggotaBulanIni,
            'bukuDipinjam' => $bukuDipinjam,
            'bukuTerlambat' => $bukuTerlambat,
        ];
    }

    /**
     * Get dashboard metrics scoped to the authenticated member.
     */
    public function getMemberStatCards(User $user): array
    {
        $anggotaId = $user->anggota?->id;

        if ($anggotaId === null) {
            return [
                'bukuSaya' => 0,
                'bukuTerlambat' => 0,
                'dendaBelumLunas' => 0,
                'jumlahDendaBelumLunas' => 0,
                'permohonanAktif' => 0,
            ];
        }

        $today = Carbon::today();
        $activeDetails = DetailPeminjaman::whereHas('peminjaman', fn ($query) => $query->where('anggota_id', $anggotaId))
            ->where('status', 'dipinjam');

        return [
            'bukuSaya' => (clone $activeDetails)->count(),
            'bukuTerlambat' => (clone $activeDetails)->whereHas(
                'peminjaman',
                fn ($query) => $query->where('due_date', '<', $today)
            )->count(),
            'dendaBelumLunas' => (float) Denda::where('anggota_id', $anggotaId)
                ->where('status_pembayaran', 'belum_lunas')
                ->sum('total_denda'),
            'jumlahDendaBelumLunas' => Denda::where('anggota_id', $anggotaId)
                ->where('status_pembayaran', 'belum_lunas')
                ->count(),
            'permohonanAktif' => Peminjaman::slotKuotaAktif($anggotaId)->count(),
        ];
    }

    /**
     * Get peminjaman chart data grouped by month for a given year.
     */
    public function getPeminjamanChart(int $year): array
    {
        $driver = DB::getDriverName();
        $monthExpr = $driver === 'sqlite'
            ? "CAST(strftime('%m', tanggal_pinjam) AS INTEGER)"
            : 'MONTH(tanggal_pinjam)';

        $data = Peminjaman::select(
            DB::raw("{$monthExpr} as bulan"),
            DB::raw('COUNT(*) as total')
        )
            ->whereYear('tanggal_pinjam', $year)
            ->groupBy(DB::raw($monthExpr))
            ->pluck('total', 'bulan')
            ->toArray();

        $monthly = [];
        for ($i = 1; $i <= 12; $i++) {
            $monthly[] = $data[$i] ?? 0;
        }

        return $monthly;
    }

    /**
     * Get available years that have peminjaman data.
     */
    public function getAvailableYears(): array
    {
        $driver = DB::getDriverName();
        $yearExpr = $driver === 'sqlite'
            ? "CAST(strftime('%Y', tanggal_pinjam) AS INTEGER)"
            : 'YEAR(tanggal_pinjam)';

        $years = Peminjaman::select(DB::raw("{$yearExpr} as tahun"))
            ->distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun')
            ->toArray();

        // Always include current year
        $currentYear = (int) date('Y');
        if (! in_array($currentYear, $years)) {
            array_unshift($years, $currentYear);
        }

        return $years;
    }

    /**
     * Get pengunjung (buku tamu) data for today grouped by tipe.
     */
    public function getPengunjungHariIni(): array
    {
        $data = BukuTamu::select('tipe_pengunjung', DB::raw('COUNT(*) as total'))
            ->whereDate('tanggal_kunjungan', Carbon::today())
            ->groupBy('tipe_pengunjung')
            ->pluck('total', 'tipe_pengunjung')
            ->toArray();

        return [
            'siswa' => $data['siswa'] ?? 0,
            'guru' => $data['guru'] ?? 0,
            'umum' => $data['umum'] ?? 0,
            'total' => array_sum($data),
        ];
    }

    /**
     * Get recent peminjaman with relations for the table.
     */
    public function getPeminjamanTerbaru(int $limit = 10)
    {
        return Peminjaman::with([
            'anggota',
            'detailPeminjaman.eksemplar.buku',
        ])
            ->latest('tanggal_pinjam')
            ->limit($limit)
            ->get();
    }

    /**
     * Get recent audit log activities.
     */
    public function getAktivitasTerbaru(int $limit = 10)
    {
        return AuditLog::with('user')
            ->latest('created_at')
            ->limit($limit)
            ->get();
    }
}
