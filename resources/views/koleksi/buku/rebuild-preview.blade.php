@extends('layouts.app')
@section('title', 'Pratinjau Bangun Ulang Katalog')
@section('content')
<div class="card border-0 shadow-sm rounded-4"><div class="card-body p-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div><h3 class="mb-1">Pratinjau Katalog Spreadsheet</h3><p class="text-muted mb-0">Sumber: <a href="https://docs.google.com/spreadsheets/d/1OZE1R4xvFQoWTUekyXVx8SDjKH_5e4YFumyQkqLO9gY/edit" target="_blank" rel="noopener">Laporan_Koleksi_Buku</a></p></div>
        <a class="btn btn-light" href="{{ route('koleksi.buku.import.create') }}">Kembali</a>
    </div>

    @if($preview['errors'])
        <div class="alert alert-danger"><strong>Belum bisa diproses.</strong><ul class="mb-0">@foreach($preview['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3"><div class="border rounded-3 p-3 h-100"><div class="small text-muted">Baris sumber</div><strong class="fs-4">{{ number_format($preview['source_rows']) }}</strong></div></div>
        <div class="col-6 col-xl-3"><div class="border rounded-3 p-3 h-100"><div class="small text-muted">Judul setelah duplikat digabung</div><strong class="fs-4">{{ number_format($preview['books']) }}</strong></div></div>
        <div class="col-6 col-xl-3"><div class="border rounded-3 p-3 h-100"><div class="small text-muted">Total eksemplar</div><strong class="fs-4">{{ number_format($preview['copies']) }}</strong></div></div>
        <div class="col-6 col-xl-3"><div class="border rounded-3 p-3 h-100"><div class="small text-muted">Metadata kosong</div><strong class="fs-4">{{ number_format($preview['missing_metadata']) }}</strong></div></div>
    </div>

    <div class="alert alert-info"><strong>Perapian otomatis:</strong> {{ number_format($preview['formatted_titles']) }} judul akan dirapikan kapitalisasi/spasinya. {{ number_format($preview['duplicate_rows_merged']) }} baris tambahan digabung berdasarkan judul dan metadata yang sama; data metadata pada baris sejenis saling melengkapi. ISBN tetap kosong; pengarang, penerbit, dan tahun yang kosong tidak akan dibuat-buat.</div>

    @if($preview['active_loans'] > 0)<div class="alert alert-warning">Ada {{ $preview['active_loans'] }} transaksi eksemplar yang sedang dipinjam. Selesaikan dulu sebelum katalog diganti.</div>@endif

    <div class="table-responsive border rounded-3" style="max-height: 55vh"><table class="table table-sm table-hover align-middle mb-0"><thead class="table-light position-sticky top-0"><tr><th>Judul yang akan disimpan</th><th>Pengarang</th><th>Penerbit</th><th>Tahun</th><th>Eksemplar</th><th>Baris sumber</th></tr></thead><tbody>
    @foreach($preview['rows'] as $row)<tr><td class="fw-semibold">{{ $row['judul'] }}</td><td>{{ $row['pengarang'] ?? '—' }}</td><td>{{ $row['penerbit'] ?? '—' }}</td><td>{{ $row['tahun_terbit'] ?? '—' }}</td><td>{{ number_format($row['jumlah_eksemplar']) }}</td><td>{{ implode(', ', $row['baris_sumber']) }}</td></tr>@endforeach
    </tbody></table></div>

    @if(!$preview['errors'] && $preview['active_loans'] === 0)
        <div class="alert alert-warning mt-4"><strong>Penggantian katalog:</strong> seluruh judul demo/lokal akan digantikan dengan katalog ini. Riwayat peminjaman dan reservasi disimpan. Eksemplar lama yang pernah masuk riwayat akan ditandai weeding agar referensi transaksinya tetap utuh.</div>
        <form action="{{ route('koleksi.buku.import.rebuild') }}" method="POST" onsubmit="return confirm('Ganti katalog lokal sekarang dengan data dari spreadsheet?')">@csrf<button type="submit" class="btn btn-danger">Ganti Katalog dengan Data Spreadsheet</button></form>
    @endif
</div></div>
@endsection
