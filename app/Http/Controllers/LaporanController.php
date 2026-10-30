<?php

namespace App\Http\Controllers;

use App\Exports\LaporanExport;
use App\Models\Anggota;
use App\Models\Buku;
use App\Models\BukuTamu;
// Models
use App\Models\Denda;
use App\Models\DokumenAdministrasi;
use App\Models\Inventaris;
use App\Models\Kategori;
use App\Models\Peminjaman;
use App\Models\ProgramLiterasi;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class LaporanController extends Controller
{
    public function index()
    {
        // BUG-412: sediakan opsi filter kategori per tipe laporan.
        // Kategori buku bersumber dari DB; sisanya enum domain statis.
        $filterOptions = [
            'koleksi' => Kategori::orderBy('nama_kategori')->pluck('nama_kategori', 'id')->all(),
            'anggota' => ['siswa' => 'Siswa', 'guru' => 'Guru', 'staff' => 'Staff', 'umum' => 'Umum'],
            'denda' => ['belum_lunas' => 'Belum Lunas', 'lunas' => 'Lunas'],
            'pengunjung' => ['siswa' => 'Siswa', 'guru' => 'Guru', 'umum' => 'Umum'],
            'inventaris' => ['baik' => 'Baik', 'rusak_ringan' => 'Rusak Ringan', 'rusak_berat' => 'Rusak Berat'],
            'literasi' => ['aktif' => 'Aktif', 'selesai' => 'Selesai', 'draft' => 'Draft'],
        ];

        return view('laporan.index', compact('filterOptions'));
    }

    /**
     * Tipe laporan valid beserta apakah butuh rentang tanggal wajib
     * (BUG-PERF-402: cegah query unbounded pada dataset transaksional besar).
     *
     * @var array<string, bool>
     */
    private const TIPE_LAPORAN = [
        'koleksi' => false,
        'anggota' => false,
        'peminjaman' => true,
        'denda' => true,
        'pengunjung' => true,
        'inventaris' => false,
        'literasi' => false,
        'evaluasi' => true,
    ];

    public function generate(Request $request)
    {
        // BUG-410 & BUG-411: validasi tipe & tanggal server-side.
        $validated = $request->validate([
            'tipe_laporan' => ['required', 'string', 'in:'.implode(',', array_keys(self::TIPE_LAPORAN))],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'kategori' => ['nullable', 'string', 'max:100'],
            'export' => ['nullable', 'in:excel,pdf,print'],
        ]);

        $tipe = $validated['tipe_laporan'];

        // BUG-407: export sensitif (denda/anggota mengandung PII) butuh permission
        // export. `menu` middleware memakai $user->can(), samakan di sini.
        if ($request->filled('export') && ! $request->user()->can('laporan.export_pdf')) {
            abort(403, 'Anda tidak memiliki izin untuk mengekspor laporan.');
        }

        $start = ! empty($validated['start_date']) ? Carbon::parse($validated['start_date'])->startOfDay() : null;
        $end = ! empty($validated['end_date']) ? Carbon::parse($validated['end_date'])->endOfDay() : null;
        $kategori = $validated['kategori'] ?? null;

        // BUG-PERF-402: tipe transaksional wajib punya rentang tanggal.
        if (self::TIPE_LAPORAN[$tipe] && (! $start || ! $end)) {
            return back()
                ->withErrors(['start_date' => 'Laporan '.$tipe.' membutuhkan rentang tanggal (start_date & end_date).'])
                ->withInput();
        }

        $data = [];
        $chartData = [];
        $judulLaporan = 'Laporan';

        switch ($tipe) {
            case 'koleksi':
                $judulLaporan = 'Laporan Koleksi Buku';
                $query = Buku::withCount('eksemplar');
                if ($kategori) {
                    // Buku<->Kategori adalah belongsToMany (pivot buku_kategori),
                    // bukan kolom kategori_id. Filter via relasi.
                    $query->whereHas('kategori', fn ($q) => $q->where('kategori.id', $kategori));
                }
                if ($start && $end) {
                    $query->whereBetween('created_at', [$start, $end]);
                }
                $data = $query->get();
                break;

            case 'anggota':
                $judulLaporan = 'Laporan Anggota Perpustakaan';
                $query = Anggota::with('user');
                if ($kategori) {
                    $query->where('tipe_anggota', $kategori);
                }
                if ($start && $end) {
                    $query->whereBetween('created_at', [$start, $end]);
                }
                $data = $query->get();
                break;

            case 'peminjaman':
                $judulLaporan = 'Laporan Peminjaman Buku';
                // BUG-22-001: laporan harus memakai status kanonik yang benar-benar
                // ditulis PermohonanService (borrowed/returned/overdue) + legacy lama.
                // Exclude workflow non-transaksi (draft/waiting_approval/approved/
                // ready_for_pickup/rejected/cancelled).
                $query = Peminjaman::with(['anggota.user'])
                    ->whereIn('status', [
                        Peminjaman::STATUS_BORROWED,
                        Peminjaman::STATUS_RETURNED,
                        Peminjaman::STATUS_OVERDUE,
                        Peminjaman::STATUS_LEGACY_DIPINJAM,
                        Peminjaman::STATUS_LEGACY_DIKEMBALIKAN,
                        Peminjaman::STATUS_LEGACY_TERLAMBAT,
                    ]);
                if ($start && $end) {
                    $query->whereBetween('tanggal_pinjam', [$start, $end]);
                }
                $data = $query->get();
                break;

            case 'denda':
                $judulLaporan = 'Laporan Denda Sirkulasi';
                $query = Denda::with(['peminjaman.anggota.user']);
                if ($kategori) {
                    $query->where('status_pembayaran', $kategori);
                } // lunas/belum_lunas
                if ($start && $end) {
                    $query->whereBetween('created_at', [$start, $end]);
                }
                $data = $query->get();
                break;

            case 'pengunjung':
                $judulLaporan = 'Laporan Pengunjung (Buku Tamu)';
                $query = BukuTamu::query();
                if ($kategori) {
                    $query->where('tipe_pengunjung', $kategori);
                }
                if ($start && $end) {
                    $query->whereBetween('tanggal_kunjungan', [$start, $end]);
                }
                $data = $query->get();
                break;

            case 'inventaris':
            case 'sarana_prasarana':
                $judulLaporan = 'Laporan Inventaris & Sarana Prasarana';
                $query = Inventaris::query();
                if ($kategori) {
                    $query->where('kondisi', $kategori);
                } // baik/rusak dll
                $data = $query->get(); // Biasanya inventaris tidak difilter tgl karena aset berjalan
                break;

            case 'literasi':
                $judulLaporan = 'Laporan Program Literasi (GLS)';
                $query = ProgramLiterasi::withCount(['peserta', 'dokumentasi']);
                if ($kategori) {
                    $query->where('status', $kategori);
                }
                if ($start && $end) {
                    $query->whereBetween('periode_mulai', [$start, $end]);
                }
                $data = $query->get();
                break;

            case 'evaluasi':
                $judulLaporan = 'Laporan Evaluasi & Dokumen';
                $query = DokumenAdministrasi::where('kategori_dokumen', 'Evaluasi')->with('uploader');
                if ($start && $end) {
                    $query->whereBetween('created_at', [$start, $end]);
                }
                $data = $query->get();
                break;
        }

        // Export Actions
        if ($request->has('export')) {
            if ($request->export == 'excel') {
                return Excel::download(new LaporanExport($tipe, $data, $judulLaporan, $start, $end), str_replace(' ', '_', $judulLaporan).'.xlsx');
            }
            if ($request->export == 'pdf' || $request->export == 'print') {
                return view('laporan.print', compact('data', 'tipe', 'judulLaporan', 'start', 'end'));
            }
        }

        return view('laporan.hasil', compact('data', 'tipe', 'judulLaporan', 'start', 'end'));
    }
}
