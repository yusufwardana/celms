<?php

namespace App\Http\Controllers;

use App\Exports\DendaExport;
use App\Http\Requests\BayarDendaRequest;
use App\Http\Requests\WaiveDendaRequest;
use App\Models\Denda;
use App\Services\DendaService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Yajra\DataTables\Facades\DataTables;

class DendaController extends Controller
{
    public function __construct(
        private DendaService $dendaService
    ) {}

    /**
     * Halaman utama denda — DataTable + statistik.
     */
    public function index(Request $request)
    {
        $this->authorize('view', Denda::class);

        if ($request->ajax()) {
            $query = $this->dendaService->query();

            if ($request->filled('status')) {
                $query->where('status_pembayaran', $request->status);
            }
            if ($request->filled('tanggal_dari') && $request->filled('tanggal_sampai')) {
                $query->whereBetween('created_at', [$request->tanggal_dari, $request->tanggal_sampai]);
            }

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('anggota_info', function ($row) {
                    $nama = $row->anggota->user->name ?? '-';
                    $nomor = $row->anggota->nomor_anggota ?? '-';

                    return '<strong>'.e($nama).'</strong><br><small class="text-muted">'.e($nomor).'</small>';
                })
                ->addColumn('buku_info', function ($row) {
                    $judul = $row->detailPeminjaman->eksemplar->buku->judul ?? '-';
                    $noTransaksi = $row->detailPeminjaman->peminjaman->nomor_transaksi ?? '-';

                    return '<span>'.e($judul).'</span><br><small class="text-muted">'.e($noTransaksi).'</small>';
                })
                ->addColumn('nominal', function ($row) {
                    return 'Rp '.number_format($row->total_denda, 0, ',', '.');
                })
                ->addColumn('keterlambatan', function ($row) {
                    return $row->jumlah_hari_terlambat.' hari';
                })
                ->addColumn('status_badge', function ($row) {
                    return match ($row->status_pembayaran) {
                        'lunas' => '<span class="badge bg-success-subtle text-success rounded-pill px-3">Lunas</span>',
                        'waived' => '<span class="badge bg-info-subtle text-info rounded-pill px-3">Dibebaskan</span>',
                        default => '<span class="badge bg-danger-subtle text-danger rounded-pill px-3">Belum Lunas</span>',
                    };
                })
                ->addColumn('action', function ($row) {
                    $btn = '<div class="btn-group">';
                    $btn .= '<a href="'.route('sirkulasi.denda.show', $row->id).'" class="btn btn-sm btn-outline-primary" title="Detail"><i class="fa-solid fa-eye"></i></a>';
                    if ($row->status_pembayaran === 'belum_lunas' && user_can('sirkulasi.denda.approve')) {
                        $btn .= '<button type="button" class="btn btn-sm btn-success btn-bayar" data-id="'.$row->id.'" title="Bayar"><i class="fa-solid fa-check"></i></button>';
                        $btn .= '<button type="button" class="btn btn-sm btn-warning btn-waive" data-id="'.$row->id.'" title="Waive"><i class="fa-solid fa-hand-holding-heart"></i></button>';
                    }
                    $btn .= '</div>';

                    return $btn;
                })
                ->rawColumns(['anggota_info', 'buku_info', 'status_badge', 'action'])
                ->make(true);
        }

        $stats = $this->dendaService->getStatistik();

        return view('sirkulasi.denda.index', compact('stats'));
    }

    /**
     * Detail satu record denda.
     */
    public function show(Denda $denda)
    {
        $this->authorize('viewDetail', $denda);

        $denda->load([
            'anggota.user',
            'detailPeminjaman.eksemplar.buku',
            'detailPeminjaman.peminjaman',
            'pustakawan',
        ]);

        return view('sirkulasi.denda.show', compact('denda'));
    }

    /**
     * Proses pembayaran denda.
     */
    public function bayar(BayarDendaRequest $request, Denda $denda)
    {
        try {
            $this->dendaService->bayar($denda, auth()->id());

            return redirect()->route('sirkulasi.denda.index')
                ->with('success', 'Denda berhasil dilunasi.');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Waive (bebaskan) denda.
     */
    public function waive(WaiveDendaRequest $request, Denda $denda)
    {
        try {
            $this->dendaService->waive($denda, auth()->id(), $request->alasan_waive);

            return redirect()->route('sirkulasi.denda.index')
                ->with('success', 'Denda berhasil dibebaskan.');
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Export data denda ke Excel.
     */
    public function export(Request $request)
    {
        $this->authorize('exportExcel', Denda::class);

        $status = $request->query('status');
        $dari = $request->query('tanggal_dari');
        $sampai = $request->query('tanggal_sampai');

        return Excel::download(
            new DendaExport($status, $dari, $sampai),
            'denda_'.date('Y-m-d_His').'.xlsx'
        );
    }
}
