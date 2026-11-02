@php
    $navMenus = $menus ?? \App\Models\LandingMenu::whereNull('parent_id')->orderBy('sort_order')->orderBy('id')->get();
    $navIcon = function ($value, $fallback = 'bi-dot') {
        $value = trim((string) $value);
        if ($value === '') {
            $value = $fallback;
        }
        if (preg_match('/\bfa[bsrl]?\b|\bfa-(solid|regular|light|thin|brands|duotone)\b/', $value)) {
            return $value;
        }
        if (str_contains($value, 'fa-')) {
            return 'fa-solid '.$value;
        }
        return str_contains($value, 'bi ') ? $value : 'bi '.$value;
    };
    // Anchor menu (#seksi) hanya valid di halaman landing; di halaman lain arahkan ke landing.
    $navHref = fn ($url) => str_starts_with((string) $url, '#') ? url('/').$url : $url;
    $navLogoPath = $settings['school.logo_perpustakaan'] ?? $settings['school.logo_sekolah'] ?? \App\Models\Setting::get('school.logo_sekolah');
    $navLogo = $navLogoPath ? route('media.public', ['path' => $navLogoPath]) : theme_asset('logo_sekolah');
    $navLibraryName = ($settings['library.nama_perpustakaan'] ?? null) ?: \App\Models\Setting::get('library.nama_perpustakaan', \App\Models\Setting::get('app.nama_aplikasi', config('app.name')));
    $navSchoolName = $settings['school.nama_sekolah'] ?? \App\Models\Setting::get('school.nama_sekolah');
@endphp

<header class="library-header">
    <nav class="navbar navbar-expand-lg fixed-top library-navbar {{ ($navbarSolid ?? false) ? 'is-solid' : '' }}" id="libraryNavbar" aria-label="Navigasi utama">
        <div class="container">
            <a class="navbar-brand" href="{{ url('/') }}#beranda" aria-label="Beranda {{ $navLibraryName }}">
                @if($navLogo)
                    <img src="{{ $navLogo }}" alt="Logo {{ $navSchoolName }}" class="logo-image">
                @else
                    <span class="logo-mark"><i class="bi bi-book-half"></i></span>
                @endif
                <span class="library-brand-copy"><strong>{{ $navLibraryName }}</strong>@if($navSchoolName)<small>{{ $navSchoolName }}</small>@endif</span>
            </a>
            <button class="navbar-toggler border-0 shadow-none" type="button" data-bs-toggle="collapse" data-bs-target="#mainMenu" aria-controls="mainMenu" aria-expanded="false" aria-label="Buka menu">
                <i class="bi bi-list fs-2"></i>
            </button>
            <div class="collapse navbar-collapse" id="mainMenu">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0">
                    @forelse($navMenus as $menu)
                        <li class="nav-item"><a class="nav-link" href="{{ $navHref($menu->url) }}"><i class="{{ $navIcon($menu->icon) }} d-lg-none me-1"></i>{{ $menu->name }}</a></li>
                    @empty
                        <li class="nav-item"><a class="nav-link" href="{{ url('/') }}#beranda">Beranda</a></li>
                        <li class="nav-item"><a class="nav-link" href="{{ url('/') }}#koleksi">Koleksi</a></li>
                        @if(!isset($newsItems) || $newsItems->isNotEmpty() || $calendarEvents->isNotEmpty())<li class="nav-item"><a class="nav-link" href="{{ url('/') }}#berita">Berita</a></li>@endif
                        <li class="nav-item"><a class="nav-link" href="{{ url('/') }}#kontak">Kontak</a></li>
                    @endforelse
                </ul>

                @guest
                    <a class="btn btn-primary btn-sm px-4" href="{{ route('login') }}"><i class="bi bi-box-arrow-in-right me-2"></i>Login</a>
                @endguest

                @auth
                    @php
                        $authUser = auth()->user();
                        $authName = $authUser->name ?? 'Pengguna';
                        $authRole = $authUser->roles->first()->name ?? 'pengguna';
                        $authRoleLabel = ucwords(str_replace('_', ' ', $authRole));
                        $avatarColor = theme('color.primary_color', '#1195AD');
                    @endphp
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <a class="btn btn-primary btn-sm px-3" href="{{ route('dashboard') }}"><i class="bi bi-speedometer2 me-1"></i>Dashboard</a>
                        <a class="btn btn-outline-primary btn-sm" href="{{ route('dashboard') }}" aria-label="Notifikasi"><i class="bi bi-bell"></i></a>
                        <div class="dropdown">
                            <a href="#" class="d-flex align-items-center text-decoration-none dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                <span class="rounded-circle d-inline-flex align-items-center justify-content-center text-white fw-bold" style="width:36px;height:36px;background:{{ $avatarColor }};" aria-hidden="true">{{ strtoupper(substr($authName, 0, 1)) }}</span>
                                <span class="ms-2 d-none d-lg-inline text-start">
                                    <strong class="d-block landing-user-name">{{ $authName }}</strong>
                                    <small class="text-muted landing-user-role">{{ $authRoleLabel }}</small>
                                </span>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-2">
                                <li class="px-3 py-2 border-bottom">
                                    <strong class="d-block">{{ $authName }}</strong>
                                    <small class="text-muted">{{ $authRoleLabel }}</small>
                                </li>
                                <li><a class="dropdown-item" href="{{ route('dashboard') }}"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a></li>
                                @if($authUser->anggota)
                                    @if(menu_can('permohonan.katalog', 'view'))<li><a class="dropdown-item" href="{{ route('permohonan.riwayat') }}"><i class="bi bi-journal-bookmark me-2"></i>Riwayat Permohonan</a></li>@endif
                                @endif
                                @if($authUser->hasAnyRole(['pustakawan', 'kepala_perpustakaan', 'super_admin']))
                                    <li><a class="dropdown-item" href="{{ route('koleksi.buku.index') }}"><i class="bi bi-book me-2"></i>Manajemen Buku</a></li>
                                @endif
                                @if($authUser->hasAnyRole(['super_admin', 'kepala_sekolah', 'kepala_perpustakaan']))
                                    <li><a class="dropdown-item" href="{{ route('laporan.index') }}"><i class="bi bi-graph-up me-2"></i>Laporan</a></li>
                                @endif
                                <li><hr class="dropdown-divider"></li>
                                @if($authUser->anggota)
                                    <li><a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="bi bi-person me-2"></i>Profil Saya</a></li>
                                @endif
                                <li><a class="dropdown-item" href="{{ route('password.change') }}"><i class="bi bi-key me-2"></i>Ganti Password</a></li>

                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <a class="dropdown-item text-danger" href="#" onclick="event.preventDefault(); document.getElementById('logout-form-landing').submit();">
                                        <i class="bi bi-box-arrow-right me-2"></i>Logout
                                    </a>
                                    <form id="logout-form-landing" action="{{ route('logout') }}" method="POST" class="d-none">@csrf</form>
                                </li>
                            </ul>
                        </div>
                    </div>
                @endauth
            </div>
        </div>
    </nav>
</header>