<?php

namespace App\Http\Controllers\Koleksi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Koleksi\Penerbit\StorePenerbitRequest;
use App\Http\Requests\Koleksi\Penerbit\UpdatePenerbitRequest;
use App\Models\Penerbit;
use App\Services\PenerbitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PenerbitController extends Controller
{
    public function __construct(
        private PenerbitService $service
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            return $this->service->getDatatable();
        }

        return view('koleksi.Penerbit.Index');
    }

    public function store(StorePenerbitRequest $request): JsonResponse
    {
        $penerbit = $this->service->store($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Penerbit berhasil ditambahkan.',
            'data' => $penerbit,
        ], 201);
    }

    public function show(Penerbit $penerbit): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $penerbit,
        ]);
    }

    public function update(UpdatePenerbitRequest $request, Penerbit $penerbit): JsonResponse
    {
        $penerbit = $this->service->update($penerbit, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Penerbit berhasil diperbarui.',
            'data' => $penerbit,
        ]);
    }

    public function destroy(Penerbit $penerbit): JsonResponse
    {
        $this->service->destroy($penerbit);

        return response()->json([
            'success' => true,
            'message' => 'Penerbit berhasil dihapus.',
        ]);
    }
}