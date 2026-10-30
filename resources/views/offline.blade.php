<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0891B2">
    <title>Kamu sedang offline — CELMS</title>
    <style>
        :root { color-scheme: light; font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; }
        body { min-height: 100vh; display: grid; place-items: center; margin: 0; background: #F8FAFC; color: #0F172A; }
        main { width: min(90%, 28rem); padding: 2.5rem 1.5rem; text-align: center; }
        .mark { width: 4rem; height: 4rem; display: grid; place-items: center; margin: 0 auto 1.5rem; border-radius: 1rem; background: #0F172A; color: #ECFEFF; font-size: 1.7rem; font-weight: 800; }
        h1 { margin: 0 0 .75rem; font-size: clamp(1.8rem, 7vw, 2.5rem); letter-spacing: -.04em; }
        p { margin: 0 auto 1.75rem; color: #64748B; line-height: 1.7; }
        button { min-height: 3rem; padding: 0 1.25rem; border: 0; border-radius: .75rem; background: #0891B2; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        button:focus-visible { outline: 3px solid #67E8F9; outline-offset: 3px; }
    </style>
</head>
<body>
    <main>
        <div class="mark" aria-hidden="true">C</div>
        <h1>Kamu sedang offline</h1>
        <p>Beberapa informasi CELMS membutuhkan koneksi internet. Sambungkan kembali untuk melihat katalog terbaru.</p>
        <button type="button" onclick="window.location.reload()">Coba Lagi</button>
    </main>
</body>
</html>