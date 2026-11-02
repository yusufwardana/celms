<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @php
        $setting = fn ($key, $default = null) => $settings[$key] ?? $default;
        $metaTitle = $settings['seo.meta_title'] ?? 'Perpustakaan Sekolah';
        $metaDescription = $settings['seo.meta_description'] ?? 'Temukan koleksi, layanan, dan program literasi Perpustakaan Sekolah.';
        $canonicalUrl = route('landing');
        $ogImage = ! empty($settings['seo.og_image']) ? route('media.public', ['path' => $settings['seo.og_image']]) : null;
        $schoolName = $settings['school.nama_sekolah'] ?? 'Sekolah';
        $libraryName = ($settings['library.nama_perpustakaan'] ?? null) ?: ($settings['app.nama_aplikasi'] ?? config('app.name'));
        $announcements = $contents['announcement'] ?? collect();
        $services = $contents['service'] ?? collect();
        $newsItems = $contents['news'] ?? collect();
        $calendarEvents = $contents['calendar_event'] ?? collect();
        $marketingPrograms = $contents['literacy_program'] ?? collect();
        $downloads = $contents['download'] ?? collect();
        $galleryItems = $contents['gallery'] ?? collect();
        $achievementItems = $contents['achievement'] ?? collect();
        $testimonialItems = $contents['testimonial'] ?? collect();
        $faqs = $contents['faq'] ?? collect();
        $heroImage = $setting('landing.hero_image') ? route('media.public', ['path' => $setting('landing.hero_image')]) : null;
    @endphp
    <meta name="description" content="{{ $metaDescription }}">
    <meta name="keywords" content="{{ $settings['seo.meta_keyword'] ?? 'perpustakaan sekolah, katalog buku, literasi sekolah' }}">
    <meta name="author" content="{{ $libraryName }}">
    <meta name="theme-color" content="#0891B2">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="canonical" href="{{ $canonicalUrl }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $metaTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ $canonicalUrl }}">
    @if($ogImage)<meta property="og:image" content="{{ $ogImage }}">@endif
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $metaTitle }}">
    <meta name="twitter:description" content="{{ $metaDescription }}">
    @if($ogImage)<meta name="twitter:image" content="{{ $ogImage }}">@endif
    <title>{{ $metaTitle }}</title>
    @if(theme_asset('favicon'))<link rel="icon" href="{{ theme_asset('favicon') }}">@endif
    @php($themeFontUrl = theme_google_fonts_url())
    @if($themeFontUrl)<link href="{{ $themeFontUrl }}" rel="stylesheet">@endif
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/custom.css') }}?v={{ filemtime(public_path('css/custom.css')) }}" rel="stylesheet">
    <style id="theme-variables">{!! $themeCss ?? '' !!}</style>
    @if(theme('custom.css'))<style id="theme-custom-css">{!! theme('custom.css') !!}</style>@endif
    @php($structuredData = json_encode(['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => $libraryName, 'url' => $canonicalUrl, 'potentialAction' => ['@type' => 'SearchAction', 'target' => route('opac.index').'?q={search_term_string}', 'query-input' => 'required name=search_term_string']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT))
    <script type="application/ld+json">{!! $structuredData !!}</script>
</head>
<body data-theme-mode="{{ theme('general.mode', 'light') }}" data-animation="{{ theme('general.animation', true) ? 'enabled' : 'disabled' }}" data-button-style="{{ theme('landing.button_style', 'rounded') }}">
@include('partials.landing-navbar')
<main>
    @if($announcements->isNotEmpty())
        <section class="announcement-strip" id="pengumuman" aria-label="Pengumuman">
            <div class="container announcement-strip-inner"><span class="announcement-label"><i class="bi bi-megaphone" aria-hidden="true"></i> Info</span><div class="announcement-items">
                @foreach($announcements as $announcement)<span>{{ $announcement->title }}{{ $announcement->description ? ' — '.$announcement->description : '' }}</span>@endforeach
            </div></div>
        </section>
    @endif

    <section class="hero-library" id="beranda"><div class="container"><div class="hero-grid">
        <div class="hero-copy reveal"><span class="hero-eyebrow"><i class="bi bi-book-half" aria-hidden="true"></i> Perpustakaan Digital Sekolah</span><h1>{{ $setting('landing.hero_title', 'Temukan pengetahuan untuk langkah berikutnya.') }}</h1><p class="hero-lead">{{ $setting('landing.hero_subtitle', 'Cari koleksi buku, cek ketersediaan, dan gunakan layanan perpustakaan dalam satu tempat.') }}</p>
            <form class="search-box hero-search" action="{{ route('opac.index') }}" method="GET" role="search"><label class="visually-hidden" for="landing-book-search">Cari koleksi buku</label><i class="bi bi-search" aria-hidden="true"></i><input id="landing-book-search" type="search" name="q" placeholder="Cari judul, penulis, penerbit, atau ISBN..." autocomplete="off"><button type="submit"><span>Cari Buku</span><i class="bi bi-arrow-up-right" aria-hidden="true"></i></button></form>
            @if($categories->isNotEmpty())<div class="hero-shortcuts" aria-label="Kategori populer"><span>Jelajahi:</span>@foreach($categories->take(4) as $category)<a href="{{ route('opac.index', ['kategori' => $category->id]) }}">{{ $category->nama_kategori }}</a>@endforeach</div>@endif
        </div>
        <div class="hero-art reveal slide-left">@if($heroImage)<img src="{{ $heroImage }}" alt="Ruang perpustakaan {{ $schoolName }}" width="720" height="540" fetchpriority="high">@else<div class="library-visual-placeholder" role="img" aria-label="Ilustrasi rak buku perpustakaan"><div class="visual-shelf shelf-back"></div><div class="visual-shelf shelf-mid"></div><div class="visual-shelf shelf-front"></div><i class="bi bi-book-half visual-book visual-book-one" aria-hidden="true"></i><i class="bi bi-journal-richtext visual-book visual-book-two" aria-hidden="true"></i><i class="bi bi-book visual-book visual-book-three" aria-hidden="true"></i><span class="visual-tag"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> Koleksi siap dijelajahi</span></div>@endif</div>
    </div></div></section>

    @if($setting('library.jam_operasional') || $setting('library.hari_operasional') || $setting('library.info_libur'))
    <aside class="container library-hours" aria-label="Jam layanan"><i class="bi bi-clock" aria-hidden="true"></i><div><strong>Jam layanan</strong><span>{{ $setting('library.hari_operasional') }} @if($setting('library.jam_operasional')) @if($setting('library.hari_operasional')) · @endif {{ $setting('library.jam_operasional') }} @endif</span>@if($setting('library.info_libur'))<small>{{ $setting('library.info_libur') }}</small>@endif</div><a href="#kontak">Hubungi perpustakaan <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></aside>
    @endif
    <section class="stats-section" aria-label="Statistik perpustakaan"><div class="container"><div class="stats-grid">
        @php($statLabels = ['total_titles' => 'Judul Buku', 'total_copies' => 'Eksemplar', 'available_copies' => 'Tersedia', 'active_members' => 'Anggota Aktif', 'current_loans' => 'Buku Sedang Dipinjam', 'loans_this_year' => 'Peminjaman Tahun Ini'])
        @php($statIcons = ['total_titles' => 'bi-book', 'total_copies' => 'bi-collection', 'available_copies' => 'bi-check2-circle', 'active_members' => 'bi-people', 'current_loans' => 'bi-journal-arrow-up', 'loans_this_year' => 'bi-graph-up-arrow'])
        @foreach($statistics as $key => $value)<article class="stat-card reveal"><i class="{{ $statIcons[$key] ?? 'bi-info-circle' }}" aria-hidden="true"></i><div><strong>{{ number_format((int) $value, 0, ',', '.') }}</strong><span>{{ $statLabels[$key] ?? $key }}</span></div></article>@endforeach
    </div></div></section>

    @if($setting('landing.profile_description') || $setting('school.deskripsi'))
    <section class="section-space section-tint" id="profil"><div class="container"><div class="section-heading"><div><span class="section-kicker">Profil perpustakaan</span><h2>{{ $setting('landing.profile_title') ?: $libraryName }}</h2></div></div><div class="library-profile-copy">{!! \App\Support\LandingHtml::render($setting('landing.profile_description') ?: $setting('school.deskripsi')) !!}</div></div></section>
    @endif

    <section class="section-space" id="koleksi"><div class="container"><div class="section-heading reveal"><div><span class="section-kicker">Koleksi</span><h2>Mulai dari buku yang tepat.</h2><p>Temukan koleksi terbaru dan bacaan yang paling sering dipinjam.</p></div><a class="section-link" href="{{ route('opac.index') }}">Cari Buku <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></div>
        @foreach([['items' => $latestBooks, 'number' => '01', 'title' => 'Koleksi terbaru', 'description' => 'Tambahan terbaru dalam katalog sekolah.'], ['items' => $popularBooks, 'number' => '02', 'title' => 'Paling sering dipinjam', 'description' => 'Ranking berdasarkan aktivitas peminjaman yang sah.']] as $discovery)
            @if($discovery['items']->isNotEmpty())<div class="book-discovery-block {{ $discovery['number'] === '02' ? 'popular-block' : '' }}"><div class="discovery-label"><span class="discovery-number">{{ $discovery['number'] }}</span><div><h3>{{ $discovery['title'] }}</h3><p>{{ $discovery['description'] }}</p></div></div><div class="book-grid">@foreach($discovery['items'] as $book)<article class="book-card book-card-modern reveal" @if($discovery['number'] === '02') data-popular-book="{{ $book->id }}" @endif><a href="{{ route('opac.show', $book) }}" class="book-cover-link"><span class="book-cover-generated cover-tone-{{ $book->id % 5 }}" @if($book->cover_image) hidden @endif><span>{{ $libraryName }}</span><strong>{{ $book->judul }}</strong><small>{{ $book->pengarang ?: 'Penulis belum dicatat' }}</small><i class="bi bi-book" aria-hidden="true"></i></span>@if($book->cover_image)<img src="{{ $book->cover_url }}" alt="Cover {{ $book->judul }}" width="320" height="427" loading="lazy" decoding="async" data-book-cover>@endif</a><div class="book-card-body"><span class="book-category">{{ $book->kategori->first()->nama_kategori ?? 'Koleksi umum' }}</span><h4><a href="{{ route('opac.show', $book) }}">{{ $book->judul }}</a></h4><p>{{ $book->pengarang ?: 'Penulis belum dicatat' }}</p><span class="availability {{ ($book->available_eksemplar_count ?? 0) > 0 ? 'is-available' : 'is-unavailable' }}"><i class="bi {{ ($book->available_eksemplar_count ?? 0) > 0 ? 'bi-check-circle-fill' : 'bi-dash-circle-fill' }}" aria-hidden="true"></i>{{ ($book->available_eksemplar_count ?? 0) > 0 ? 'Tersedia' : 'Sedang tidak tersedia' }}</span></div></article>@endforeach</div></div>@endif
        @endforeach
    </div></section>

    @if($categories->isNotEmpty())<section class="section-space section-tint" id="kategori"><div class="container"><div class="section-heading reveal"><div><span class="section-kicker">Jelajah katalog</span><h2>Cari berdasarkan minatmu.</h2></div><span class="section-note">{{ $categorizedTitleCount }} judul dalam kategori</span></div><p class="text-muted small">Satu judul dapat masuk beberapa kategori.</p><div class="category-grid-modern">@foreach($categories as $category)<a class="category-card-modern reveal" href="{{ route('opac.index', ['kategori' => $category->id]) }}"><span class="category-icon"><i class="bi bi-bookmark" aria-hidden="true"></i></span><span><strong>{{ $category->nama_kategori }}</strong><small>{{ $category->buku_count }} judul</small></span><i class="bi bi-arrow-up-right category-arrow" aria-hidden="true"></i></a>@endforeach</div></div></section>@endif
    @if($services->isNotEmpty())<section class="section-space" id="layanan"><div class="container"><div class="section-heading reveal"><div><span class="section-kicker">Layanan</span><h2>Perpustakaan yang membantu kegiatan belajar.</h2></div></div><div class="service-grid-modern">@foreach($services as $service)<article class="service-card-modern reveal"><span class="service-icon"><i class="{{ $service->icon ?: 'bi bi-headset' }}" aria-hidden="true"></i></span><h3>{{ $service->title }}</h3><p>{{ $service->description }}</p>@if($service->button_url)<a href="{{ $service->button_url }}">{{ $service->button_text ?: 'Selengkapnya' }} <i class="bi bi-arrow-right" aria-hidden="true"></i></a>@endif</article>@endforeach</div></div></section>@endif
    @if($literacyPrograms->isNotEmpty() || $marketingPrograms->isNotEmpty())<section class="section-space gls-section" id="literasi"><div class="container"><div class="gls-layout"><div class="gls-intro reveal"><span class="section-kicker section-kicker-dark">GLS / Literasi</span><h2>Budaya baca tumbuh dari kebiasaan kecil.</h2><p>{{ $marketingPrograms->first()->description ?? 'Program literasi sekolah menghubungkan siswa, guru, dan koleksi untuk menjadikan membaca bagian dari keseharian.' }}</p><a class="btn btn-light" href="{{ route('login') }}">Masuk untuk Mengikuti Program <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></div><div class="program-list">@foreach($literacyPrograms as $program)<article class="program-card reveal"><div><span class="program-status">Program aktif</span><h3>{{ $program->nama_program }}</h3><p>{{ $program->deskripsi ?: 'Program literasi sekolah.' }}</p></div><dl><div><dt>Periode</dt><dd>{{ $program->periode_mulai?->format('d M Y') }} — {{ $program->periode_selesai?->format('d M Y') }}</dd></div><div><dt>Target baca</dt><dd>{{ $program->target_baca }} buku</dd></div><div><dt>Peserta</dt><dd>{{ $program->active_participant_count }} terdaftar</dd></div></dl></article>@endforeach</div></div></div></section>@endif
    @if($newsItems->isNotEmpty() || $calendarEvents->isNotEmpty())
        <section class="section-space" id="berita">
            <div class="container">
                <div class="section-heading reveal"><div><span class="section-kicker">Informasi</span><h2>Ikuti kabar perpustakaan.</h2></div></div>
                <div class="news-events-grid">
                    @if($newsItems->isNotEmpty())
                        <div class="news-column"><div class="subsection-heading"><h3>Berita terbaru</h3></div>
                            @foreach($newsItems as $news)
                                <article class="news-row reveal"><span class="news-placeholder"><i class="bi bi-newspaper" aria-hidden="true"></i></span><div><time>{{ optional($news->published_at ?? $news->content_date ?? $news->created_at)->format('d M Y') }}</time><h4><a href="{{ route('berita.show', $news->slug) }}">{{ $news->title }}</a></h4><p>{{ \Illuminate\Support\Str::limit($news->description, 100) }}</p></div></article>
                            @endforeach
                        </div>
                    @endif
                    @if($calendarEvents->isNotEmpty())
                        <div class="events-column"><div class="subsection-heading"><h3>Agenda</h3></div>
                            @foreach($calendarEvents as $event)
                                <article class="event-row reveal"><span class="event-date"><strong>{{ $event->content_date?->format('d') ?? '—' }}</strong><small>{{ $event->content_date?->format('M') ?? 'Info' }}</small></span><div><h4>{{ $event->title }}</h4><p>{{ $event->description }}</p></div></article>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </section>
    @endif

    @if($galleryItems->isNotEmpty() || $achievementItems->isNotEmpty() || $testimonialItems->isNotEmpty() || $faqs->isNotEmpty() || $downloads->isNotEmpty())
        <section class="section-space optional-content"><div class="container">
            @if($achievementItems->isNotEmpty())<div class="optional-block" id="prestasi"><div class="subsection-heading"><h3>Prestasi</h3></div><div class="achievement-strip">@foreach($achievementItems as $item)<article class="achievement-card-compact reveal"><i class="bi bi-award" aria-hidden="true"></i><strong>{{ $item->title }}</strong><span>{{ $item->description }}</span></article>@endforeach</div></div>@endif
            @if($testimonialItems->isNotEmpty())<div class="optional-block" id="testimoni"><div class="subsection-heading"><h3>Testimoni</h3></div><div class="testimonial-strip">@foreach($testimonialItems as $item)<blockquote class="testimonial-compact reveal">{{ $item->description ?: $item->body }}<cite>{{ $item->title }}</cite></blockquote>@endforeach</div></div>@endif
            @if($faqs->isNotEmpty())<div class="optional-block" id="faq"><div class="subsection-heading"><h3>Pertanyaan umum</h3></div><div class="accordion" id="landingFaq">@foreach($faqs as $faq)<div class="accordion-item"><h4 class="accordion-header"><button class="accordion-button {{ $loop->first ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#faq-{{ $faq->id }}">{{ $faq->title }}</button></h4><div id="faq-{{ $faq->id }}" class="accordion-collapse collapse {{ $loop->first ? 'show' : '' }}" data-bs-parent="#landingFaq"><div class="accordion-body">{!! nl2br(e($faq->body)) !!}</div></div></div>@endforeach</div></div>@endif
            @if($galleryItems->isNotEmpty())<div class="optional-block" id="galeri"><div class="subsection-heading"><h3>Dokumentasi</h3></div><div class="gallery-compact">@foreach($galleryItems as $item)@if($item->image)<figure class="gallery-item reveal" data-lightbox-src="{{ route('media.public', ['path' => $item->image]) }}" tabindex="0" role="button" aria-label="Perbesar dokumentasi"><img src="{{ route('media.public', ['path' => $item->image]) }}" alt="{{ $item->title ?: 'Dokumentasi perpustakaan' }}" width="320" height="220" loading="lazy" decoding="async"></figure>@endif @endforeach</div></div>@endif
            @if($downloads->isNotEmpty())<div class="optional-block downloads-compact"><div class="subsection-heading"><h3>Unduhan</h3></div>@foreach($downloads as $download)@if($download->attachment)<a href="{{ route('landing.attachment', $download->id) }}" download><i class="bi bi-download" aria-hidden="true"></i>{{ $download->title }}</a>@endif @endforeach</div>@endif
        </div></section>
    @endif
    <section class="cta-section"><div class="container"><div class="cta-panel reveal"><div><span class="section-kicker section-kicker-dark">Siap membaca?</span><h2>Temukan buku yang kamu cari.</h2><p>Jelajahi koleksi perpustakaan sekolah dan cek ketersediaannya langsung.</p></div><a class="btn btn-light btn-lg" href="{{ route('opac.index') }}">Jelajahi Katalog <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></div></div></section>
</main>
<div class="lightbox" id="galleryLightbox" role="dialog" aria-modal="true" aria-label="Pratinjau foto galeri"><button type="button" class="lightbox-close" id="lightboxClose" aria-label="Tutup pratinjau"><i class="bi bi-x-lg" aria-hidden="true"></i></button><img alt="Pratinjau foto galeri" id="lightboxImage"></div>
    <footer class="school-footer"><div class="container footer-grid"><div><div class="footer-logo">@if(theme_asset('logo_footer'))<img src="{{ theme_asset('logo_footer') }}" alt="Logo {{ $schoolName }}" width="140" height="40">@else<i class="bi bi-book-half" aria-hidden="true"></i>@endif<span>{{ $libraryName }}</span></div><p>{{ $setting('footer.description', 'Layanan informasi, koleksi, dan literasi untuk warga sekolah.') }}</p></div><div><h2>Tautan</h2><a href="#koleksi">Koleksi</a>@if($services->isNotEmpty())<a href="#layanan">Layanan</a>@endif @if($newsItems->isNotEmpty() || $calendarEvents->isNotEmpty())<a href="#berita">Informasi</a>@endif<a href="{{ route('opac.index') }}">OPAC</a></div><div id="kontak"><h2>Kontak</h2>@if($setting('contact.alamat'))<p>{{ $setting('contact.alamat') }}</p>@endif @if($setting('contact.email'))<p>{{ $setting('contact.email') }}</p>@endif @if($setting('contact.telepon'))<p>{{ $setting('contact.telepon') }}</p>@endif</div></div><div class="container copyright">© {{ date('Y') }} {{ $schoolName }}</div></footer>
<button class="celms-install-button" id="celmsInstallButton" type="button" hidden>Instal aplikasi</button>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script><script src="{{ asset('js/landing.js') }}?v={{ filemtime(public_path('js/landing.js')) }}" data-service-worker="/service-worker.js" defer></script>
</body>
</html>
