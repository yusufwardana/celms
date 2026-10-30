@php
    // Menu dinamis berbasis permission (RBAC). Bila tabel menu belum di-seed,
    // $dynamicMenu akan kosong dan sidebar memakai fallback statis di bawah
    // sehingga fitur navigasi lama tetap berfungsi.
    $dynamicMenu = auth()->check() ? sidebar_menu() : [];
    $showNav = auth()->check();
@endphp

<nav id="sidebar" aria-label="Navigasi utama">
    <div class="sidebar-brand">
        <i class="fa-solid fa-book-open-reader"></i>
        <span>DEV<span class="brand-accent">LIB</span></span>
    </div>


    <ul class="sidebar-nav">
        @if($showNav && !empty($dynamicMenu))
            {{-- =========================================================
                 SIDEBAR DINAMIS: otomatis membaca permission dari database.
                 Menu tanpa hak akses tidak akan ditampilkan.
            ========================================================== --}}
            <li class="mt-2 mb-2 text-muted small fw-bold px-4 text-uppercase">Menu</li>

            @foreach ($dynamicMenu as $item)
                @if(empty($item['children']))
                    <li>
                        <a href="{{ $item['url'] }}"
                           class="{{ $item['route'] && request()->routeIs($item['route']) ? 'active' : '' }}"
                           @if($item['key'] === 'landing') target="_blank" @endif>
                            <i class="{{ $item['icon'] ?? 'fa-solid fa-circle' }}"></i>
                            <span>{{ $item['title'] }}</span>
                        </a>
                    </li>
                @else
                    @php $collapseId = 'menu-'.\Illuminate\Support\Str::slug($item['key']); @endphp
                    @php
                            $isParentActive = false;
                            foreach ($item['children'] as $child) {
                                if ($child['route'] && request()->routeIs($child['route'])) {
                                    $isParentActive = true;
                                    break;
                                }
                            }
                    @endphp
                    <li>
                        <a href="#{{ $collapseId }}" data-bs-toggle="collapse" role="button" aria-controls="{{ $collapseId }}" aria-expanded="{{ $isParentActive ? 'true' : 'false' }}"
                           class="d-flex justify-content-between align-items-center">
                            <span>
                                <i class="{{ $item['icon'] ?? 'fa-solid fa-folder' }}"></i>
                                <span>{{ $item['title'] }}</span>
                            </span>
                            <i class="fa-solid fa-angle-down small"></i>
                        </a>
                        <ul class="collapse{{ $isParentActive ? ' show' : '' }} list-unstyled ps-3" id="{{ $collapseId }}">
                            @foreach ($item['children'] as $child)
                                <li>
                                    <a href="{{ $child['url'] }}"
                                       class="{{ $child['route'] && request()->routeIs($child['route']) ? 'active' : '' }}">
                                        <i class="{{ $child['icon'] ?? 'fa-solid fa-angle-right' }}"></i>
                                        <span>{{ $child['title'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </li>
                @endif
            @endforeach
        @elseif($showNav)
            {{-- =========================================================
                 FALLBACK STATIS (dipakai bila menu belum di-seed).
                 Mempertahankan navigasi lama agar tidak ada fitur yang hilang.
            ========================================================== --}}
            <li class="mt-2 mb-2 text-muted small fw-bold px-4 text-uppercase">Menu Utama</li>

            <li>
                <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">
                    <i class="fa-solid fa-grid-2"></i> <span>Dashboard</span>
                </a>
            </li>
            <li>
                <a href="{{ route('landing') }}" target="_blank">
                    <i class="fa-solid fa-house"></i> <span>Lihat Landing Page</span>
                </a>
            </li>
            <li>
                <a href="{{ route('anggota.index') }}" class="{{ request()->routeIs('anggota.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-users"></i> <span>Data Anggota</span>
                </a>
            </li>

            <li class="mt-4 mb-2 text-muted small fw-bold px-4 text-uppercase">Koleksi & Sirkulasi</li>

            <li>
                <a href="{{ route('koleksi.buku.index') }}" class="{{ request()->routeIs('koleksi.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-book"></i> <span>Katalog Buku</span>
                </a>
            </li>
            @if(user_can('permohonan.admin.view'))
                <li>
                    <a href="{{ route('permohonan.admin.index') }}" class="{{ request()->routeIs('permohonan.admin.*') ? 'active' : '' }}">
                        <i class="fa-solid fa-right-left"></i> <span>Sirkulasi / Peminjaman</span>
                    </a>
                </li>
            @endif
            @if(user_can('sirkulasi.denda.view'))
                <li>
                    <a href="{{ route('sirkulasi.denda.index') }}" class="{{ request()->routeIs('sirkulasi.denda.*') ? 'active' : '' }}">
                        <i class="fa-solid fa-money-bill-wave"></i> <span>Denda & Keterlambatan</span>
                    </a>
                </li>
            @endif
            @if(user_can('koleksi.inventaris.view'))
            <li>
                <a href="{{ route('koleksi.inventaris.index') }}" class="{{ request()->routeIs('koleksi.inventaris.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-boxes-stacked"></i> <span>Inventaris</span>
                </a>
            </li>
            @endif
            @if(user_can('sarpras.view'))
            <li>
                <a href="{{ route('sarpras.index') }}" class="{{ request()->routeIs('sarpras.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-chair"></i> <span>Sarpras</span>
                </a>
            </li>
            @endif

            <li class="mt-4 mb-2 text-muted small fw-bold px-4 text-uppercase">Laporan & Pengaturan</li>

            <li>
                <a href="{{ route('laporan.index') }}" class="{{ request()->routeIs('laporan.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-chart-pie"></i> <span>Laporan Akreditasi</span>
                </a>
            </li>
            <li>
                <a href="{{ route('system.update') }}" class="{{ request()->routeIs('system.update*') ? 'active' : '' }}">
                    <i class="fa-solid fa-gear"></i> <span>Update Sistem</span>
                </a>
            </li>
            @can('view', \App\Models\ThemeSetting::class)
            <li>
                <a href="{{ route('system.theme.index') }}" class="{{ request()->routeIs('system.theme.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-palette"></i> <span>Theme Manager</span>
                </a>
            </li>
            @endcan
            @can('view', \App\Models\Menu::class)
            <li>
                <a href="{{ route('system.permissions.index') }}" class="{{ request()->routeIs('system.permissions.*') ? 'active' : '' }}">
                    <i class="fa-solid fa-user-lock"></i> <span>Menu Permission</span>
                </a>
            </li>
            @endcan
        @endif

        <li class="mt-5">
            <button type="submit" form="logout-form-sidebar" class="sidebar-logout text-danger">
                <i class="fa-solid fa-arrow-right-from-bracket"></i> <span>Logout</span>
            </button>
            <form id="logout-form-sidebar" action="{{ route('logout') }}" method="POST" class="d-none">
                @csrf
            </form>
        </li>
    </ul>
</nav>
