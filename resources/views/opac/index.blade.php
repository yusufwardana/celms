<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ theme('color.primary_color', '#1195AD') }}">
    <title>OPAC — {{ theme('nama_perpustakaan', 'Katalog Perpustakaan') }}</title>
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

    <div class="d-flex justify-content-between align-items-center mb-3">
        <p class="text-muted mb-0">Menampilkan <strong>{{ $books->total() }}</strong> buku</p>
    </div>

    @if($books->count())
        <div class="row g-4">
            @foreach($books as $buku)
                <div class="col-md-6 col-lg-4">
                    <div class="card h-100 shadow-sm border-0">
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <span class="badge bg-primary-subtle text-primary-emphasis">{{ $buku->kategori->first()->nama_kategori ?? 'Umum' }}</span>
                                @if($buku->available_eksemplar_count > 0)
                                    <span class="badge bg-success-subtle text-success-emphasis"><i class="bi bi-check-circle me-1"></i>Tersedia</span>
                                @else
                                    <span class="badge bg-danger-subtle text-danger-emphasis"><i class="bi bi-x-circle me-1"></i>Dipinjam</span>
                                @endif
                            </div>
                            <h5 class="card-title h6 mb-1">{{ $buku->judul }}</h5>
                            <p class="text-muted small mb-2">{{ $buku->pengarang }}</p>
                            <p class="card-text small text-secondary flex-grow-1">
                                {{ \Illuminate\Support\Str::limit($buku->deskripsi ?? '', 120) }}
                            </p>
                            <div class="d-flex justify-content-between align-items-center mt-2">
                                <span class="small text-muted"><i class="bi bi-collection me-1"></i>{{ $buku->eksemplar_count }} eksemplar</span>
                                <a href="{{ route('opac.show', $buku) }}" class="btn btn-sm btn-outline-primary">Detail</a>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4">
            {{ $books->appends(request()->query())->links() }}
        </div>
    @else
        <div class="text-center py-5">
            <i class="bi bi-inbox display-4 text-muted"></i>
            <p class="text-muted mt-3 mb-0">Tidak ada buku yang ditemukan.</p>
        </div>
    @endif
</main>

<footer class="bg-dark text-white-50 py-4 mt-4">
    <div class="container text-center small">
        &copy; {{ date('Y') }} {{ theme('nama_perpustakaan', 'Perpustakaan') }} — {{ theme('nama_sekolah', '') }}
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
</｜DSML｜tool>