@extends('layouts.app')

@section('title', 'Tambah Jurnal Membaca')

@section('content')
<div class="fade-in">
    <h3 class="fw-bold mb-4">Tambah Jurnal Membaca</h3>
    <form method="POST" action="{{ route('gls.jurnal.store') }}" class="card border-0 shadow-sm rounded-4">
        @csrf
        <div class="card-body p-4">
            <div class="mb-3">
                <label class="form-label fw-bold">Peserta / Program</label>
                <select name="peserta_literasi_id" class="form-select" required>
                    <option value="">Pilih peserta</option>
                    @foreach($peserta as $item)
                        <option value="{{ $item->id }}">{{ $item->anggota?->user?->name ?? '-' }} — {{ $item->programLiterasi->nama_program }}</option>
                    @endforeach
                </select>
            </div>
            <div class="row g-3">
                <div class="col-md-6"><label class="form-label fw-bold">Buku Koleksi</label><input type="number" name="buku_id" class="form-control"></div>
                <div class="col-md-6"><label class="form-label fw-bold">Atau Judul Buku Luar</label><input type="text" name="judul_buku_luar" class="form-control"></div>
            </div>
            <div class="mt-3"><label class="form-label fw-bold">Tanggal Baca</label><input type="date" name="tanggal_baca" class="form-control" required></div>
            <div class="mt-3"><label class="form-label fw-bold">Refleksi / Ringkasan</label><textarea name="refleksi" rows="6" class="form-control" required></textarea></div>
        </div>
        <div class="card-footer bg-white border-0 p-4"><button class="btn btn-primary rounded-pill px-4">Kirim Jurnal</button></div>
    </form>
</div>
@endsection