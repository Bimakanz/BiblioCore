<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Akun — BiblioCore' }}</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/gif" href="{{ asset('favicon.gif') }}">
    <meta name="theme-color" content="#0f766e">
    <meta name="color-scheme" content="light dark">

    <script>
        (function () {
            try {
                var t = localStorage.getItem('biblio_theme');
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (t === 'dark' || (t === 'system' && prefersDark)) {
                    document.documentElement.classList.add('dark');
                    var meta = document.querySelector('meta[name="theme-color"]');
                    if (meta) meta.setAttribute('content', '#0e1419');
                }
            } catch (e) {}
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f6f1e8] text-[#172a37] antialiased selection:bg-[#0f766e] selection:text-white dark:bg-[#0e1419] dark:text-[#e8eef2]"
      style="font-family: 'Plus Jakarta Sans', system-ui, sans-serif;"
      x-data="{
          darkMode: document.documentElement.classList.contains('dark'),
          toggleTheme() {
              this.darkMode = !this.darkMode;
              document.documentElement.classList.toggle('dark', this.darkMode);
              try { localStorage.setItem('biblio_theme', this.darkMode ? 'dark' : 'light'); } catch (e) {}
              const meta = document.querySelector('meta[name=\'theme-color\']');
              if (meta) meta.setAttribute('content', this.darkMode ? '#0e1419' : '#0f766e');
          }
      }">

    <!-- Quiet editorial paper backdrop -->
    <div class="pointer-events-none fixed inset-0 -z-10 opacity-70 dark:opacity-30"
         style="background:
             radial-gradient(36rem circle at 8% 0%, rgba(241, 188, 122, 0.24), transparent 62%),
             radial-gradient(38rem circle at 94% 92%, rgba(15, 118, 110, 0.16), transparent 60%);">
    </div>

    <div class="mx-auto flex min-h-screen w-full max-w-5xl flex-col px-4 py-6 sm:px-6 lg:px-8">
        <!-- Minimal top bar -->
        <header class="flex items-center justify-between">
            <a href="{{ route('manga.index') }}" class="inline-flex items-center gap-2 text-sm font-bold text-[#4c5b54] transition hover:text-[#0f766e] dark:text-[#94a7b5] dark:hover:text-[#2dd4bf]">
                <span class="text-[18px]" data-lucide="arrow-left"></span>
                <span>Kembali</span>
            </a>

            <a href="{{ route('manga.index') }}" class="select-none text-xl font-extrabold tracking-tight">
                <span class="text-[#0f766e] dark:text-[#2dd4bf]">Biblio</span><span class="text-[#172a37] dark:text-white">Core</span><span class="text-[#f97316]">.</span>
            </a>

            <button type="button" @click="toggleTheme()"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-[#dcd2bd] bg-white/85 text-[#4c5b54] transition hover:border-[#0f766e] hover:text-[#0f766e] dark:border-[#24323f] dark:bg-[#141d24] dark:text-[#b5c4cf] dark:hover:border-[#2dd4bf] dark:hover:text-[#2dd4bf]"
                    :aria-label="darkMode ? 'Aktifkan Light Mode' : 'Aktifkan Dark Mode'"
                    :title="darkMode ? 'Light Mode' : 'Dark Mode'">
                <span x-show="!darkMode" class="text-[18px]" data-lucide="moon"></span>
                <span x-show="darkMode" x-cloak class="text-[18px]" data-lucide="sun"></span>
            </button>
        </header>

        <!-- Main centered card -->
        <main class="my-auto py-8">
            {{ $slot }}
        </main>
    </div>
</body>
</html>
