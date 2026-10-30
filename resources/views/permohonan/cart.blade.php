@extends('layouts.app')

@section('title', 'Keranjang Peminjaman')

@section('content')
<div class="fade-in">
    <div class="mb-4 d-flex align-items-center gap-3">
        <a href="{{ route('permohonan.katalog') }}" class="btn btn-light rounded-circle shadow-sm d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div>
            <h3 class="fw-bold mb-0"><i class="fa-solid fa-cart-shopping me-2 text-primary"></i> Keranjang Peminjaman</h3>
            <p class="text-muted mb-0">Tinjau pilihan buku kamu sebelum mengirim permohonan.</p>
        </div>
    </div>

    @if(session('success') || session('error'))
        <div class="alert {{ session('error') ? 'alert-danger' : 'alert-success' }} border-0 shadow-sm alert-dismissible fade show" role="alert">
            {{ session('error') ?? session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(!empty($validationErrors))
        <div class="alert alert-warning border-0 shadow-sm">
            <h6 class="fw-bold mb-2"><i class="fa-solid fa-triangle-exclamation me-2"></i> Perhatian</h6>
            <ul class="mb-0">
                @foreach($validationErrors as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(($memberStats['bukuTerlambat'] ?? 0) > 0)
        <div class="alert alert-danger border-0 shadow-sm">Pengajuan belum dapat dilakukan karena terdapat {{ $memberStats['bukuTerlambat'] }} buku yang terlambat dikembalikan. <a href="{{ route('permohonan.riwayat') }}" class="alert-link">Lihat peminjaman</a>.</div>
    @endif
    @if(($memberStats['jumlahDendaBelumLunas'] ?? 0) > 0)
        <div class="alert alert-warning border-0 shadow-sm">Pengajuan peminjaman belum dapat dilakukan karena masih ada {{ $memberStats['jumlahDendaBelumLunas'] }} denda sebesar Rp {{ number_format($memberStats['dendaBelumLunas'], 0, ',', '.') }} yang belum lunas.</div>
    @endif

    @if($items->isEmpty())
    <div class="card border-0 shadow-sm rounded-4 text-center p-5">
        <i class="fa-solid fa-cart-shopping fa-4x text-muted opacity-25 mb-3"></i>
        <h5 class="text-muted">Keranjang masih kosong</h5>
        <p class="text-muted mb-3">Jelajahi katalog dan tambahkan buku yang ingin dipinjam.</p>
        <a href="{{ route('permohonan.katalog') }}" class="btn btn-primary rounded-pill px-4">
            <i class="fa-solid fa-book-open-reader me-1"></i> Mulai Mencari Buku
        </a>
    </div>
    @else
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body p-0">
                    @foreach($items as $buku)
                        <div class="d-flex align-items-center gap-3 p-4 border-bottom">
                            <div class="flex-shrink-0 bg-light rounded-3 d-flex align-items-center justify-content-center" style="width: 64px; height: 80px;">
                                @if($buku->cover_url)
                                    <img src="{{ $buku->cover_url }}" class="h-100 rounded-3" style="object-fit: cover; width: 100%;" alt="{{ $buku->judul }}">
                                @else
                                    <i class="fa-solid fa-book fa-2x text-primary opacity-25"></i>
                                @endif
                            </div>
                            <div class="flex-grow-1">
                                <h6 class="fw-bold mb-1">{{ $buku->judul }}</h6>
                                <p class="text-muted small mb-0">{{ $buku->pengarang }}</p>
                            </div>
                            <form action="{{ route('permohonan.cart.remove', $buku->id) }}" method="POST">
                                @csrf
                                <button type="submit" class="btn btn-light text-danger rounded-circle" title="Hapus" data-bs-toggle="confirm" data-bs-message="Hapus buku ini dari keranjang?">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4 sticky-top" style="top: 90px;">
                <div class="card-body p-4">
                    <h6 class="fw-bold mb-3"><i class="fa-solid fa-circle-info me-2 text-primary"></i> Ringkasan</h6>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-muted">Total Buku</span>
                        <span class="fw-bold">{{ $items->count() }} Buku</span>
                    </div>
                    <div class="d-flex justify-content-between mb-3">
                        <span class="text-muted">Estimasi Pinjam</span>
                        <span class="fw-bold">7 Hari</span>
                    </div>

                    <form action="{{ route('permohonan.submit') }}" method="POST">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label small fw-bold">Catatan untuk Admin (opsional)</label>
                            <textarea name="keterangan" class="form-control" rows="2" placeholder="Contoh: Untuk tugas sekolah..."></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary w-100 rounded-pill py-2" @disabled(!empty($validationErrors))>
                            <i class="fa-solid fa-paper-plane me-1"></i> Kirim Permohonan
                        </button>
                    </form>
                    <hr class="my-3">
                    <a href="{{ route('permohonan.katalog') }}" class="btn btn-outline-secondary w-100 rounded-pill">
                        <i class="fa-solid fa-plus me-1"></i> Tambah Buku Lain
                    </a>
                </div>
            </div>
        </div>
    </div>
    @endif
</div>
@endsection