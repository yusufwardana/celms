@extends('layouts.app')

@section('title', 'Katalog Buku')

@section('content')
<div class="fade-in">
    {{-- Header --}}
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <h3 class="fw-bold mb-0"><i class="fa-solid fa-book-open-reader me-2 text-primary"></i> Katalog Buku</h3>
            <p class="text-muted mb-0">Pilih buku yang ingin kamu pinjam, masukkan ke keranjang.</p>
        </div>
        @if($cartCount > 0)
        <a href="{{ route('permohonan.cart') }}" class="btn btn-primary rounded-pill px-4 position-relative">
            <i class="fa-solid fa-cart-shopping me-1"></i> Keranjang
            @if($cartCount > 0)
            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                {{ $cartCount }}
            </span>
            @endif
        </a>
        @endif
    </div>

    {{-- Search Bar --}}
    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body p-3">
            <form method="GET" action="{{ route('permohonan.katalog') }}" class="d-flex gap-2 flex-wrap">
                <div class="flex-grow-1">
                    <div class="input-group">
                        <span class="input-group-text bg-light border-0"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                        <input type="text" name="q" class="form-control border-0 bg-light" placeholder="Cari judul, pengarang, atau ISBN..." value="{{ request('q') }}">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary rounded-pill px-4"><i class="fa-solid fa-search me-1"></i> Cari</button>
            </form>
        </div>
    </div>

    {{-- Book Grid --}}
    @if($bukuList->isEmpty())
        <div class="text-center py-5">
            <i class="fa-solid fa-book fa-3x text-muted opacity-25 mb-3"></i>
            <h5 class="text-muted">Tidak ada buku ditemukan</h5>
            <p class="text-muted">Coba kata kunci lain atau ubah filter pencarian.</p>
        </div>
    @else
    <div class="row g-4">
        @foreach($bukuList as $buku)
            @php
                $tersedia = $buku->eksemplar->where('status_sirkulasi', 'tersedia')->count();
            @endphp
            <div class="col-xl-3 col-lg-4 col-md-6">
                <div class="card border-0 shadow-sm rounded-4 h-100 overflow-hidden">
                    {{-- Cover --}}
                    <div class="position-relative" style="height: 200px; background: linear-gradient(135deg, #1195AD20 0%, #233D4510 100%);">

                        @if($buku->cover_url)
                            <img src="{{ $buku->cover_url }}" alt="{{ $buku->judul }}" class="w-100 h-100" style="object-fit: cover;">
                        @else
                            <div class="w-100 h-100 d-flex align-items-center justify-content-center">
                                <i class="fa-solid fa-book fa-3x text-primary opacity-25"></i>
                            </div>
                        @endif
                        @if($tersedia > 0)
                            <span class="badge bg-success-subtle text-success rounded-pill px-3 position-absolute" style="top: 12px; right: 12px;">
                                {{ $tersedia }} Tersedia
                            </span>
                        @else
                            <span class="badge bg-danger-subtle text-danger rounded-pill px-3 position-absolute" style="top: 12px; right: 12px;">
                                Habis
                            </span>
                        @endif
                    </div>

                    {{-- Body --}}
                    <div class="card-body d-flex flex-column p-4">
                        <h6 class="fw-bold mb-1 text-truncate" title="{{ $buku->judul }}">{{ $buku->judul }}</h6>
                        <p class="text-muted small mb-2 text-truncate">{{ $buku->pengarang ?: 'Pengarang belum dicatat' }}</p>

                        @if($buku->kategori->isNotEmpty())
                            <span class="badge bg-light text-muted mb-3 align-self-start">{{ $buku->kategori->first()->nama }}</span>
                        @endif

                        <div class="mt-auto d-grid">
                            @if(in_array($buku->id, session('borrow_cart', [])))
                                <a href="{{ route('permohonan.cart') }}" class="btn btn-success rounded-pill">
                                    <i class="fa-solid fa-check me-1"></i> Di Keranjang
                                </a>
                            @elseif($tersedia > 0)
                                <form action="{{ route('permohonan.cart.add') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="buku_id" value="{{ $buku->id }}">
                                    <button type="submit" class="btn btn-outline-primary rounded-pill w-100">
                                        <i class="fa-solid fa-cart-plus me-1"></i> Pinjam
                                    </button>
                                </form>
                            @else
                                <button type="button" class="btn btn-light rounded-pill text-muted" disabled>
                                    <i class="fa-solid fa-ban me-1"></i> Tidak Tersedia
                                </button>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Pagination --}}
    <div class="d-flex justify-content-center mt-4">
        {{ $bukuList->links() }}
    </div>
    @endif
</div>
@endsection
