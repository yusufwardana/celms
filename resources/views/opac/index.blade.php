<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ theme('color.primary_color', '#1195AD') }}">
    <title>OPAC — {{ $libraryName ?? theme('nama_perpustakaan', config('app.name')) }}</title>
    @if(theme_asset('favicon'))
        <link rel="icon" href="{{ theme_asset('favicon') }}">
    @endif
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    @php($themeFontUrl = theme_google_fonts_url())
    @if($themeFontUrl)
        <link href="{{ $themeFontUrl }}" rel="stylesheet">
    @endif
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/custom.css') }}?v={{ filemtime(public_path('css/custom.css')) }}" rel="stylesheet">
    <style id="theme-variables">
        {!! $themeCss ?? '' !!}
    </style>
    @if(theme('custom.css'))
        <style id="theme-custom-css">{!! theme('custom.css') !!}</style>
    @endif
</head>
<body class="bg-light">
@include('partials.landing-navbar', ['navbarSolid' => true])

<main class="container py-4" style="margin-top: 90px;">
    <div class="row mb-4">
        <div class="col-12">
            <h1 class="h3 mb-1"><i class="bi bi-search me-2"></i>Katalog Online (OPAC)</h1>
            <p class="text-muted mb-0">Temukan koleksi buku perpustakaan dengan mudah.</p>
        </div>
    </div>

    <div class="card shadow-sm border-0 mb-4">
        <div class="card-body">
            <form method="GET" action="{{ route('opac.index') }}" class="row g-3">
                <div class="col-md-5">
                    <label for="q" class="form-label">Kata Kunci</label>
                    <input type="text" name="q" id="q" class="form-control" placeholder="Judul, penulis, ISBN, penerbit, tahun..." value="{{ $filters['q'] ?? '' }}">
                </div>
                <div class="col-md-4">
                    <label for="kategori" class="form-label">Kategori</label>
                    <select name="kategori" id="kategori" class="form-select">
                        <option value="">Semua Kategori</option>
                        @foreach($categories as $kategori)
                            <option value="{{ $kategori->id }}" @selected(($filters['kategori'] ?? '') == $kategori->id)>
                                {{ $kategori->kode_ddc ? $kategori->kode_ddc . ' — ' : '' }}{{ $kategori->nama_kategori }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-search me-1"></i>Cari
                    </button>
                </div>
            </form>
        </div>
    </div>

    @if(session('opac_flash'))
        @php($opacFlash = session('opac_flash'))
        <div class="alert alert-{{ ($opacFlash['status'] ?? 'success') === 'error' ? 'danger' : 'success' }} alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle me-1"></i>{{ $opacFlash['message'] ?? '' }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger" role="alert">{{ session('error') }}</div>@endif
    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-muted mb-0">Menampilkan <strong>{{ $books->total() }}</strong> buku</p>
    </div>

    @if($books->count())
        <div class="row g-4">
            @foreach($books as $buku)
                <div class="col-md-6 col-lg-4 col-xl-3">
                    <article class="card h-100 shadow-sm border-0 book-card-modern">
                        <a href="{{ route('opac.show', $buku) }}" class="book-cover-link" aria-label="Lihat {{ $buku->judul }}">
                            <span class="book-cover-generated cover-tone-{{ $buku->id % 5 }}" @if($buku->cover_image) hidden @endif><span>{{ $libraryName ?? theme('nama_perpustakaan', config('app.name')) }}</span><strong>{{ $buku->judul }}</strong><small>{{ $buku->pengarang ?: 'Penulis belum dicatat' }}</small><i class="bi bi-book" aria-hidden="true"></i></span>
                            @if($buku->cover_image)<img src="{{ $buku->cover_url }}" alt="Cover {{ $buku->judul }}" width="320" height="427" loading="lazy" decoding="async" data-book-cover>@endif
                        </a>
                        <div class="book-card-body d-flex flex-column flex-grow-1">
                            <div class="d-flex justify-content-between align-items-start gap-2"><span class="book-category">{{ $buku->kategori->first()->nama_kategori ?? 'Umum' }}</span>
                                @if($buku->available_eksemplar_count > 0)<span class="availability is-available"><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Tersedia</span>@else<span class="availability is-unavailable"><i class="bi bi-dash-circle-fill" aria-hidden="true"></i>Sedang tidak tersedia</span>@endif
                            </div>
                            <h2 class="h5 mt-2 mb-1"><a class="text-decoration-none" href="{{ route('opac.show', $buku) }}">{{ $buku->judul }}</a></h2>
                            <p>{{ $buku->pengarang ?: 'Penulis belum dicatat' }}</p>
                            @if($buku->deskripsi)<p class="card-text small text-secondary">{{ \Illuminate\Support\Str::limit($buku->deskripsi, 120) }}</p>@endif
                            <div class="d-flex justify-content-between align-items-center mt-auto pt-2"><span class="small text-muted"><i class="bi bi-collection me-1"></i>{{ $buku->eksemplar_count }} eksemplar</span><a href="{{ route('opac.show', $buku) }}" class="btn btn-sm btn-outline-primary">Detail</a></div>
                            <div class="mt-2">
                                @if($buku->available_eksemplar_count <= 0)
                                    <button type="button" class="btn btn-light text-muted w-100" disabled><i class="bi bi-ban me-1"></i>Tidak Tersedia</button>
                                @elseif(auth()->check() && ! menu_can('permohonan.katalog', 'create'))
                                    <button type="button" class="btn btn-light text-muted w-100" disabled title="Akun ini tidak memiliki akses untuk mengajukan peminjaman."><i class="bi bi-lock me-1"></i>Pinjam</button>
                                @elseif(in_array($buku->id, session('borrow_cart', [])))
                                    <a href="{{ route('permohonan.cart') }}" class="btn btn-success w-100"><i class="bi bi-check-lg me-1"></i>Di Keranjang</a>
                                @elseif(auth()->check())
                                    <form action="{{ route('permohonan.cart.add') }}" method="POST">@csrf<input type="hidden" name="buku_id" value="{{ $buku->id }}"><button type="submit" class="btn btn-outline-primary w-100"><i class="bi bi-cart-plus me-1"></i>Pinjam</button></form>
                                @else
                                    <a href="{{ route('login') }}" class="btn btn-outline-primary w-100"><i class="bi bi-box-arrow-in-right me-1"></i>Masuk untuk Pinjam</a>
                                @endif
                            </div>
                        </div>
                    </article>
                </div>
            @endforeach
        </div>
        <div class="mt-4">{{ $books->appends(request()->query())->links() }}</div>
    @else
        <div class="text-center py-5"><i class="bi bi-inbox display-4 text-muted"></i><p class="text-muted mt-3 mb-0">Tidak ada buku yang ditemukan.</p></div>
    @endif
</main>

<footer class="bg-dark text-white-50 py-4 mt-4">
    <div class="container text-center small">
        &copy; {{ date('Y') }} {{ $libraryName ?? theme('nama_perpustakaan', config('app.name')) }} — {{ theme('nama_sekolah', '') }}
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
