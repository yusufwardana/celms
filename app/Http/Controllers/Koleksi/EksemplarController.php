<?php

namespace App\Http\Controllers\Koleksi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Koleksi\Eksemplar\StoreEksemplarRequest;
use App\Http\Requests\Koleksi\Eksemplar\UpdateEksemplarRequest;
use App\Models\Buku;
use App\Models\Eksemplar;
use App\Services\EksemplarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EksemplarController extends Controller
{
    public function __construct(
        private readonly EksemplarService $eksemplarService
    ) {}

    public function index(Request $request, Buku $buku): View|JsonResponse
    {
        if ($request->ajax()) {
            $query = $this->eksemplarService->datatableQuery($request, $buku);

            return datatables()->eloquent($query)
                ->addIndexColumn()
                ->addColumn('tanggal_pengadaan', fn (Eksemplar $e) => $e->tanggal_pengadaan?->format('d M Y') ?? '-')
                ->addColumn('harga', fn (Eksemplar $e) => $e->harga === null ? '-' : 'Rp '.number_format((float) $e->harga, 0, ',', '.'))
                ->addColumn('kondisi', fn (Eksemplar $e) => $this->kondisiBadge($e->kondisi))
                ->addColumn('status_sirkulasi', fn (Eksemplar $e) => $this->statusBadge($e->status_sirkulasi))
                ->addColumn('action', fn (Eksemplar $e) => view('koleksi.buku._eksemplar_action', ['buku' => $buku, 'eksemplar' => $e])->render())
                ->rawColumns(['kondisi', 'status_sirkulasi', 'action'])
                ->toJson();
        }

        return view('koleksi.buku.eksemplar', compact('buku'));
    }

    public function store(StoreEksemplarRequest $request, Buku $buku): RedirectResponse
    {
        $this->eksemplarService->store($buku, $request->validated());

        return redirect()->route('koleksi.buku.eksemplar.index', $buku)
            ->with('success', 'Eksemplar berhasil ditambahkan.');
    }

    public function update(UpdateEksemplarRequest $request, Buku $buku, Eksemplar $eksemplar): RedirectResponse
    {
        $this->eksemplarService->update($eksemplar, $request->validated());

        return redirect()->route('koleksi.buku.eksemplar.index', $buku)
            ->with('success', 'Eksemplar berhasil diperbarui.');
    }

    public function destroy(Buku $buku, Eksemplar $eksemplar): JsonResponse
    {
        $this->authorize('delete', $eksemplar);

        $this->eksemplarService->delete($eksemplar);

        return response()->json(['message' => 'Eksemplar berhasil dihapus.']);
    }

    private function kondisiBadge(string $kondisi): string
    {
        $labels = [
            'baik' => 'Baik',
            'rusak_ringan' => 'Rusak Ringan',
            'rusak_berat' => 'Rusak Berat',
            'tidak_layak' => 'Tidak Layak',
        ];

        $colors = [
            'baik' => 'success',
            'rusak_ringan' => 'warning',
            'rusak_berat' => 'danger',
            'tidak_layak' => 'secondary',
        ];

        return '<span class="badge bg-'.$colors[$kondisi].'">'.$labels[$kondisi].'</span>';
    }

    private function statusBadge(string $status): string
    {
        $labels = [
            'tersedia' => 'Tersedia',
            'dipesan' => 'Dipesan',
            'dipinjam' => 'Dipinjam',
        ];

        $colors = [
            'tersedia' => 'success',
            'dipesan' => 'warning',
            'dipinjam' => 'info',
        ];

        return '<span class="badge bg-'.$colors[$status].'">'.$labels[$status].'</span>';
    }
}
