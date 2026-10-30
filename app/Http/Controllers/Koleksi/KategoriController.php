<?php

namespace App\Http\Controllers\Koleksi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Koleksi\Kategori\StoreKategoriRequest;
use App\Http\Requests\Koleksi\Kategori\UpdateKategoriRequest;
use App\Models\Kategori;
use App\Services\KategoriService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class KategoriController extends Controller
{
    public function __construct(
        private KategoriService $kategoriService
    ) {
        $this->authorizeResource(Kategori::class, 'kategori');
    }

    /**
     * Display a listing of the kategori.
     */
    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            return $this->kategoriService->getDatatable();
        }

        return view('koleksi.kategori.index');
    }

    /**
     * Store a newly created kategori.
     */
    public function store(StoreKategoriRequest $request): RedirectResponse
    {
        $this->kategoriService->store($request->validated());

        return redirect()
            ->route('koleksi.kategori.index')
            ->with('success', 'Kategori berhasil ditambahkan.');
    }

    /**
     * Update the specified kategori.
     */
    public function update(UpdateKategoriRequest $request, Kategori $kategori): RedirectResponse
    {
        $this->kategoriService->update($kategori, $request->validated());

        return redirect()
            ->route('koleksi.kategori.index')
            ->with('success', 'Kategori berhasil diperbarui.');
    }

    /**
     * Remove the specified kategori.
     */
    public function destroy(Kategori $kategori): RedirectResponse
    {
        $this->kategoriService->delete($kategori);

        return redirect()
            ->route('koleksi.kategori.index')
            ->with('success', 'Kategori berhasil dihapus.');
    }
}
