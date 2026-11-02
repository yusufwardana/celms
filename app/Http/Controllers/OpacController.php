<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReservasiRequest;
use App\Models\Buku;
use App\Models\Kategori;
use App\Models\Reservasi;
use App\Models\Setting;
use App\Services\OpacService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OpacController extends Controller
{
    public function __construct(
        private readonly OpacService $opacService
    ) {}

    /**
     * Katalog publik — daftar buku + pencarian.
     */
    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'kategori', 'tahun', 'digital']);
        $books = $this->opacService->search($filters);
        $settings = Setting::query()->pluck('value', 'key')->toArray();
        $libraryName = ($settings['library.nama_perpustakaan'] ?? null) ?: ($settings['app.nama_aplikasi'] ?? config('app.name'));
        $categories = Kategori::orderBy('nama_kategori')->get();

        return view('opac.index', compact('books', 'categories', 'filters', 'libraryName'));
    }

    /**
     * Detail buku.
     */
    public function show(Buku $buku): View
    {
        $book = $this->opacService->detail($buku);

        return view('opac.show', compact('book'));
    }

    /**
     * Simpan reservasi anggota.
     */
    public function reserve(StoreReservasiRequest $request, Buku $buku): RedirectResponse|JsonResponse
    {
        try {
            $reservation = $this->opacService->reserve($buku, $request->user());
            $flash = ['message' => 'Berhasil mengajukan reservasi buku.', 'status' => 'success'];

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $flash['message'],
                    'status' => $flash['status'],
                    'data' => ['reservasi_id' => $reservation->id],
                ]);
            }

            return back()->with('opac_flash', $flash);
        } catch (\RuntimeException $e) {
            $flash = ['message' => $e->getMessage(), 'status' => 'error'];

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $flash['message'],
                    'status' => 'error',
                ], 422);
            }

            return back()->with('opac_flash', $flash);
        }
    }

    /**
     * Batalkan reservasi milik anggota.
     */
    public function cancel(Request $request, Reservasi $reservasi): RedirectResponse|JsonResponse
    {
        try {
            $this->opacService->cancel($reservasi, $request->user());
            $flash = ['message' => 'Reservasi berhasil dibatalkan.', 'status' => 'success'];

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $flash['message'],
                    'status' => 'success',
                ]);
            }

            return back()->with('opac_flash', $flash);
        } catch (\Exception $e) {
            $flash = ['message' => $e->getMessage(), 'status' => 'error'];

            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $flash['message'],
                    'status' => 'error',
                ], 422);
            }

            return back()->with('opac_flash', $flash);
        }
    }
}
