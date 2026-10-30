<?php

namespace App\Http\Controllers\Sirkulasi;

use App\Http\Controllers\Controller;
use App\Models\Reservasi;
use App\Services\ReservasiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReservasiController extends Controller
{
    public function __construct(private readonly ReservasiService $reservasiService) {}

    public function index(Request $request): View
    {
        $status = $request->query('status');

        $reservasi = Reservasi::with(['anggota.user', 'buku', 'peminjaman'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->latest('tanggal_reservasi')
            ->paginate(15)
            ->withQueryString();

        return view('sirkulasi.reservasi.index', compact('reservasi', 'status'));
    }

    public function fulfill(Request $request, Reservasi $reservasi): RedirectResponse
    {
        try {
            $this->reservasiService->fulfill($reservasi, $request->user());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Reservasi tersedia dan transaksi siap diambil.');
    }

    public function cancel(Reservasi $reservasi): RedirectResponse
    {
        try {
            $this->reservasiService->cancel($reservasi);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Reservasi dibatalkan.');
    }
}
