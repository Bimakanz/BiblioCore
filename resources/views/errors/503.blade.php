<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>503 — Service Unavailable | BiblioCore</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <script>
        try {
            var t = localStorage.getItem('biblio_theme');
            var dark = t === 'dark' || (t === 'system' && window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
            if (dark) document.documentElement.classList.add('dark');
        } catch (e) {}
    </script>
    <style>
        body { margin: 0; font-family: system-ui, -apple-system, sans-serif; background: #f6f1e8; color: #172a37; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem; }
        html.dark body { background: #0f1419; color: #edf2f6; }
        .card { max-width: 28rem; width: 100%; background: #ffffff; border: 1px solid #e0d9c8; border-radius: 1.75rem; padding: 2rem; text-align: center; box-shadow: 0 20px 45px -24px rgba(23, 42, 55, 0.25); }
        html.dark .card { background: #151c23; border-color: #26323e; }
        .code { font-size: 0.75rem; font-weight: 800; letter-spacing: 0.12em; text-transform: uppercase; color: #f97316; }
        h1 { margin: 0.5rem 0 0; font-size: 1.5rem; font-weight: 800; }
        p { margin: 0.75rem 0 0; font-size: 0.9rem; line-height: 1.6; color: #5f6b63; }
        html.dark p { color: #b5c3ce; }
        .actions { margin-top: 1.5rem; display: flex; flex-wrap: wrap; gap: 0.75rem; justify-content: center; }
        a, button { display: inline-flex; align-items: center; justify-content: center; border-radius: 9999px; padding: 0.65rem 1.25rem; font-size: 0.85rem; font-weight: 700; text-decoration: none; cursor: pointer; border: 1px solid transparent; transition: background-color 0.15s, border-color 0.15s, color 0.15s; }
        a:focus-visible, button:focus-visible { outline: 2px solid #0f766e; outline-offset: 2px; }
        html.dark a:focus-visible, html.dark button:focus-visible { outline-color: #2dd4bf; }
        .primary { background: #0f766e; color: #ffffff; }
        .primary:hover { background: #115e59; }
        .secondary { background: transparent; border-color: #dcd2bd; color: inherit; }
        .secondary:hover { background: rgba(15, 118, 110, 0.08); border-color: #0f766e; }
        html.dark .secondary { border-color: #334353; }
        html.dark .secondary:hover { background: rgba(45, 212, 191, 0.12); border-color: #2dd4bf; }
    </style>
</head>
<body>
    <main class="card">
        <div class="code">Error 503</div>
        <h1>Temporarily unavailable</h1>
        <p>BiblioCore is currently undergoing brief maintenance or experiencing high traffic. Please check back shortly.</p>
        <div class="actions">
            <button type="button" class="primary" onclick="location.reload()">Reload</button>
            <a href="/" class="secondary">Home</a>
        </div>
    </main>
</body>
</html>
