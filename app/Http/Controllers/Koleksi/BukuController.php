<?php

namespace App\Http\Controllers\Koleksi;

use App\Exports\BukuExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Koleksi\Buku\StoreBukuRequest;
use App\Http\Requests\Koleksi\Buku\UpdateBukuRequest;
use App\Models\Buku;
use App\Models\Kategori;
use App\Models\RakLokasi;
use App\Services\BukuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BukuController extends Controller
{
    public function __construct(
        private readonly BukuService $bukuService
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        if ($request->ajax()) {
            $query = $this->bukuService->datatableQuery($request);

            return datatables()->eloquent($query)
                ->addIndexColumn()
                ->addColumn('cover', fn (Buku $buku) => '<img src="'.e($buku->cover_url).'" alt="cover" class="rounded" style="width:50px;height:65px;object-fit:cover">')
                ->addColumn('judul_buku', fn (Buku $buku) => '<strong>'.e($buku->judul).'</strong><br><small class="text-muted">'.e($buku->pengarang ?: 'Pengarang belum dicatat').'</small>')
                ->addColumn('stok', fn (Buku $buku) => $buku->eksemplar->count().' eksemplar')
                ->addColumn('action', fn (Buku $buku) => view('koleksi.buku._action', compact('buku'))->render())
                ->rawColumns(['cover', 'judul_buku', 'action'])
                ->toJson();
        }

        $raks = RakLokasi::orderBy('kode_rak')->get();
        $kategoris = Kategori::orderBy('nama_kategori')->get();

        return view('koleksi.buku.index', compact('raks', 'kategoris'));
    }

    public function create(): View
    {
        $kategoris = Kategori::orderBy('nama_kategori')->get();
        $raks = RakLokasi::orderBy('kode_rak')->get();

        return view('koleksi.buku.form', compact('kategoris', 'raks'));
    }

    public function store(StoreBukuRequest $request): RedirectResponse
    {
        $this->bukuService->store($request->validated());

        return redirect()->route('koleksi.buku.index')
            ->with('success', 'Buku berhasil ditambahkan.');
    }

    public function show(Buku $buku): View
    {
        $buku->load(['kategori', 'rakLokasi', 'eksemplar']);

        return view('koleksi.buku.show', compact('buku'));
    }

    public function edit(Buku $buku): View
    {
        $buku->load('kategori');
        $kategoris = Kategori::orderBy('nama_kategori')->get();
        $raks = RakLokasi::orderBy('kode_rak')->get();

        return view('koleksi.buku.form', compact('buku', 'kategoris', 'raks'));
    }

    public function update(UpdateBukuRequest $request, Buku $buku): RedirectResponse
    {
        $this->bukuService->update($buku, $request->validated());

        return redirect()->route('koleksi.buku.index')
            ->with('success', 'Buku berhasil diperbarui.');
    }

    public function destroy(Buku $buku): JsonResponse
    {
        try {
            $this->bukuService->delete($buku);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Buku berhasil dihapus.']);
    }

    public function printBarcode(Buku $buku): View
    {
        $buku->load('eksemplar');

        return view('koleksi.buku.print_barcode', ['bukus' => collect([$buku])]);
    }

    public function printBarcodes(Request $request): View
    {
        $request->validate(['buku_ids' => 'required|array', 'buku_ids.*' => 'exists:buku,id']);

        $bukus = Buku::with('eksemplar')->whereIn('id', $request->buku_ids)->get();

        return view('koleksi.buku.print_barcode', compact('bukus'));
    }

    public function export(Request $request): BinaryFileResponse
    {
        return Excel::download(new BukuExport($request->all()), 'buku_'.date('Y-m-d_His').'.xlsx');
    }
}
