<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('code') @yield('title')</title>
    @if(theme_asset('favicon'))
        <link rel="icon" href="{{ theme_asset('favicon') }}">
    @endif
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        /* Palet Ocean Teal - konsisten dengan Design Taste */
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            background: linear-gradient(135deg, #1195AD 0%, #233D45 100%);
            font-family: 'Poppins', system-ui, sans-serif;
            color: #fff;
        }
        .error-card {
            background: rgba(255, 255, 255, 0.08);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: 1.5rem;
            padding: 3rem 2.5rem;
            text-align: center;
            max-width: 480px;
            width: 100%;
            box-shadow: 0 24px 60px rgba(35, 61, 69, 0.35);
        }
        .error-code { font-size: 5rem; font-weight: 800; line-height: 1; letter-spacing: -2px; }
        .error-icon { font-size: 3rem; opacity: .9; margin-bottom: 1rem; }
        .error-card p { color: rgba(255, 255, 255, 0.82); line-height: 1.7; }
        .error-card .btn-light { border-radius: 999px; font-weight: 600; }
        .error-card .btn-outline-light { border-radius: 999px; font-weight: 600; }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation-duration: .01ms !important; transition-duration: .01ms !important; }
        }
    </style>
</head>
<body>
    <div class="error-card">
        <div class="error-icon"><i class="@yield('icon', 'fa-solid fa-triangle-exclamation')"></i></div>
        <div class="error-code">@yield('code')</div>
        <h4 class="mt-2 mb-3">@yield('title')</h4>
        <p class="mb-4">@yield('message')</p>
        <div class="d-flex gap-2 justify-content-center flex-wrap">
            @hasSection('actions')
                @yield('actions')
            @else
                <a href="{{ url()->previous() }}" class="btn btn-light">
                    <i class="fa-solid fa-arrow-left me-1"></i> Kembali
                </a>
                <a href="{{ url('/dashboard') }}" class="btn btn-outline-light">
                    <i class="fa-solid fa-house me-1"></i> Dashboard
                </a>
            @endif
        </div>

    </div>
</body>
</html>
