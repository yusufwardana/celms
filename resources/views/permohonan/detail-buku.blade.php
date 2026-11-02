@extends('layouts.app')

@section('title', $buku->judul)

@section('content')
<div class="fade-in">
    <div class="mb-4 d-flex align-items-center gap-3">
        <a href="{{ route('permohonan.katalog') }}" class="btn btn-light rounded-circle shadow-sm d-flex align-items-center justify-content-center" style="width: 40px; height: 40px;">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <h3 class="fw-bold mb-0">Detail Buku</h3>
    </div>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-4 text-center p-4">
                @if($buku->cover_url)
                    <img src="{{ $buku->cover_url }}" class="img-fluid rounded-3 mb-3" alt="{{ $buku->judul }}" style="max-height: 320px; object-fit: contain;">
                @else
                    <div class="d-flex align-items-center justify-content-center bg-light rounded-3 mb-3" style="height: 320px;">
                        <i class="fa-solid fa-book fa-4x text-primary opacity-25"></i>
                    </div>
                @endif
                @php $tersedia = $buku->eksemplar->where('status_sirkulasi', 'tersedia')->count(); @endphp
                <span class="badge {{ $tersedia > 0 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }} rounded-pill px-3 py-2">
                    {{ $tersedia }} Eksemplar Tersedia
                </span>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-4">
                    <h2 class="fw-bold mb-2">{{ $buku->judul }}</h2>
                    <p class="text-muted mb-3"><i class="fa-solid fa-user-pen me-2"></i> {{ $buku->pengarang ?: 'Pengarang belum dicatat' }}</p>

                    <div class="row mb-4">
                        <div class="col-sm-4 mb-2"><small class="text-muted d-block">ISBN</small><span class="fw-bold">{{ $buku->isbn ?? '-' }}</span></div>
                        <div class="col-sm-4 mb-2"><small class="text-muted d-block">Kategori</small><span class="fw-bold">{{ $buku->kategori->isNotEmpty() ? $buku->kategori->pluck('nama')->join(', ') : '-' }}</span></div>
                        <div class="col-sm-4 mb-2"><small class="text-muted d-block">Penerbit</small><span class="fw-bold">{{ $buku->penerbit ?: 'Belum dicatat' }}</span></div>
                        <div class="col-sm-4 mb-2"><small class="text-muted d-block">Tahun Terbit</small><span class="fw-bold">{{ $buku->tahun_terbit ?: 'Belum dicatat' }}</span></div>
                        <div class="col-sm-4 mb-2"><small class="text-muted d-block">Lokasi Rak</small><span class="fw-bold">{{ $buku->rakLokasi?->nama ?? '-' }}</span></div>
                    </div>

                    @if($buku->ringkasan)
                    <div class="mb-4">
                        <h6 class="fw-bold mb-2"><i class="fa-solid fa-align-left me-2"></i> Ringkasan</h6>
                        <p class="text-muted">{{ $buku->ringkasan }}</p>
                    </div>
                    @endif

                    <div class="d-flex gap-2">
                        @if($inCart)
                            <a href="{{ route('permohonan.cart') }}" class="btn btn-success rounded-pill px-4">
                                <i class="fa-solid fa-check me-1"></i> Sudah di Keranjang
                            </a>
                        @elseif($tersedia > 0)
                            <form action="{{ route('permohonan.cart.add') }}" method="POST">
                                @csrf
                                <input type="hidden" name="buku_id" value="{{ $buku->id }}">
                                <button type="submit" class="btn btn-primary rounded-pill px-4">
                                    <i class="fa-solid fa-cart-plus me-1"></i> Tambah ke Keranjang
                                </button>
                            </form>
                        @else
                            <button class="btn btn-light rounded-pill px-4 text-muted" disabled>
                                <i class="fa-solid fa-ban me-1"></i> Tidak Tersedia
                            </button>
                        @endif
                        <a href="{{ route('permohonan.katalog') }}" class="btn btn-outline-secondary rounded-pill px-4">Kembali</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
