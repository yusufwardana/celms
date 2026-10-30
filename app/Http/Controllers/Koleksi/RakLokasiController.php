<?php

namespace App\Http\Controllers\Koleksi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Koleksi\RakLokasi\StoreRakLokasiRequest;
use App\Http\Requests\Koleksi\RakLokasi\UpdateRakLokasiRequest;
use App\Models\RakLokasi;
use App\Services\RakLokasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RakLokasiController extends Controller
{
    public function __construct(
        private readonly RakLokasiService $service,
    ) {
        $this->authorizeResource(RakLokasi::class, 'rakLokasi');
    }

    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            return $this->service->getDatatable();
        }

        return view('koleksi.Rak.index');
    }

    public function store(StoreRakLokasiRequest $request): RedirectResponse
    {
        $this->service->store($request->validated());

        return redirect()
            ->route('koleksi.rak.index')
            ->with('success', 'Rak lokasi berhasil ditambahkan.');
    }

    public function update(UpdateRakLokasiRequest $request, RakLokasi $rakLokasi): RedirectResponse
    {
        $this->service->update($rakLokasi, $request->validated());

        return redirect()
            ->route('koleksi.rak.index')
            ->with('success', 'Rak lokasi berhasil diperbarui.');
    }

    public function destroy(RakLokasi $rakLokasi): RedirectResponse
    {
        $this->service->delete($rakLokasi);

        return redirect()
            ->route('koleksi.rak.index')
            ->with('success', 'Rak lokasi berhasil dihapus.');
    }
}
