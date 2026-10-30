<?php

namespace App\Http\Controllers\Koleksi;

use App\Http\Controllers\Controller;
use App\Http\Requests\Koleksi\Penulis\StorePenulisRequest;
use App\Http\Requests\Koleksi\Penulis\UpdatePenulisRequest;
use App\Models\Penulis;
use App\Services\PenulisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PenulisController extends Controller
{
    public function __construct(
        private readonly PenulisService $penulisService
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            return $this->penulisService->getDatatable();
        }

        return view('koleksi.Penulis.Index');
    }

    public function store(StorePenulisRequest $request): JsonResponse
    {
        $penulis = $this->penulisService->store($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Penulis berhasil ditambahkan.',
            'data' => $penulis,
        ], 201);
    }

    public function show(Penulis $penulis): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $penulis,
        ]);
    }

    public function update(UpdatePenulisRequest $request, Penulis $penulis): JsonResponse
    {
        $penulis = $this->penulisService->update($penulis, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Penulis berhasil diperbarui.',
            'data' => $penulis,
        ]);
    }

    public function destroy(Penulis $penulis): JsonResponse
    {
        $this->penulisService->destroy($penulis);

        return response()->json([
            'success' => true,
            'message' => 'Penulis berhasil dihapus.',
        ]);
    }
}