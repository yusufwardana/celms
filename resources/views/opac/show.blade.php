<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $book->judul }} - OPAC</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root {
  --opac-bg: #f4f7fb;
  --opac-card: #ffffff;
  --opac-primary: #0d6efd;
  --opac-text: #1f2937;
  --opac-muted: #6b7280;
  --opac-border: #e5e7eb;
}
body{
    background: var(--opac-bg);
    color: var(--opac-text);
    font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
}
.opac-nav{
    background: var(--opac-card);
    border-bottom: 1px solid var(--opac-border);
    padding: .9rem 0;
}
.opac-nav .brand{
    font-weight: 700;
    color: var(--opac-primary);
    text-decoration: none;
    font-size: 1.15rem;
}
.opac-nav .brand i{ margin-right: .4rem; }
.opac-container{ max-width: 1080px; margin: 0 auto; padding: 0 1rem; }
.opac-main{ padding: 2rem 0 3rem; }
.breadcrumb{ font-size: .9rem; }
.breadcrumb a{ color: var(--opac-primary); text-decoration: none; }
.book-card{
    background: var(--opac-card);
    border: 1px solid var(--opac-border);
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 4px 20px rgba(15,23,42,.06);
}
.book-cover{
    background: linear-gradient(135deg,#eef2ff,#e0e7ff);
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 320px;
}
.book-cover img{ max-width: 100%; max-height: 420px; object-fit: contain; }
.book-cover .no-cover{
    font-size: 4rem;
    color: #a5b4fc;
}
.book-body{ padding: 1.75rem; }
.book-title{ font-size: 1.6rem; font-weight: 700; margin-bottom: .35rem; }
.book-author{ color: var(--opac-muted); margin-bottom: 1rem; }
.badge-avail{ font-size: .8rem; padding: .45em .8em; }
.meta-list{ list-style: none; padding: 0; margin: 0 0 1.25rem; }
.meta-list li{
    display: flex;
    justify-content: space-between;
    padding: .55rem 0;
    border-bottom: 1px dashed var(--opac-border);
    font-size: .95rem;
}
.meta-list li span:first-child{ color: var(--opac-muted); }
.meta-list li span:last-child{ font-weight: 600; text-align: right; }
.deskripsi{ font-size: .98rem; line-height: 1.7; color: #374151; }
.reserve-box{
    background: #f8fafc;
    border: 1px solid var(--opac-border);
    border-radius: 12px;
    padding: 1.25rem;
}
.reserve-box h6{ font-weight: 700; margin-bottom: .5rem; }
.reserve-box p{ font-size: .9rem; color: var(--opac-muted); margin-bottom: 1rem; }
.btn-reserve{ width: 100%; }
.flash-msg{ font-size: .9rem; }
</style>
</head>
<body>
<nav class="opac-nav">
    <div class="opac-container d-flex align-items-center justify-content-between">
        <a href="{{ route('opac.index') }}" class="brand"><i class="bi bi-book-half"></i>OPAC</a>
        <a href="{{ route('opac.index') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-search me-1"></i>Kembali ke Pencarian</a>
    </div>
</nav>

<main class="opac-main">
    <div class="opac-container">
        <nav class="breadcrumb mb-3">
            <a href="{{ route('opac.index') }}">OPAC</a>
            <span class="mx-2">/</span>
            <span>{{ $book->judul }}</span>
        </nav>

        @php
            $flash = session('opac_flash');
            $flashMessage = is_array($flash) ? ($flash['message'] ?? null) : $flash;
            $flashStatus   = is_array($flash) ? ($flash['status'] ?? 'success') : 'success';
        @endphp
        @if($flashMessage)
            <div class="alert {{ $flashStatus === 'error' ? 'alert-danger' : 'alert-success' }} flash-msg">
                <i class="bi {{ $flashStatus === 'error' ? 'bi-exclamation-circle' : 'bi-check-circle' }} me-1"></i>{{ $flashMessage }}
            </div>
        @endif
        @if($errors->any())
            <div class="alert alert-danger flash-msg">
                <ul class="mb-0">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @php
            $total     = $book->eksemplar->count();
            $available = $book->eksemplar->where('status_sirkulasi', 'tersedia')->count();
            $kategoriNama = $book->kategori->pluck('nama_kategori')->implode(', ');
        @endphp

        <div class="book-card">
            <div class="row g-0">
                <div class="col-md-4">
                    <div class="book-cover">
                        <img src="{{ $book->cover_url }}" alt="{{ $book->judul }}">
                    </div>
                </div>
                <div class="col-md-8">
                    <div class="book-body">
                        <h1 class="book-title">{{ $book->judul }}</h1>
                        <p class="book-author">
                            <i class="bi bi-person me-1"></i>{{ $book->pengarang ?? 'Penulis tidak diketahui' }}
                        </p>

                        <div class="mb-3">
                            @if($available > 0)
                                <span class="badge bg-success badge-avail"><i class="bi bi-check-circle me-1"></i>Tersedia</span>
                            @else
                                <span class="badge bg-danger badge-avail"><i class="bi bi-x-circle me-1"></i>Dipinjam</span>
                            @endif
                            <span class="badge bg-secondary badge-avail ms-1"><i class="bi bi-collection me-1"></i>{{ $total }} Eksemplar</span>
                        </div>

                        <ul class="meta-list">
                            <li><span>ISBN</span><span>{{ $book->isbn ?? '-' }}</span></li>
                            <li><span>Pengarang</span><span>{{ $book->pengarang ?: 'Belum dicatat' }}</span></li>
                            <li><span>Penerbit</span><span>{{ $book->penerbit ?: 'Belum dicatat' }}</span></li>
                            <li><span>Tahun Terbit</span><span>{{ $book->tahun_terbit ?: 'Belum dicatat' }}</span></li>
                            <li><span>Kategori</span><span>{{ $kategoriNama ?: '-' }}</span></li>
                            <li><span>Lokasi Rak</span><span>{{ $book->rakLokasi->nama ?? '-' }}</span></li>
                        </ul>

                        @if($book->deskripsi)
                            <h6 class="fw-bold">Deskripsi</h6>
                            <p class="deskripsi">{{ $book->deskripsi }}</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="reserve-box mt-4">
            @auth
                <h6><i class="bi bi-calendar-plus me-1"></i>Reservasi Buku</h6>
                <p>Ajukan reservasi untuk meminjam buku ini. Reservasi berlaku sesuai ketentuan perpustakaan.</p>
                <form method="POST" action="{{ route('opac.reserve', $book) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary btn-reserve">
                        <i class="bi bi-calendar-plus me-1"></i>Reservasi Buku
                    </button>
                </form>
            @else
                <h6><i class="bi bi-person-lock me-1"></i>Reservasi Buku</h6>
                <p class="mb-0">Silakan <a href="{{ route('login') }}">masuk</a> terlebih dahulu untuk melakukan reservasi buku.</p>
            @endauth
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
