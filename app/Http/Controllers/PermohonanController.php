<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProsesPengembalianRequest;
use App\Http\Requests\StorePermohonanRequest;
use App\Http\Requests\UpdatePermohonanStatusRequest;
use App\Models\Buku;
use App\Models\Eksemplar;
use App\Models\Peminjaman;
use App\Models\Setting;
use App\Services\DashboardService;
use App\Services\LoanNotificationService;
use App\Services\PermohonanService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Yajra\DataTables\Facades\DataTables;

class PermohonanController extends Controller
{
    public function __construct(
        private PermohonanService $service,
        private LoanNotificationService $loanNotificationService,
        private DashboardService $dashboardService,
    ) {}

    // =====================================================================
    // Siswa: Browse & Cart
    // =====================================================================

    public function katalog(Request $request): View
    {
        $query = Buku::with(['kategori', 'eksemplar'])
            ->where('is_digital', false);

        if ($request->filled('q')) {
            $keyword = $request->input('q');
            $query->where(function ($q) use ($keyword) {
                $q->where('judul', 'LIKE', "%{$keyword}%")
                    ->orWhere('pengarang', 'LIKE', "%{$keyword}%")
                    ->orWhere('isbn', 'LIKE', "%{$keyword}%");
            });
        }

        if ($request->filled('kategori')) {
            $query->whereHas('kategori', function ($q) use ($request) {
                $q->where('slug', $request->input('kategori'));
            });
        }

        $bukuList = $query->paginate(12)->withQueryString();

        return view('permohonan.katalog', [
            'bukuList' => $bukuList,
            'cartCount' => count($this->service->getCart()),
        ]);
    }

    public function detailBuku(int $id): View
    {
        $buku = Buku::with(['kategori', 'eksemplar', 'rakLokasi'])->findOrFail($id);

        return view('permohonan.detail-buku', [
            'buku' => $buku,
            'inCart' => in_array($id, $this->service->getCart()),
            'cartCount' => count($this->service->getCart()),
        ]);
    }

    public function cartAdd(Request $request): RedirectResponse
    {
        $request->validate(['buku_id' => 'required|exists:buku,id']);

        $this->service->addToCart($request->input('buku_id'));

        return back()->with('success', 'Buku ditambahkan ke keranjang.');
    }

    public function cartRemove(int $bukuId): RedirectResponse
    {
        $this->service->removeFromCart($bukuId);

        return back()->with('success', 'Buku dikeluarkan dari keranjang.');
    }

    public function cartView(): View
    {
        $this->loanNotificationService->syncForUser(auth()->user());
        $items = $this->service->getCartItems();

        $anggota = auth()->user()->anggota;
        $validationErrors = $anggota
            ? $this->service->validateAnggota($anggota, $items->count())
            : ['Akun belum terhubung dengan data anggota.'];

        return view('permohonan.cart', [
            'items' => $items,
            'cartCount' => $items->count(),
            'validationErrors' => $validationErrors,
            'memberStats' => $this->dashboardService->getMemberStatCards(auth()->user()),
        ]);
    }

    // =====================================================================
    // Siswa: Submit / Cancel / History
    // =====================================================================

    public function submit(StorePermohonanRequest $request): RedirectResponse
    {
        $bukuIds = $this->service->getCart();

        try {
            $peminjaman = $this->service->submitRequest(
                auth()->user(),
                $bukuIds,
                $request->input('keterangan')
            );

            return redirect()
                ->route('permohonan.riwayat')
                ->with('success', "Permohonan {$peminjaman->nomor_transaksi} berhasil dikirim.");
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function cancel(string $id): RedirectResponse
    {
        $peminjaman = Peminjaman::findOrFail($id);
        $this->authorize('cancel', $peminjaman);

        try {
            $this->service->cancelRequest($peminjaman);

            return back()->with('success', 'Permohonan dibatalkan.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function riwayat(Request $request): View
    {
        $this->loanNotificationService->syncForUser(auth()->user());
        $riwayat = Peminjaman::with(['detailPeminjaman.buku', 'detailPeminjaman.eksemplar.buku', 'detailPeminjaman.denda'])
            ->where('anggota_id', auth()->user()->anggota?->id)
            ->latest()
            ->paginate(10);

        $cartCount = count($this->service->getCart());

        return view('permohonan.riwayat', [
            'riwayat' => $riwayat,
            'cartCount' => $cartCount,
        ]);
    }

    public function show(string $id): View
    {
        $peminjaman = Peminjaman::with([
            'anggota.user',
            'detailPeminjaman.buku',
            'pemohon',
        ])->findOrFail($id);

        $this->authorize('view', $peminjaman);

        return view('permohonan.detail', [
            'peminjaman' => $peminjaman,
            'cartCount' => count($this->service->getCart()),
        ]);
    }

    // =====================================================================
    // Admin: Dashboard, Approve, Reject, Ready, Handover, Return, Renew, Print
    // =====================================================================

    public function adminIndex(Request $request)
    {
        if ($request->ajax()) {
            $query = Peminjaman::with(['anggota.user', 'pemohon', 'detailPeminjaman.buku'])
                ->when($request->filled('status'), function ($q) use ($request) {
                    $q->where('status', $request->input('status'));
                })
                ->latest();

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('peminjam', function ($row) {
                    return '<strong>'.($row->anggota->user->name ?? '-').'</strong><br>'
                        .'<small>'.$row->anggota->nomor_anggota.'</small>';
                })
                ->addColumn('jumlah_buku', function ($row) {
                    return $row->detailPeminjaman->count();
                })
                ->addColumn('tiket', function ($row) {
                    return $row->nomor_transaksi;
                })
                ->addColumn('tanggal', function ($row) {
                    return optional($row->requested_at)->format('d/m/Y H:i') ?? '-';
                })
                ->addColumn('status_badge', function ($row) {
                    return '<span class="badge '.$row->status_badge_class.' rounded-pill px-3">'
                        .$row->status_label.'</span>';
                })
                ->addColumn('action', function ($row) {
                    $btn = '<div class="btn-group">';

                    if (user_can('permohonan.admin.approve') && in_array($row->status, [
                        Peminjaman::STATUS_WAITING_APPROVAL,
                        Peminjaman::STATUS_APPROVED,
                        Peminjaman::STATUS_READY_FOR_PICKUP,
                    ])) {
                        $btn .= '<a href="'.route('permohonan.admin.review', $row->id).'" class="btn btn-sm btn-primary text-white" title="Tinjau"><i class="fa-solid fa-eye"></i></a>';
                    }

                    if (user_can('permohonan.admin.approve') && ($row->status === Peminjaman::STATUS_BORROWED || $row->status === Peminjaman::STATUS_OVERDUE)) {
                        $btn .= '<a href="'.route('permohonan.admin.pengembalian.form', $row->nomor_transaksi).'" class="btn btn-sm btn-success text-white" title="Proses Pengembalian"><i class="fa-solid fa-right-left"></i></a>';
                        if ($row->perpanjangan_count < 1 && Carbon::now()->startOfDay()->lte($row->due_date)) {
                            $btn .= '<button type="button" class="btn btn-sm btn-warning text-white btn-perpanjang" data-id="'.$row->id.'" title="Perpanjang"><i class="fa-solid fa-clock-rotate-left"></i></button>';
                        }
                    }

                    $btn .= '<a href="'.route('permohonan.show', $row->id).'" class="btn btn-sm btn-secondary text-white" title="Detail"><i class="fa-solid fa-circle-info"></i></a>';
                    $btn .= '<a href="'.route('permohonan.admin.cetak_struk', $row->id).'" target="_blank" class="btn btn-sm btn-dark text-white" title="Cetak Bukti"><i class="fa-solid fa-print"></i></a>';
                    $btn .= '</div>';

                    return $btn;
                })
                ->rawColumns(['peminjam', 'status_badge', 'action'])
                ->make(true);
        }

        $stats = [
            'menunggu' => Peminjaman::menungguPersetujuan()->count(),
            'disetujui' => Peminjaman::disetujui()->count(),
            'siap_diambil' => Peminjaman::siapDiambil()->count(),
            'sedang_dipinjam' => Peminjaman::dipinjam()->count(),
            'terlambat' => Peminjaman::terlambat()->count(),
        ];

        return view('permohonan.admin-index', compact('stats'));
    }

    public function review(int $id): View
    {
        $peminjaman = Peminjaman::with([
            'anggota.user',
            'pemohon',
            'detailPeminjaman.buku.eksemplar',
        ])->findOrFail($id);

        $this->authorize('view', $peminjaman);

        $validationErrors = [];
        if ($peminjaman->status === Peminjaman::STATUS_WAITING_APPROVAL) {
            $validationErrors = $this->service->validateAnggota(
                $peminjaman->anggota,
                $peminjaman->detailPeminjaman->count()
            );

            $availErrors = $this->service->validateKetersediaanBuku(
                $peminjaman->detailPeminjaman->pluck('buku_id')->toArray()
            );
            $validationErrors = array_merge($validationErrors, $availErrors);
        }

        return view('permohonan.review', [
            'peminjaman' => $peminjaman,
            'validationErrors' => $validationErrors,
        ]);
    }

    public function approve(int $id): RedirectResponse
    {
        $peminjaman = Peminjaman::findOrFail($id);
        $this->authorize('approve', $peminjaman);

        try {
            $this->service->approve($peminjaman, auth()->user());

            return back()->with('success', 'Permohonan disetujui.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function reject(UpdatePermohonanStatusRequest $request, int $id): RedirectResponse
    {
        $peminjaman = Peminjaman::findOrFail($id);
        $this->authorize('reject', $peminjaman);

        try {
            $this->service->reject($peminjaman, auth()->user(), $request->input('rejected_reason'));

            return back()->with('success', 'Permohonan ditolak.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function readyForPickup(int $id): RedirectResponse
    {
        $peminjaman = Peminjaman::findOrFail($id);
        $this->authorize('readyForPickup', $peminjaman);

        try {
            $this->service->readyForPickup($peminjaman, auth()->user());

            return back()->with('success', 'Buku siap diambil oleh peminjam.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function handoverForm(int $id): View
    {
        $peminjaman = Peminjaman::with([
            'anggota.user',
            'detailPeminjaman.buku.eksemplar',
            'detailPeminjaman.requestedEksemplar',
        ])->findOrFail($id);
        $this->authorize('handover', $peminjaman);

        // Build available eksemplar options per buku
        $bukuOptions = [];
        foreach ($peminjaman->detailPeminjaman as $detail) {
            $bukuOptions[$detail->id] = Eksemplar::where('buku_id', $detail->buku_id)
                ->where(function ($query) use ($detail): void {
                    $query->where('status_sirkulasi', 'tersedia')
                        ->orWhere(function ($reserved) use ($detail): void {
                            $reserved->where('id', $detail->requested_eksemplar_id)
                                ->where('status_sirkulasi', 'dipesan');
                        });
                })
                ->get()
                ->map(fn ($e) => [
                    'id' => $e->id,
                    'nomor_barcode' => $e->nomor_barcode,
                    'kondisi' => $e->kondisi,
                ]);
        }

        return view('permohonan.handover', [
            'peminjaman' => $peminjaman,
            'bukuOptions' => $bukuOptions,
        ]);
    }

    public function handover(UpdatePermohonanStatusRequest $request, int $id): RedirectResponse
    {
        $peminjaman = Peminjaman::findOrFail($id);
        $this->authorize('handover', $peminjaman);

        try {
            // Form sends details[detailId][eksemplar_id] => value
            $assignments = [];
            foreach ($request->input('details', []) as $detailId => $data) {
                $assignments[] = [
                    'detail_id' => (int) $detailId,
                    'eksemplar_id' => (int) ($data['eksemplar_id'] ?? 0),
                ];
            }

            $this->service->handover($peminjaman, auth()->user(), $assignments);

            return redirect()
                ->route('permohonan.admin.index')
                ->with('success', 'Buku diserahkan. Status: Dipinjam.');
        } catch (\Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function pengembalianForm(Request $request, ?string $nomor_transaksi = null): View
    {
        $nomor_transaksi = $nomor_transaksi ?: $request->string('trx')->trim()->toString();
        $peminjaman = null;
        if ($nomor_transaksi) {
            $peminjaman = Peminjaman::with(['anggota.user', 'detailPeminjaman.eksemplar.buku'])
                ->where('nomor_transaksi', $nomor_transaksi)
                ->whereIn('status', [
                    Peminjaman::STATUS_BORROWED,
                    Peminjaman::STATUS_OVERDUE,
                    Peminjaman::STATUS_LEGACY_DIPINJAM,
                    Peminjaman::STATUS_LEGACY_TERLAMBAT,
                ])
                ->first();
        }

        return view('permohonan.pengembalian', compact('peminjaman', 'nomor_transaksi'));
    }

    public function prosesPengembalian(ProsesPengembalianRequest $request, int $id): RedirectResponse
    {
        $peminjaman = Peminjaman::findOrFail($id);

        try {
            $this->service->processReturn($peminjaman, auth()->user(), $request->input('detail', []));

            return redirect()->route('permohonan.admin.index')->with('success', 'Buku berhasil dikembalikan.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal memproses pengembalian: '.$e->getMessage());
        }
    }

    public function perpanjang(int $id)
    {
        try {
            DB::beginTransaction();
            $peminjaman = Peminjaman::lockForUpdate()->findOrFail($id);

            if ($peminjaman->perpanjangan_count >= 1) {
                throw new \Exception('Batas maksimal perpanjangan sudah habis (1x).');
            }
            if (Carbon::now()->startOfDay()->gt($peminjaman->due_date)) {
                throw new \Exception('Buku sudah terlambat, tidak dapat diperpanjang. Lakukan pengembalian dan bayar denda.');
            }

            $lamaPerpanjangan = (int) (Setting::get('lama_perpanjangan') ?: 3);

            $peminjaman->update([
                'due_date' => Carbon::parse($peminjaman->due_date)->addDays($lamaPerpanjangan),
                'perpanjangan_count' => $peminjaman->perpanjangan_count + 1,
            ]);

            DB::commit();

            return response()->json(['success' => true, 'message' => "Durasi pinjaman diperpanjang +{$lamaPerpanjangan} hari."]);
        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function cetakStruk(int $id)
    {
        $peminjaman = Peminjaman::with(['anggota.user', 'detailPeminjaman.eksemplar.buku', 'pustakawan'])->findOrFail($id);

        return view('permohonan.cetak_struk', compact('peminjaman'));
    }
}
