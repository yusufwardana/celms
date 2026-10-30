<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Sistem Manajemen Perpustakaan')</title>

    {{-- Favicon dinamis dari Theme Manager --}}
    @if(theme_asset('favicon'))
        <link rel="icon" href="{{ theme_asset('favicon') }}">
    @endif


    {{-- Google Fonts: dimuat dinamis sesuai Font Family di Theme Manager --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    @php
    $themeFontUrl = theme_google_fonts_url();
@endphp
    @if($themeFontUrl)
        <link href="{{ $themeFontUrl }}" rel="stylesheet">
    @endif


    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    
    <!-- DataTables CSS -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    @stack('styles')

    <style>
        /* Fallback palet Ocean Teal. Nilai final di-override
           oleh Theme Manager via <style id="theme-variables">. */
        :root {
            --primary-color: #1195AD;
            --secondary-color: #233D45;
            --success-color: #2BB673;
            --info-color: #4895EF;
            --warning-color: #F4A261;
            --danger-color: #E63946;
            --bg-color: #F7FAFC;
            --text-color: #1B2A2F;
            --sidebar-width: 260px;
        }

        body {
            font-family: 'Poppins', system-ui, sans-serif;
            background-color: var(--bg-color);
            color: var(--text-color);
            overflow-x: hidden;
        }


        /* Layout Structure */
        #wrapper {
            display: flex;
            width: 100%;
            align-items: stretch;
        }

        /* Sidebar Styling */
        #sidebar {
            min-width: var(--sidebar-width);
            max-width: var(--sidebar-width);
            min-height: 100vh;
            background: var(--sidebar-color, var(--card-color));
            box-shadow: 2px 0 20px rgba(35, 61, 69, 0.05);
            transition: all 0.3s;
            z-index: 100;
        }
        
        .sidebar-brand {
            padding: 1.5rem;
            font-weight: 700;
            font-size: 1.25rem;
            color: var(--primary-color);
            border-bottom: 1px solid color-mix(in srgb, var(--text-color) 10%, transparent);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Aksen brand mengikuti warna sekunder tema (bukan hex liar) */
        .sidebar-brand .brand-accent { color: var(--secondary-color); }


        .sidebar-nav {
            padding: 1rem 0;
            list-style: none;
        }

        .sidebar-nav li {
            padding: 0.2rem 1.2rem;
        }

        .sidebar-nav a {
            display: flex;
            align-items: center;
            padding: 0.8rem 1.2rem;
            color: color-mix(in srgb, var(--text-color) 68%, transparent);
            text-decoration: none;
            border-radius: 0.5rem;
            transition: all 0.2s ease;
            font-weight: 500;
        }

        .sidebar-nav a i {
            width: 24px;
            font-size: 1.1rem;
            margin-right: 10px;
        }

        .sidebar-nav a:hover, .sidebar-nav a.active {
            background-color: color-mix(in srgb, var(--primary-color) 10%, transparent);
            color: var(--primary-color);
        }


        /* Main Content */
        #page-content-wrapper {
            width: 100%;
            transition: all 0.3s;
        }

        /* Topbar */
        .topbar {
            background: var(--navbar-color, var(--card-color));
            height: 70px;
            box-shadow: 0 2px 15px rgba(35, 61, 69, 0.05);

            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 2rem;
            position: sticky;
            top: 0;
            z-index: 99;
        }

        /* Premium Cards */
        .card {
            border: none;
            border-radius: var(--border-radius, 20px);
            box-shadow: 0 10px 35px rgba(35, 61, 69, 0.08);

            transition: transform 0.2s ease, box-shadow 0.2s ease;
            background: var(--card-color);
            overflow: hidden;
        }
        
        .card.bg-gradient-primary:hover,
        .card.bg-gradient-success:hover,
        .card.bg-gradient-warning:hover,
        .card.bg-gradient-danger:hover {
            transform: translateY(-5px);
            box-shadow: 0 14px 40px rgba(35, 61, 69, 0.14);
        }

        .card-header {
            background-color: transparent;
            border-bottom: 1px solid rgba(35, 61, 69, 0.08);

            padding: 1.2rem 1.5rem;
            font-weight: 600;
        }

        /* Gradients for Stat Cards - higher specificity avoids !important */

        .container-fluid .card.bg-gradient-primary { background: var(--primary-color); color: var(--card-color); }
        .container-fluid .card.bg-gradient-success { background: var(--success-color); color: var(--card-color); }
        .container-fluid .card.bg-gradient-warning { background: var(--warning-color); color: var(--text-color); }
        .container-fluid .card.bg-gradient-danger { background: var(--danger-color); color: var(--card-color); }


        .stat-icon {
            font-size: 2.5rem;
            opacity: 0.8;
        }

        /* Chart containers - beri tinggi eksplisit agar Chart.js

           (maintainAspectRatio:false) dapat merender kanvas dengan benar. */
        .chart-container { position: relative; width: 100%; }
        .chart-container-lg { height: 320px; }
        .chart-container-sm { height: 240px; }


        /* DataTables Customization */
        .dataTables_wrapper .dataTables_paginate .paginate_button.current {
            background: var(--primary-color) !important;
            color: white !important;
            border: none;
            border-radius: 0.3rem;
        }
        
        table.dataTable.no-footer {
            border-bottom: 1px solid rgba(35, 61, 69, 0.08);
        }


        /* Activity Feed Utilities (extracted from inline styles) */
        .activity-icon { width: 40px; height: 40px; flex-shrink: 0; }
        .activity-time { font-size: 0.7rem; }

        /* Topbar Utilities (extracted from inline styles) */
        .topbar-badge { font-size: 0.6rem; }
        .topbar-dropdown-wide { width: 300px; border-radius: 1rem; }
        .topbar-dropdown-rounded { border-radius: 1rem; }
        .topbar-user-name { font-size: 0.9rem; }
        .topbar-user-role { font-size: 0.75rem; }

        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .fade-in { animation: fadeIn 0.4s ease-out forwards; }

        /* Respect reduced motion preference */
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
            .card:hover { transform: none; }
        }
    </style>

    <link rel="stylesheet" href="{{ asset('css/custom.css') }}?v={{ filemtime(public_path('css/custom.css')) }}">

    {{-- ===== Theme Manager: override CSS variables dinamis dari database ===== --}}
    <style id="theme-variables">
        {!! $themeCss ?? '' !!}

        body { font-family: var(--font-family, 'Poppins', system-ui, sans-serif); font-size: var(--font-size, 16px); }

        #sidebar { background: var(--sidebar-color, #ffffff); width: var(--sidebar-width, 260px); min-width: var(--sidebar-width, 260px); max-width: var(--sidebar-width, 260px); }
        .topbar { background: var(--navbar-color, #ffffff); }
        .card { background: var(--card-color, #ffffff); border-radius: var(--border-radius, 1rem); box-shadow: var(--shadow-style, 0 10px 35px rgba(35,61,69,0.08)); }
        a { color: var(--link-color, var(--primary-color)); }
        a:hover { color: var(--hover-color, var(--secondary-color)); }

        /* ==========================================================
         | Wiring warna Theme Manager -> komponen Bootstrap 5.3.
         | Bootstrap tidak otomatis membaca --primary-color, jadi
         | tiap komponen kita hubungkan eksplisit agar perubahan
         | warna di Theme Manager benar-benar terlihat di seluruh UI.
         |========================================================== */

        /* Warna utilitas latar & teks */
        .bg-primary   { background-color: var(--primary-color) !important; }
        .bg-secondary { background-color: var(--secondary-color) !important; }
        .bg-success   { background-color: var(--success-color) !important; }
        .bg-danger    { background-color: var(--danger-color) !important; }
        .bg-warning   { background-color: var(--warning-color) !important; }
        .bg-info      { background-color: var(--info-color) !important; }
        .text-primary   { color: var(--primary-color) !important; }
        .text-secondary { color: var(--secondary-color) !important; }
        .text-success   { color: var(--success-color) !important; }
        .text-danger    { color: var(--danger-color) !important; }
        .text-warning   { color: var(--warning-color) !important; }
        .text-info      { color: var(--info-color) !important; }
        .text-bg-primary { background-color: var(--primary-color) !important; color: #fff !important; }
        .border-primary { border-color: var(--primary-color) !important; }

        /* Tombol solid */
        .btn-primary {
            --bs-btn-bg: var(--button-color, var(--primary-color));
            --bs-btn-border-color: var(--button-color, var(--primary-color));
            --bs-btn-hover-bg: var(--hover-color, var(--secondary-color));
            --bs-btn-hover-border-color: var(--hover-color, var(--secondary-color));
            --bs-btn-active-bg: var(--hover-color, var(--secondary-color));
            --bs-btn-active-border-color: var(--hover-color, var(--secondary-color));
            --bs-btn-disabled-bg: var(--primary-color);
            --bs-btn-disabled-border-color: var(--primary-color);
        }
        .btn-secondary {
            --bs-btn-bg: var(--secondary-color);
            --bs-btn-border-color: var(--secondary-color);
            --bs-btn-hover-bg: var(--secondary-color);
            --bs-btn-hover-border-color: var(--secondary-color);
            --bs-btn-active-bg: var(--secondary-color);
        }
        .btn-success {
            --bs-btn-bg: var(--success-color);
            --bs-btn-border-color: var(--success-color);
            --bs-btn-hover-bg: var(--success-color);
            --bs-btn-hover-border-color: var(--success-color);
            --bs-btn-active-bg: var(--success-color);
        }
        .btn-danger {
            --bs-btn-bg: var(--danger-color);
            --bs-btn-border-color: var(--danger-color);
            --bs-btn-hover-bg: var(--danger-color);
            --bs-btn-hover-border-color: var(--danger-color);
            --bs-btn-active-bg: var(--danger-color);
        }
        .btn-warning {
            --bs-btn-bg: var(--warning-color);
            --bs-btn-border-color: var(--warning-color);
            --bs-btn-hover-bg: var(--warning-color);
            --bs-btn-hover-border-color: var(--warning-color);
            --bs-btn-active-bg: var(--warning-color);
        }
        .btn-info {
            --bs-btn-bg: var(--info-color);
            --bs-btn-border-color: var(--info-color);
            --bs-btn-hover-bg: var(--info-color);
            --bs-btn-hover-border-color: var(--info-color);
            --bs-btn-active-bg: var(--info-color);
        }

        /* Tombol outline */
        .btn-outline-primary {
            --bs-btn-color: var(--primary-color);
            --bs-btn-border-color: var(--primary-color);
            --bs-btn-hover-bg: var(--primary-color);
            --bs-btn-hover-border-color: var(--primary-color);
            --bs-btn-active-bg: var(--primary-color);
            --bs-btn-active-border-color: var(--primary-color);
        }

        /* Badge */
        .badge.bg-primary { background-color: var(--primary-color) !important; }
        .badge.bg-success { background-color: var(--success-color) !important; }
        .badge.bg-danger  { background-color: var(--danger-color) !important; }
        .badge.bg-warning { background-color: var(--warning-color) !important; }
        .badge.bg-info    { background-color: var(--info-color) !important; }

        /* Alert primary */
        .alert-primary {
            --bs-alert-color: var(--secondary-color);
            --bs-alert-border-color: var(--primary-color);
            --bs-alert-bg: color-mix(in srgb, var(--primary-color) 12%, #fff);
        }

        /* Nav pills & link aktif (mis. tab Theme Manager) */
        .nav-pills .nav-link.active,
        .nav-pills .show > .nav-link {
            background-color: var(--primary-color);
        }
        .nav-link { color: var(--link-color, var(--primary-color)); }

        /* Pagination */
        .page-link { color: var(--primary-color); }
        .page-item.active .page-link {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }

        /* Fokus form & kontrol tercentang mengikuti primary */
        .form-control:focus,
        .form-select:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 .2rem color-mix(in srgb, var(--primary-color) 25%, transparent);
        }
        .form-check-input:checked {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }
        .form-switch .form-check-input:checked {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }

        /* Link fallback bila dipakai warna primary */
        .btn-link { color: var(--primary-color); }
    </style>


    <link rel="stylesheet" href="{{ asset('css/workspace.css') }}?v={{ filemtime(public_path('css/workspace.css')) }}">

    {{-- Custom CSS tambahan dari admin --}}
    @if(theme('custom.css'))
        <style id="theme-custom-css">{!! theme('custom.css') !!}</style>
    @endif
</head>
<body data-theme-mode="{{ theme('general.mode', 'light') }}">


    <div id="wrapper">
        <!-- Sidebar -->
        @include('components.sidebar')
        <div id="sidebar-backdrop" aria-hidden="true"></div>

        <!-- Page Content -->
        <div id="page-content-wrapper">
            <!-- Topbar -->
            @include('components.topbar')

            <!-- Main Content -->
            <div class="container-fluid p-4">
                @yield('content')
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <!-- DataTables -->
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    
    <!-- SweetAlert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    @stack('scripts')

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const toggle = document.getElementById('menu-toggle');
            const sidebar = document.getElementById('sidebar');
            const backdrop = document.getElementById('sidebar-backdrop');
            const closeSidebar = () => { sidebar?.classList.remove('is-open'); backdrop?.classList.remove('is-visible'); toggle?.setAttribute('aria-expanded', 'false'); };
            toggle?.addEventListener('click', () => { const open = sidebar?.classList.toggle('is-open'); backdrop?.classList.toggle('is-visible', open); toggle.setAttribute('aria-expanded', open ? 'true' : 'false'); });
            backdrop?.addEventListener('click', closeSidebar);
            document.addEventListener('keydown', (event) => { if (event.key === 'Escape') closeSidebar(); });
        });
    </script>

    {{-- Custom JS tambahan dari admin (Theme Manager) --}}
    @if(theme('custom.js'))
        <script id="theme-custom-js">{!! theme('custom.js') !!}</script>
    @endif
</body>
</html>

