<?php

namespace App\Http\Controllers\Koleksi;

use App\Exports\InventarisExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Koleksi\Inventaris\StoreInventarisRequest;
use App\Http\Requests\Koleksi\Inventaris\UpdateInventarisRequest;
use App\Models\Inventaris;
use App\Services\InventarisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InventarisController extends Controller
{
    public function __construct(
        private readonly InventarisService $inventarisService
    ) {}

    public function index(): View
    {
        return view('koleksi.Inventaris.Index');
    }

    public function data(): JsonResponse
    {
        return $this->inventarisService->getDataTable();
    }

    public function store(StoreInventarisRequest $request): JsonResponse
    {
        $inventaris = $this->inventarisService->create($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Inventaris berhasil ditambahkan.',
            'data' => $inventaris,
        ], 201);
    }

    public function show(Inventaris $inventaris): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $inventaris,
        ]);
    }

    public function update(UpdateInventarisRequest $request, Inventaris $inventaris): JsonResponse
    {
        $inventaris = $this->inventarisService->update($inventaris, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Inventaris berhasil diperbarui.',
            'data' => $inventaris,
        ]);
    }

    public function destroy(Inventaris $inventaris): JsonResponse
    {
        $this->inventarisService->delete($inventaris);

        return response()->json([
            'success' => true,
            'message' => 'Inventaris berhasil dihapus.',
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        return Excel::download(new InventarisExport, 'inventaris_' . date('Y-m-d_His') . '.xlsx');
    }
}