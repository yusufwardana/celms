<?php

namespace App\Http\Controllers\Sirkulasi;

use App\Http\Controllers\Controller;
use App\Models\BukuTamu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PengunjungController extends Controller
{
    public function index(Request $request): View
    {
        $tanggal = $request->query('tanggal');

        $pengunjung = BukuTamu::query()
            ->when($tanggal, fn ($q) => $q->whereDate('tanggal_kunjungan', $tanggal))
            ->latest('tanggal_kunjungan')
            ->paginate(20)
            ->withQueryString();

        return view('sirkulasi.pengunjung.index', compact('pengunjung', 'tanggal'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'tipe_pengunjung' => ['required', 'string', 'max:50'],
            'no_identitas' => ['nullable', 'string', 'max:50'],
            'tujuan_kunjungan' => ['required', 'string', 'max:255'],
        ]);

        $data['tanggal_kunjungan'] = now();

        BukuTamu::create($data);

        return back()->with('success', 'Kunjungan tercatat.');
    }
}
