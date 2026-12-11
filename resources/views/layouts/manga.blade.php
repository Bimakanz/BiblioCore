<!DOCTYPE html>
{{-- BUILD_MARKER: 2026-11-24-6 — bump this when only app/ or routes/ change, because Vercel skips those builds. --}}
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    @php
        $isAnimePage = request()->is('anime') || request()->is('anime/*');
        $pageTitle = $title ?? ($isAnimePage ? 'BiblioAnime - Watch Anime Online Without Ads' : 'BiblioManga - Read Manga Online Without Limits');
        $defaultDesc = $isAnimePage
            ? 'Watch anime online for free on BiblioCore. Trending series, seasonal picks, and clean ad-free streaming with multi-language subtitles.'
            : 'Read manga, manhwa, and manhua online for free on BiblioCore. Trending titles, full chapter lists, and fast updates.';
        $metaDescription = \Illuminate\Support\Str::limit(trim(strip_tags((string) ($description ?? $defaultDesc))), 160);
        $metaImage = $ogImage ?? asset('icon-512.png');
    @endphp
    <title>{{ $pageTitle }}</title>

    {{-- Animated site icon. The ICO is the static fallback for Safari. --}}
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/gif" href="{{ asset('favicon.gif') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <meta name="description" content="{{ $metaDescription }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="BiblioCore">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:image" content="{{ $metaImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $metaDescription }}">
    <meta name="twitter:image" content="{{ $metaImage }}">
    <meta name="theme-color" content="#0f766e">
    <meta name="color-scheme" content="light dark">
    <script>
        (function () {
            try {
                var t = localStorage.getItem('biblio_theme');
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                var isDark = t === 'dark' || (t === 'system' && prefersDark);
                if (isDark) {
                    document.documentElement.classList.add('dark');
                    var meta = document.querySelector('meta[name="theme-color"]');
                    if (meta) meta.setAttribute('content', '#0f1419');
                }
            } catch (e) {}
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    @if(request()->is('anime*'))
        <link rel="preconnect" href="https://s4.anilist.co" crossorigin>
        <link rel="preconnect" href="https://i.ytimg.com" crossorigin>
        <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    @endif
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        [x-cloak] { display: none !important; }
        .line-clamp-2 { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .line-clamp-3 { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }

        /* Full-card circular ink-bloom delete button (GPU clip-path wave from compact circle -> full card) */
        .btn-delete-card {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            border-radius: inherit;
            background-color: #ea580c;
            background-image: linear-gradient(135deg, rgba(255, 255, 255, 0.08), rgba(0, 0, 0, 0.08));
            color: #ffffff;
            border: none;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            z-index: 20;
            outline: none;
            -webkit-clip-path: circle(19px at calc(100% - 31px) 50%);
            clip-path: circle(19px at calc(100% - 31px) 50%);
            will-change: clip-path;
            transition:
                clip-path 0.44s cubic-bezier(0.4, 0, 0.2, 1),
                -webkit-clip-path 0.44s cubic-bezier(0.4, 0, 0.2, 1),
                background-color 0.36s ease;
        }

        .btn-delete-card .btn-delete-idle-icon {
            position: absolute;
            right: 12px;
            top: 50%;
            width: 38px;
            height: 38px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transform: translateY(-50%) scale(1);
            opacity: 1;
            pointer-events: none;
            transition:
                opacity 0.22s ease 0.14s,
                transform 0.3s cubic-bezier(0.22, 1, 0.36, 1) 0.1s;
        }

        .btn-delete-card .btn-delete-expanded {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 14px;
            font-weight: 700;
            letter-spacing: 0.01em;
            white-space: nowrap;
            opacity: 0;
            transform: translateX(18px) scale(0.94);
            pointer-events: none;
            transition:
                opacity 0.16s ease,
                transform 0.2s ease;
        }

        .btn-delete-card:hover,
        .btn-delete-card:focus-visible {
            -webkit-clip-path: circle(150% at calc(100% - 31px) 50%);
            clip-path: circle(150% at calc(100% - 31px) 50%);
            background-color: #dc2626;
            transition:
                clip-path 0.52s cubic-bezier(0.22, 1, 0.36, 1),
                -webkit-clip-path 0.52s cubic-bezier(0.22, 1, 0.36, 1),
                background-color 0.42s ease;
        }

        .btn-delete-card:focus-visible {
            box-shadow: inset 0 0 0 2px rgba(255, 255, 255, 0.75);
        }

        .btn-delete-card:hover .btn-delete-idle-icon,
        .btn-delete-card:focus-visible .btn-delete-idle-icon {
            opacity: 0;
            transform: translate(-14px, -50%) scale(0.8);
            transition:
                opacity 0.18s ease,
                transform 0.26s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .btn-delete-card:hover .btn-delete-expanded,
        .btn-delete-card:focus-visible .btn-delete-expanded {
            opacity: 1;
            transform: translateX(0) scale(1);
            transition:
                opacity 0.28s ease 0.12s,
                transform 0.38s cubic-bezier(0.22, 1, 0.36, 1) 0.08s;
        }

        .btn-delete-card:active {
            background-color: #b91c1c;
        }

        .btn-delete-card:active .btn-delete-expanded {
            transform: scale(0.96);
        }

        /* History card on mobile: align delete circle with the bottom Continue button row */
        @media (max-width: 639.98px) {
            .btn-delete-card--history {
                -webkit-clip-path: circle(19px at calc(100% - 31px) calc(100% - 31px));
                clip-path: circle(19px at calc(100% - 31px) calc(100% - 31px));
            }

            .btn-delete-card--history:hover,
            .btn-delete-card--history:focus-visible {
                -webkit-clip-path: circle(150% at calc(100% - 31px) calc(100% - 31px));
                clip-path: circle(150% at calc(100% - 31px) calc(100% - 31px));
            }

            .btn-delete-card--history .btn-delete-idle-icon {
                top: auto;
                bottom: 12px;
                transform: scale(1);
            }

            .btn-delete-card--history:hover .btn-delete-idle-icon,
            .btn-delete-card--history:focus-visible .btn-delete-idle-icon {
                transform: translateX(-14px) scale(0.8);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .btn-delete-card,
            .btn-delete-card .btn-delete-idle-icon,
            .btn-delete-card .btn-delete-expanded {
                transition-duration: 0.01ms !important;
                transition-delay: 0ms !important;
            }
        }
    </style>
</head>
<body class="relative min-h-screen bg-[#f6f1e8] text-[#24323f] antialiased selection:bg-[#0f766e] selection:text-white overflow-x-hidden"
      style="font-family: 'Plus Jakarta Sans', system-ui, sans-serif;"
      x-data="biblioShell({{ request()->is('anime') || request()->is('anime/*') ? 'true' : 'false' }})"
      @keydown.escape.window="closeAllModals()">

    <!-- Ambient background glows (pure radial gradients: light & dark aware via app.css) -->
    <div class="ambient-bg-glow pointer-events-none fixed inset-0 -z-10"></div>

    @php
        $isAnimeMode = request()->is('anime') || request()->is('anime/*');
        $isAnimeHome = request()->routeIs('anime.index') && !request()->hasAny(['category', 'genre', 'q', 'search', 'page']);
        $isMangaHome = request()->routeIs('manga.index', 'landing') && !request()->hasAny(['category', 'genre', 'q', 'search', 'page']);
        $isAnimeDetail = request()->routeIs('anime.show');
        $isMangaDetail = request()->routeIs('manga.show');
        $hasHero = isset($hasHero) && is_bool($hasHero)
            ? $hasHero
            : ($isAnimeHome || $isMangaHome || $isAnimeDetail || $isMangaDetail);
        $homeRoute = $isAnimeMode ? route('anime.index') : route('manga.index');
        $liveSearchEndpoint = $isAnimeMode ? '/anime/api/live-search' : '/manga/api/live-search';
        $detailBase = $isAnimeMode ? '/anime/' : '/manga/';
        $searchAllBase = $isAnimeMode ? '/anime?q=' : '/?q=';
        $searchPlaceholder = $isAnimeMode ? 'Search anime titles...' : 'Search manga, manhwa, manhua titles...';
    @endphp

    <!-- App shell -->
    <a href="#siteView"
       class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[90] focus:rounded-full focus:bg-[#0f766e] focus:px-4 focus:py-2 focus:text-sm focus:font-bold focus:text-white">
        Skip to content
    </a>

    <div class="relative flex min-h-screen flex-col">
        <!-- Standard top navbar (iQIYI-inspired clean bar) -->
        <header @if($hasHero)
                    x-data="{ scrolled: false }"
                    @scroll.window="scrolled = (window.pageYOffset || document.documentElement.scrollTop) > 50"
                    x-init="scrolled = (window.pageYOffset || document.documentElement.scrollTop) > 50"
                    class="fixed top-0 inset-x-0 z-40 transition-all duration-300"
                    style="padding-top: env(safe-area-inset-top, 0px);"
                    :class="scrolled ? 'is-scrolled border-b border-[#e0d9c8]/85 bg-[#f6f1e8]/95 backdrop-blur-md shadow-sm' : 'nav-transparent border-b border-transparent bg-transparent'"
                @else
                    class="sticky top-0 z-40 border-b border-[#e0d9c8]/85 bg-[#f6f1e8]/95 backdrop-blur-sm"
                    style="padding-top: env(safe-area-inset-top, 0px);"
                @endif>
            <div class="mx-auto flex h-14 w-full max-w-[1440px] items-center gap-2 px-3 sm:px-6 lg:h-16 lg:gap-6 lg:px-7">
                <!-- Pure text brand wordmark -->
                <a href="{{ $homeRoute }}" class="group flex flex-shrink-0 items-baseline select-none" title="BiblioCore">
                    <span class="text-xl font-extrabold tracking-tight transition-colors lg:text-[23px] {{ $hasHero ? '' : 'text-[#0f766e]' }}"
                          @if($hasHero) :class="!scrolled ? 'text-[#2dd4bf] drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)]' : 'text-[#0f766e]'" @endif>Biblio</span><span class="text-xl font-extrabold tracking-tight transition-colors lg:text-[23px] {{ $hasHero ? '' : 'text-[#172a37]' }}"
                          @if($hasHero) :class="!scrolled ? 'text-white drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)]' : 'text-[#172a37]'" @endif>Core</span><span class="ml-0.5 text-xl font-black text-[#f97316] lg:text-[23px]">.</span>
                </a>

                <!-- Desktop text nav links (Manga, Anime, Trending, More) -->
                <nav class="hidden flex-shrink-0 items-center gap-6 lg:flex" aria-label="Main navigation">
                    <a href="{{ route('manga.index') }}"
                       class="relative py-1 text-sm font-bold transition {{ !$isAnimeMode && request('category') !== 'trending' ? 'text-[#0f766e]' : 'text-[#4c5b54] hover:text-[#172a37]' }}"
                       @if($hasHero) :class="!scrolled ? '!text-white drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)]' : ''" @endif
                       @if(!$isAnimeMode) aria-current="page" @endif>
                        Manga
                        @if(!$isAnimeMode)
                            <span class="absolute inset-x-0 -bottom-1 h-0.5 rounded-full bg-[#0f766e]"
                                  @if($hasHero) :class="!scrolled ? '!bg-[#2dd4bf] shadow-sm' : ''" @endif></span>
                        @endif
                    </a>
                    <a href="{{ route('anime.index') }}"
                       class="relative py-1 text-sm font-bold transition {{ $isAnimeMode && request('category') !== 'trending' ? 'text-[#0f766e]' : 'text-[#4c5b54] hover:text-[#172a37]' }}"
                       @if($hasHero) :class="!scrolled ? '!text-white drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)]' : ''" @endif
                       @if($isAnimeMode) aria-current="page" @endif>
                        Anime
                        @if($isAnimeMode)
                            <span class="absolute inset-x-0 -bottom-1 h-0.5 rounded-full bg-[#0f766e]"
                                  @if($hasHero) :class="!scrolled ? '!bg-[#2dd4bf] shadow-sm' : ''" @endif></span>
                        @endif
                    </a>
                    <a href="{{ $isAnimeMode ? route('anime.index', ['category' => 'trending']) : route('manga.index', ['category' => 'trending']) }}"
                       class="py-1 text-sm font-bold transition {{ request('category') === 'trending' ? 'text-[#0f766e]' : 'text-[#4c5b54] hover:text-[#172a37]' }}"
                       @if($hasHero) :class="!scrolled ? '!text-white drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)] hover:!text-white/80' : ''" @endif>
                        Trending
                    </a>

                    <div class="relative" @click.away="moreMenuOpen = false" @keydown.escape="moreMenuOpen = false">
                        <button type="button" @click="moreMenuOpen = !moreMenuOpen"
                                class="inline-flex items-center gap-0.5 py-1 text-sm font-bold text-[#4c5b54] transition hover:text-[#172a37]"
                                @if($hasHero) :class="!scrolled ? '!text-white drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)] hover:!text-white/80' : ''" @endif>
                            <span>More</span>
                            <span class="text-[18px] transition-transform" data-lucide="chevron-down" :class="moreMenuOpen ? 'rotate-180' : ''"></span>
                        </button>
                        <div x-show="moreMenuOpen" x-cloak
                             x-transition:enter="transition ease-out duration-120"
                             x-transition:enter-start="opacity-0 -translate-y-1"
                             x-transition:enter-end="opacity-100 translate-y-0"
                             class="absolute left-0 top-full z-50 mt-2 w-44 rounded-2xl border border-[#dcd2bd] bg-white p-1.5 shadow-xl">
                            <a href="{{ $isAnimeMode ? route('anime.index', ['category' => 'popular']) : route('manga.index', ['category' => 'popular']) }}"
                               class="flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-[#37474f] transition hover:bg-[#f6f1e8] hover:text-[#0f766e]">
                                Popular
                            </a>
                            <a href="{{ $isAnimeMode ? route('anime.index', ['category' => 'ongoing']) : route('manga.index', ['category' => 'ongoing']) }}"
                               class="flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-[#37474f] transition hover:bg-[#f6f1e8] hover:text-[#0f766e]">
                                Ongoing
                            </a>
                            <a href="{{ $isAnimeMode ? route('anime.index', ['category' => 'completed']) : route('manga.index', ['category' => 'completed']) }}"
                               class="flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-[#37474f] transition hover:bg-[#f6f1e8] hover:text-[#0f766e]">
                                Completed
                            </a>
                            @if($isAnimeMode)
                                <a href="{{ route('anime.index', ['category' => 'top']) }}"
                                   class="flex items-center gap-2 rounded-xl px-3 py-2 text-xs font-bold text-[#37474f] transition hover:bg-[#f6f1e8] hover:text-[#0f766e]">
                                    Top Rated
                                </a>
                            @endif
                        </div>
                    </div>
                </nav>

                <!-- Right cluster: Search + Icon-label actions (History, Favorites, Settings) -->
                <div class="ml-auto flex flex-1 items-center justify-end gap-1.5 sm:gap-3 lg:gap-5">
                    <div class="hidden min-w-0 flex-1 justify-end md:flex">
                        @include('partials.live-search', ['variant' => 'topbar', 'hasHero' => $hasHero])
                    </div>

                    <!-- Mobile/tablet Theme toggle button (Moon in Light mode, Sun in Dark mode) -->
                    <button type="button" @click="toggleTheme($event)"
                            class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-[#dcd2bd] bg-white/80 text-[#4c5b54] transition hover:text-[#0f766e] lg:hidden"
                            @if($hasHero) :class="!scrolled ? '!border-white/20 !bg-black/35 !text-white backdrop-blur-md hover:!text-[#2dd4bf]' : ''" @endif
                            :aria-label="darkMode ? 'Switch to Light Mode' : 'Switch to Dark Mode'"
                            :title="darkMode ? 'Light Mode' : 'Dark Mode'">
                        <span x-show="!darkMode" class="text-[19px]" data-lucide="moon"></span>
                        <span x-show="darkMode" x-cloak class="text-[19px]" data-lucide="sun"></span>
                    </button>

                    <!-- Mobile/tablet Profile button -->
                    <div class="relative lg:hidden" @click.away="profileMenuOpen = false">
                        <button type="button" @click="toggleProfileMenu()"
                                class="inline-flex h-9 w-9 items-center justify-center overflow-hidden rounded-xl border border-[#dcd2bd] bg-white/80 text-[#4c5b54] transition hover:text-[#0f766e]"
                                :class="{
                                    '!border-[#0f766e] !bg-[#0f766e] !text-white': authUser && !authUser.avatarUrl && !profileMenuOpen,
                                    '!border-[#0f766e]': authUser && authUser.avatarUrl,
                                    '!border-[#0f766e] text-[#0f766e]': profileMenuOpen && !authUser,
                                    @if($hasHero) '!border-white/20 !bg-black/35 !text-white backdrop-blur-md': !scrolled && !authUser && !profileMenuOpen @endif
                                }"
                                :aria-label="authUser ? ('Profile ' + authUser.username) : 'Account'"
                                aria-haspopup="true"
                                :aria-expanded="profileMenuOpen ? 'true' : 'false'">
                            <template x-if="authUser && authUser.avatarUrl">
                                <img :src="authUser.avatarUrl" :alt="authUser.username" class="h-full w-full object-cover" />
                            </template>
                            <template x-if="authUser && !authUser.avatarUrl">
                                <span class="text-xs font-extrabold tracking-tight" x-text="authUser.initials"></span>
                            </template>
                            <template x-if="!authUser">
                                <span class="text-[19px]" data-lucide="user"></span>
                            </template>
                        </button>
                    </div>

                    <!-- Desktop actions: History, Favorites, Theme Toggle, Profile -->
                    <div class="hidden flex-shrink-0 items-center gap-4 lg:flex">
                        <button type="button" @click="openHistory()"
                                class="relative flex flex-col items-center justify-center gap-0.5 text-[#4c5b54] transition hover:text-[#0f766e]"
                                :class="{
                                    'text-[#0f766e]': historyModalOpen,
                                    @if($hasHero) '!text-white drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)] hover:!text-[#2dd4bf]': !scrolled && !historyModalOpen @endif
                                }">
                            <span class="text-[21px] leading-none" data-lucide="history"></span>
                            <span class="text-[11px] font-semibold leading-none">History</span>
                            <span class="absolute -right-1.5 -top-1 grid h-4 min-w-[16px] place-items-center rounded-full bg-[#0f766e] px-1 text-[9px] font-bold leading-none text-white"
                                  x-show="visibleHistory.length > 0" x-text="visibleHistory.length"></span>
                        </button>

                        <button type="button" @click="openFavorites()"
                                class="relative flex flex-col items-center justify-center gap-0.5 text-[#4c5b54] transition hover:text-[#ea580c]"
                                :class="{
                                    'text-[#ea580c]': favModalOpen,
                                    @if($hasHero) '!text-white drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)] hover:!text-[#fb923c]': !scrolled && !favModalOpen @endif
                                }">
                            <span class="text-[21px] leading-none" data-lucide="bookmark"></span>
                            <span class="text-[11px] font-semibold leading-none">Favorites</span>
                            <span class="absolute -right-1.5 -top-1 grid h-4 min-w-[16px] place-items-center rounded-full bg-[#ea580c] px-1 text-[9px] font-bold leading-none text-white"
                                  x-show="totalFavoritesCount > 0" x-text="totalFavoritesCount"></span>
                        </button>

                        <button type="button" @click="toggleTheme($event)"
                                class="flex flex-col items-center justify-center gap-0.5 text-[#4c5b54] transition hover:text-[#0f766e]"
                                @if($hasHero) :class="!scrolled ? '!text-white drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)] hover:!text-[#2dd4bf]' : ''" @endif
                                :aria-label="darkMode ? 'Switch to Light Mode' : 'Switch to Dark Mode'"
                                :title="darkMode ? 'Light Mode' : 'Dark Mode'">
                            <span x-show="!darkMode" class="text-[21px] leading-none" data-lucide="moon"></span>
                            <span x-show="darkMode" x-cloak class="text-[21px] leading-none" data-lucide="sun"></span>
                            <span class="text-[11px] font-semibold leading-none" x-text="darkMode ? 'Light' : 'Dark'">Dark</span>
                        </button>

                        <div class="relative">
                            <button type="button" @click="toggleProfileMenu()"
                                    class="flex flex-col items-center justify-center gap-0.5 text-[#4c5b54] transition hover:text-[#0f766e]"
                                    :class="{
                                        'text-[#0f766e]': profileMenuOpen,
                                        @if($hasHero) '!text-white drop-shadow-[0_1px_3px_rgba(0,0,0,0.8)] hover:!text-[#2dd4bf]': !scrolled && !profileMenuOpen @endif
                                    }"
                                    aria-haspopup="true"
                                    :aria-expanded="profileMenuOpen ? 'true' : 'false'">
                                <template x-if="authUser && authUser.avatarUrl">
                                    <img :src="authUser.avatarUrl" :alt="authUser.username" class="h-[22px] w-[22px] rounded-full object-cover ring-2 ring-[#0f766e]/40" />
                                </template>
                                <template x-if="authUser && !authUser.avatarUrl">
                                    <span class="grid h-[22px] w-[22px] place-items-center rounded-full bg-[#0f766e] text-[10px] font-extrabold leading-none text-white ring-2 ring-[#0f766e]/25" x-text="authUser.initials"></span>
                                </template>
                                <template x-if="!authUser">
                                    <span class="text-[21px] leading-none" data-lucide="user"></span>
                                </template>
                                <span class="max-w-[72px] truncate text-[11px] font-semibold leading-none" x-text="authUser ? authUser.username : 'Profile'">Profile</span>
                            </button>
                        </div>
                    </div>

                    <!-- Shared Profile Popover (anchored top-right for both mobile & desktop) -->
                    <div x-show="profileMenuOpen" x-cloak
                         @click.away="profileMenuOpen = false"
                         x-transition:enter="transition ease-out duration-150"
                         x-transition:enter-start="opacity-0 -translate-y-1.5 scale-95"
                         x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                         x-transition:leave="transition ease-in duration-100"
                         x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                         x-transition:leave-end="opacity-0 -translate-y-1 scale-95"
                         class="fixed right-3 top-[60px] z-50 w-[308px] max-w-[calc(100vw-24px)] origin-top-right rounded-2xl border border-[#dcd2bd] bg-[#fbf9f4] p-4 text-[#172a37] shadow-2xl dark:border-[#26323e] dark:bg-[#151c23] dark:text-[#edf2f6] sm:right-6 lg:top-[68px] lg:right-7">

                        <!-- Guest State: Register or Login -->
                        <template x-if="!authUser">
                            <div class="space-y-4">
                                <div class="flex items-start gap-3">
                                    <div class="grid h-10 w-10 flex-shrink-0 place-items-center rounded-xl border border-[#e0d9c8] bg-[#f6f1e8] text-[#0f766e] dark:border-[#26323e] dark:bg-[#1c252e] dark:text-[#2dd4bf]">
                                        <span class="text-[20px]" data-lucide="user"></span>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="text-sm font-extrabold tracking-tight text-[#172a37] dark:text-[#edf2f6]">Save your progress</p>
                                        <p class="mt-0.5 text-xs leading-relaxed text-[#5f6b63] dark:text-[#b5c3ce]">
                                            Register with a username &amp; password. Your browser history moves straight into your account.
                                        </p>
                                    </div>
                                </div>

                                <!-- Live local progress preview -->
                                <div x-show="animeHistory.length > 0 || readingHistory.length > 0 || totalFavoritesCount > 0"
                                     class="flex items-center justify-between rounded-xl border border-[#e5dcc9] bg-[#f6f1e8]/80 px-3 py-2 text-[11px] font-semibold text-[#37474f] dark:border-[#26323e] dark:bg-[#0f1419] dark:text-[#b5c3ce]">
                                    <span>In this browser</span>
                                    <span class="font-bold tabular-nums text-[#0f766e] dark:text-[#2dd4bf]"
                                          x-text="animeHistory.length + ' anime · ' + readingHistory.length + ' manga'"></span>
                                </div>

                                <div class="grid grid-cols-2 gap-2">
                                    <a href="{{ route('register') }}"
                                       class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl bg-[#0f766e] px-3 text-xs font-bold text-white shadow-sm transition hover:bg-[#115e59]">
                                        <span class="text-[15px]" data-lucide="user-plus"></span>
                                        <span>Register</span>
                                    </a>
                                    <a href="{{ route('login') }}"
                                       class="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl border border-[#d6cbb4] bg-white px-3 text-xs font-bold text-[#172a37] transition hover:border-[#0f766e] hover:text-[#0f766e] dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#edf2f6] dark:hover:border-[#2dd4bf] dark:hover:text-[#2dd4bf]">
                                        <span class="text-[15px]" data-lucide="log-in"></span>
                                        <span>Login</span>
                                    </a>
                                </div>
                            </div>
                        </template>

                        <!-- Logged-in State: User Details + Stats + Logout -->
                        <template x-if="authUser">
                            <div class="space-y-4">
                                <div class="flex items-center gap-3">
                                    <button type="button" @click="openAvatarModal()" title="Change profile picture"
                                            class="group relative grid h-12 w-12 flex-shrink-0 place-items-center overflow-hidden rounded-xl bg-[#0f766e] text-sm font-extrabold text-white shadow-sm ring-2 ring-transparent transition hover:ring-[#0f766e] dark:hover:ring-[#2dd4bf]">
                                        <template x-if="authUser.avatarUrl">
                                            <img :src="authUser.avatarUrl" :alt="authUser.username" class="h-full w-full object-cover" />
                                        </template>
                                        <template x-if="!authUser.avatarUrl">
                                            <span x-text="authUser.initials"></span>
                                        </template>
                                        <span class="absolute inset-0 flex items-center justify-center bg-black/50 text-white opacity-0 transition group-hover:opacity-100">
                                            <span class="text-[16px]" data-lucide="camera"></span>
                                        </span>
                                    </button>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-extrabold text-[#172a37] dark:text-[#edf2f6]" x-text="'@' + authUser.username"></p>
                                        <div class="mt-0.5 flex items-center gap-1.5 text-[11px] font-semibold text-[#5f6b63] dark:text-[#7f91a0]">
                                            <span class="inline-block h-1.5 w-1.5 rounded-full"
                                                  :class="syncState === 'syncing' ? 'bg-amber-500' : (syncState === 'error' ? 'bg-red-500' : 'bg-[#0f766e] dark:bg-[#2dd4bf]')"></span>
                                            <span x-text="syncState === 'syncing' ? 'Syncing...' : (syncState === 'error' ? 'Sync pending' : 'Auto-synced')"></span>
                                            <template x-if="authUser.joinedAt">
                                                <span x-text="'· ' + authUser.joinedAt"></span>
                                            </template>
                                        </div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-3 gap-2">
                                    <button type="button" @click="profileMenuOpen = false; isAnimeMode = true; openHistory();"
                                            class="rounded-xl border border-[#e5dcc9] bg-white px-2 py-2.5 text-center transition hover:border-[#0f766e] dark:border-[#26323e] dark:bg-[#1c252e] dark:hover:border-[#2dd4bf]">
                                        <p class="text-base font-extrabold tabular-nums text-[#172a37] dark:text-[#edf2f6]" x-text="animeHistory.length"></p>
                                        <p class="text-[10px] font-semibold text-[#6f7e75] dark:text-[#7f91a0]">Anime</p>
                                    </button>
                                    <button type="button" @click="profileMenuOpen = false; isAnimeMode = false; openHistory();"
                                            class="rounded-xl border border-[#e5dcc9] bg-white px-2 py-2.5 text-center transition hover:border-[#0f766e] dark:border-[#26323e] dark:bg-[#1c252e] dark:hover:border-[#2dd4bf]">
                                        <p class="text-base font-extrabold tabular-nums text-[#172a37] dark:text-[#edf2f6]" x-text="readingHistory.length"></p>
                                        <p class="text-[10px] font-semibold text-[#6f7e75] dark:text-[#7f91a0]">Manga</p>
                                    </button>
                                    <button type="button" @click="profileMenuOpen = false; openFavorites();"
                                            class="rounded-xl border border-[#e5dcc9] bg-white px-2 py-2.5 text-center transition hover:border-[#ea580c] dark:border-[#26323e] dark:bg-[#1c252e] dark:hover:border-[#fb923c]">
                                        <p class="text-base font-extrabold tabular-nums text-[#172a37] dark:text-[#edf2f6]" x-text="totalFavoritesCount"></p>
                                        <p class="text-[10px] font-semibold text-[#6f7e75] dark:text-[#7f91a0]">Favorites</p>
                                    </button>
                                </div>

                                <div class="grid grid-cols-2 gap-2 border-t border-[#e5dcc9] pt-3 dark:border-[#26323e]">
                                    <button type="button" @click="openAvatarModal()"
                                            class="inline-flex h-9 items-center justify-center gap-1.5 rounded-xl border border-[#dcd2bd] bg-white px-3 text-xs font-bold text-[#37474f] transition hover:border-[#0f766e] hover:text-[#0f766e] dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#b5c3ce] dark:hover:border-[#2dd4bf] dark:hover:text-[#2dd4bf]">
                                        <span class="text-[14px]" data-lucide="camera"></span>
                                        <span>Change Photo</span>
                                    </button>
                                    <button type="button" @click="logoutAccount()"
                                            class="inline-flex h-9 items-center justify-center gap-1.5 rounded-xl bg-[#ea580c]/10 px-3 text-xs font-bold text-[#c2410c] transition hover:bg-[#ea580c] hover:text-white dark:bg-[#ea580c]/15 dark:text-[#fb923c] dark:hover:bg-[#ea580c] dark:hover:text-white">
                                        <span class="text-[14px]" data-lucide="log-out"></span>
                                        <span>Log Out</span>
                                    </button>
                                </div>

                                <p x-show="dataStatusMsg" x-cloak class="text-[11px] font-semibold"
                                   :class="dataStatusType === 'error' ? 'text-red-500' : 'text-[#0f766e] dark:text-[#2dd4bf]'"
                                   x-text="dataStatusMsg"></p>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <!-- Mobile search & shortcut row: always visible on mobile, hidden on tablet+ -->
            <div class="flex items-center gap-2 px-3 pb-2.5 sm:px-6 md:hidden">
                <div class="min-w-0 flex-1">
                    @include('partials.live-search', ['variant' => 'mobile', 'hasHero' => $hasHero])
                </div>
                <a href="{{ $isAnimeMode ? route('anime.index', ['category' => 'trending']) : route('manga.index', ['category' => 'trending']) }}"
                   class="inline-flex h-9 items-center gap-1 rounded-xl border border-[#dcd2bd] bg-white/80 px-2.5 text-xs font-bold text-[#4c5b54] transition hover:text-[#0f766e] flex-shrink-0"
                   @if($hasHero) :class="!scrolled ? '!border-white/20 !bg-black/35 !text-white backdrop-blur-md hover:!text-[#2dd4bf]' : ''" @endif
                   title="Trending">
                    <span class="text-[18px] text-[#f97316]" data-lucide="flame"></span>
                    <span class="text-[11px] font-bold">Trending</span>
                </a>
            </div>
        </header>

        <main id="siteView" class="{{ $hasHero ? 'w-full flex-1 pb-28 lg:pb-14' : 'mx-auto w-full max-w-[1440px] flex-1 px-4 py-5 pb-28 sm:px-6 lg:px-7 lg:py-8 lg:pb-14' }}">

        {{ $slot }}
        </main>
    </div>

    <!-- Mobile bottom navigation (sleek docked bar) -->
    <nav class="mobile-dock fixed inset-x-0 bottom-0 z-40 border-t border-[#e0d9c8] bg-[#faf7f0]/95 shadow-[0_-6px_24px_-12px_rgba(23,42,55,0.16)] backdrop-blur-md pb-safe lg:hidden"
         aria-label="Main navigation">
        <div class="mx-auto grid max-w-md grid-cols-4">
            <a href="{{ route('manga.index') }}"
               class="relative flex flex-col items-center justify-center gap-0.5 pt-2 pb-1.5 text-[10px] transition active:scale-95 {{ !$isAnimeMode ? 'font-bold text-[#0f766e]' : 'font-medium text-[#6f7e75]' }}"
               @if(!$isAnimeMode) aria-current="page" @endif>
                @if(!$isAnimeMode)
                    <span class="absolute top-0 h-[2.5px] w-8 rounded-b-full bg-[#0f766e]"></span>
                @endif
                <span class="grid h-7 w-12 place-items-center rounded-full transition {{ !$isAnimeMode ? 'bg-[#0f766e]/12' : '' }}">
                    <span class="text-[21px] leading-none" data-lucide="book-open"></span>
                </span>
                <span>Manga</span>
            </a>

            <a href="{{ route('anime.index') }}"
               class="relative flex flex-col items-center justify-center gap-0.5 pt-2 pb-1.5 text-[10px] transition active:scale-95 {{ $isAnimeMode ? 'font-bold text-[#0f766e]' : 'font-medium text-[#6f7e75]' }}"
               @if($isAnimeMode) aria-current="page" @endif>
                @if($isAnimeMode)
                    <span class="absolute top-0 h-[2.5px] w-8 rounded-b-full bg-[#0f766e]"></span>
                @endif
                <span class="grid h-7 w-12 place-items-center rounded-full transition {{ $isAnimeMode ? 'bg-[#0f766e]/12' : '' }}">
                    <span class="text-[21px] leading-none" data-lucide="tv"></span>
                </span>
                <span>Anime</span>
            </a>

            <button type="button" @click="openHistory()"
                    class="relative flex flex-col items-center justify-center gap-0.5 pt-2 pb-1.5 text-[10px] transition active:scale-95"
                    :class="historyModalOpen ? 'font-bold text-[#0f766e]' : 'font-medium text-[#6f7e75]'">
                <span x-show="historyModalOpen" x-cloak class="absolute top-0 h-[2.5px] w-8 rounded-b-full bg-[#0f766e]"></span>
                <span class="relative grid h-7 w-12 place-items-center rounded-full transition"
                      :class="historyModalOpen ? 'bg-[#0f766e]/12' : ''">
                    <span class="text-[21px] leading-none" data-lucide="history"></span>
                    <span class="absolute right-1.5 top-0 grid h-4 min-w-[16px] place-items-center rounded-full bg-[#0f766e] px-1 text-[9px] font-bold leading-none text-white ring-2 ring-[#faf7f0]"
                          x-show="visibleHistory.length > 0" x-text="visibleHistory.length"></span>
                </span>
                <span>History</span>
            </button>

            <button type="button" @click="openFavorites()"
                    class="relative flex flex-col items-center justify-center gap-0.5 pt-2 pb-1.5 text-[10px] transition active:scale-95"
                    :class="favModalOpen ? 'font-bold text-[#ea580c]' : 'font-medium text-[#6f7e75]'">
                <span x-show="favModalOpen" x-cloak class="absolute top-0 h-[2.5px] w-8 rounded-b-full bg-[#ea580c]"></span>
                <span class="relative grid h-7 w-12 place-items-center rounded-full transition"
                      :class="favModalOpen ? 'bg-[#ea580c]/12' : ''">
                    <span class="text-[21px] leading-none" data-lucide="bookmark"></span>
                    <span class="absolute right-1.5 top-0 grid h-4 min-w-[16px] place-items-center rounded-full bg-[#ea580c] px-1 text-[9px] font-bold leading-none text-white ring-2 ring-[#faf7f0]"
                          x-show="totalFavoritesCount > 0" x-text="totalFavoritesCount"></span>
                </span>
                <span>Favorites</span>
            </button>
        </div>
    </nav>

    <!-- Favorites Modal (localStorage: Manga & Anime) -->
    <div x-cloak x-show="favModalOpen"
         role="dialog" aria-modal="true" aria-labelledby="favModalTitle"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0">
        <div class="w-full max-w-xl rounded-3xl border border-[#dcd2bd] bg-white p-4 sm:p-6 shadow-2xl space-y-4 max-h-[85vh] flex flex-col"
             @click.away="favModalOpen = false">
            <div class="flex items-center justify-between border-b border-[#e0d9c8] pb-3">
                <div class="flex items-center gap-2">
                    <span class="text-[#f97316]" data-lucide="bookmark"></span>
                    <h3 id="favModalTitle" class="text-lg font-bold text-[#172a37]" style="font-family: 'Plus Jakarta Sans', sans-serif;">Your Favorites</h3>
                </div>
                <button type="button" @click="favModalOpen = false" aria-label="Close favorites" class="text-gray-400 hover:text-gray-600 transition">
                    <span  data-lucide="x"></span>
                </button>
            </div>

            <!-- Manga / Anime tabs -->
            <div class="flex items-center gap-1.5 rounded-full border border-[#e0d9c8] bg-[#fbf9f4] p-1">
                <button type="button" @click="favTab = 'manga'"
                        class="flex-1 inline-flex items-center justify-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-bold transition"
                        :class="favTab === 'manga' ? 'bg-[#0f766e] text-white shadow-sm' : 'text-[#5f6b63] hover:text-[#172a37]'">
                    <span class="text-[16px]" data-lucide="book-open"></span>
                    <span>Manga</span>
                    <span class="rounded-full px-1.5 py-0.5 text-[10px]"
                          :class="favTab === 'manga' ? 'bg-white/20 text-white' : 'bg-[#0f766e]/10 text-[#0f766e]'"
                          x-text="favorites.length"></span>
                </button>
                <button type="button" @click="favTab = 'anime'"
                        class="flex-1 inline-flex items-center justify-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-bold transition"
                        :class="favTab === 'anime' ? 'bg-[#0f766e] text-white shadow-sm' : 'text-[#5f6b63] hover:text-[#172a37]'">
                    <span class="text-[16px]" data-lucide="tv"></span>
                    <span>Anime</span>
                    <span class="rounded-full px-1.5 py-0.5 text-[10px]"
                          :class="favTab === 'anime' ? 'bg-white/20 text-white' : 'bg-[#0f766e]/10 text-[#0f766e]'"
                          x-text="animeFavorites.length"></span>
                </button>
            </div>

            <!-- List favorit -->
            <div class="flex-1 overflow-y-auto space-y-3 custom-scroll pr-1">
                <template x-if="visibleFavorites.length === 0">
                    <div class="py-12 text-center text-[#6f7e75]">
                        <span class="text-4xl text-[#c1cbbb]" data-lucide="bookmark"></span>
                        <p class="mt-2 text-sm font-medium" x-text="favTab === 'anime' ? 'No anime saved yet.' : 'No manga saved yet.'"></p>
                        <p class="text-xs text-[#9aa29a]" x-text="favTab === 'anime' ? 'Click &quot;Add to Favorites&quot; on any anime detail page!' : 'Click &quot;Add to Favorites&quot; on your favorite manga page!'"></p>
                    </div>
                </template>

                <template x-for="item in visibleFavorites" :key="favTab + '-' + item.id">
                    <div class="relative overflow-hidden flex items-center gap-3 p-3 pr-14 rounded-2xl border border-[#eaddc2] bg-[#fbf9f4] hover:bg-[#f6ecda]/50 transition-colors">
                        <a :href="(favTab === 'anime' ? '/anime/' : '/manga/') + item.id" class="flex items-center gap-3 flex-1 min-w-0 group">
                            <img :src="item.coverUrl || noCoverSvg" :alt="item.title || 'Cover'" loading="lazy" decoding="async" class="w-12 h-16 rounded-xl object-cover shadow-sm flex-shrink-0" />
                            <div class="min-w-0 flex-1">
                                <h4 class="text-sm font-bold text-[#172a37] truncate group-hover:text-[#0f766e] transition-colors" x-text="item.title"></h4>
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                    <span class="inline-block text-[10px] font-semibold uppercase px-2 py-0.5 rounded-full bg-[#0f766e]/10 text-[#0f766e] whitespace-nowrap" x-text="item.status || 'Ongoing'"></span>
                                    <span x-show="item.format" class="inline-block text-[10px] font-semibold uppercase px-2 py-0.5 rounded-full bg-[#f97316]/10 text-[#c2410c] whitespace-nowrap" x-text="item.format"></span>
                                </div>
                            </div>
                        </a>
                        <button type="button" @click="removeVisibleFav(item)" class="btn-delete-card" title="Remove from favorites" aria-label="Remove from favorites">
                            <span class="btn-delete-idle-icon" aria-hidden="true">
                                <span data-lucide="trash-2" class="text-[16px] text-white"></span>
                            </span>
                            <span class="btn-delete-expanded">
                                <span data-lucide="trash-2" class="text-[18px] text-white flex-shrink-0"></span>
                                <span>Delete</span>
                            </span>
                        </button>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <!-- History Modal (localStorage) -->
    <div x-cloak x-show="historyModalOpen"
         role="dialog" aria-modal="true" aria-labelledby="historyModalTitle"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0">
        <div class="w-full max-w-xl rounded-3xl border border-[#dcd2bd] bg-white p-4 sm:p-6 shadow-2xl space-y-4 max-h-[85vh] flex flex-col"
             @click.away="historyModalOpen = false">
            <div class="flex items-center justify-between border-b border-[#e0d9c8] pb-3">
                <div class="flex items-center gap-2">
                    <span class="text-[#0f766e]" data-lucide="history"></span>
                    <h3 id="historyModalTitle" class="text-lg font-bold text-[#172a37]" style="font-family: 'Plus Jakarta Sans', sans-serif;" x-text="isAnimeMode ? 'Watch History' : 'Reading History'">Reading History</h3>
                </div>
                <button type="button" @click="historyModalOpen = false" aria-label="Close history" class="text-gray-400 hover:text-gray-600 transition">
                    <span  data-lucide="x"></span>
                </button>
            </div>

            <!-- List history (mode-aware: manga di mode manga, anime di mode anime) -->
            <div class="flex-1 overflow-y-auto space-y-3 custom-scroll pr-1">
                <template x-if="visibleHistory.length === 0">
                    <div class="py-12 text-center text-[#6f7e75]">
                        <span class="text-4xl text-[#c1cbbb]" :data-lucide="isAnimeMode ? 'tv' : 'book-open'"></span>
                        <p class="mt-2 text-sm font-medium" x-text="isAnimeMode ? 'No watch history yet.' : 'No reading history yet.'">No reading history yet.</p>
                        <p class="text-xs text-[#9aa29a]" x-text="isAnimeMode ? 'Watch any anime episode and your history will be saved here!' : 'Open any manga chapter and your history will be saved here!'">Open any manga chapter and your history will be saved here!</p>
                    </div>
                </template>

                <template x-for="item in visibleHistory" :key="item.id + '-' + (item.episodeId || item.chapterId || '')">
                    <div class="relative overflow-hidden flex flex-col sm:flex-row sm:items-center gap-2.5 sm:gap-3 p-3 sm:pr-[58px] rounded-2xl border border-[#eaddc2] bg-[#fbf9f4] hover:bg-[#f6ecda]/50 transition-colors">
                        <a :href="historyHref(item)" class="flex items-center gap-3 flex-1 min-w-0 group">
                            <img :src="item.coverUrl || noCoverSvg" :alt="item.title || 'Cover'" loading="lazy" decoding="async" class="w-12 h-16 rounded-xl object-cover shadow-sm flex-shrink-0" />
                            <div class="min-w-0 flex-1">
                                <h4 class="text-sm font-bold text-[#172a37] truncate group-hover:text-[#0f766e] transition-colors" x-text="item.title"></h4>

                                <template x-if="!isAnimeMode">
                                    <div class="mt-1 space-y-1.5">
                                        <div class="flex items-center gap-1.5 text-xs whitespace-nowrap overflow-hidden">
                                            <span class="font-semibold text-[#0f766e] flex-shrink-0">
                                                Ch. <span x-text="item.chapterNumber"></span>
                                            </span>
                                            <template x-if="item.page && Number(item.page) > 0">
                                                <span class="flex items-center gap-1.5 flex-shrink-0">
                                                    <span class="text-[10px] text-[#84948a]">•</span>
                                                    <span class="font-mono text-[11px] font-medium text-[#5f6b63] tabular-nums"
                                                          x-text="'Page ' + item.page + (item.totalPages > 0 ? '/' + item.totalPages : '')"></span>
                                                </span>
                                            </template>
                                            <span class="text-[10px] text-[#84948a]">•</span>
                                            <span class="text-[11px] text-[#84948a] truncate" x-text="item.readAt"></span>
                                        </div>
                                        <template x-if="item.totalPages > 0 && item.page > 0">
                                            <div class="h-1.5 w-full rounded-full bg-[#eaddc2] overflow-hidden">
                                                <div class="h-full rounded-full bg-[#0f766e]" :style="'width: ' + Math.min(100, Math.round(100 * item.page / item.totalPages)) + '%'"></div>
                                            </div>
                                        </template>
                                    </div>
                                </template>

                                <template x-if="isAnimeMode">
                                    <div class="mt-1 space-y-1.5">
                                        <div class="flex items-center gap-1.5 whitespace-nowrap overflow-hidden">
                                            <span class="text-xs font-semibold text-[#0f766e] flex-shrink-0">
                                                Ep. <span x-text="item.episodeNumber"></span>
                                            </span>
                                            <span class="text-[10px] text-[#84948a]">•</span>
                                            <span class="font-mono text-[11px] text-[#84948a] tabular-nums truncate" x-text="fmtTime(item.positionSec) + ' / ' + fmtTime(item.durationSec)"></span>
                                        </div>
                                        <div class="h-1.5 w-full rounded-full bg-[#eaddc2] overflow-hidden">
                                            <div class="h-full rounded-full bg-[#0f766e]" :style="'width: ' + (item.durationSec > 0 ? Math.min(100, Math.round(100 * (item.positionSec || 0) / item.durationSec)) : 0) + '%'"></div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </a>

                        <div class="flex items-center pr-[46px] sm:pr-0 flex-shrink-0">
                            <a :href="historyHref(item)"
                               class="flex-1 sm:flex-none inline-flex h-[38px] items-center justify-center rounded-xl bg-[#0f766e] px-4 text-xs font-bold text-white transition-colors hover:bg-[#115e59] shadow-sm">
                                Continue
                            </a>
                        </div>

                        <button type="button" @click="removeHistoryItem(item)" class="btn-delete-card btn-delete-card--history" title="Remove from history" aria-label="Remove from history">
                            <span class="btn-delete-idle-icon" aria-hidden="true">
                                <span data-lucide="trash-2" class="text-[16px] text-white"></span>
                            </span>
                            <span class="btn-delete-expanded">
                                <span data-lucide="trash-2" class="text-[18px] text-white flex-shrink-0"></span>
                                <span>Delete</span>
                            </span>
                        </button>
                    </div>
                </template>

                <div x-show="visibleHistory.length > 0" class="pt-1 text-right">
                    <button type="button" @click="clearVisibleHistory()"
                            class="text-xs font-bold hover:underline"
                            :class="confirmClearHistory ? 'text-red-600' : 'text-[#ea580c]'"
                            x-text="confirmClearHistory ? 'Click again to confirm clear' : 'Clear all history'"></button>
                </div>
            </div>
        </div>
    </div>

    <!-- Change Profile Picture Modal -->
    <div x-cloak x-show="avatarModalOpen"
         role="dialog" aria-modal="true" aria-labelledby="avatarModalTitle"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/55 p-4 backdrop-blur-sm"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0">
        <div class="w-full max-w-sm rounded-3xl border border-[#dcd2bd] bg-[#fbf9f4] p-5 text-[#172a37] shadow-2xl dark:border-[#26323e] dark:bg-[#151c23] dark:text-[#edf2f6]"
             @click.away="avatarModalOpen = false">
            <div class="flex items-center justify-between border-b border-[#e5dcc9] pb-3 dark:border-[#26323e]">
                <div class="flex items-center gap-2">
                    <span class="text-[18px] text-[#0f766e] dark:text-[#2dd4bf]" data-lucide="camera"></span>
                    <h3 id="avatarModalTitle" class="text-base font-extrabold">Profile Picture</h3>
                </div>
                <button type="button" @click="avatarModalOpen = false" aria-label="Close"
                        class="rounded-lg p-1 text-[#7f91a0] transition hover:text-[#172a37] dark:hover:text-white">
                    <span class="text-[18px]" data-lucide="x"></span>
                </button>
            </div>

            <div class="mt-5 flex flex-col items-center gap-4">
                <!-- Live circular preview -->
                <div class="relative grid h-28 w-28 place-items-center overflow-hidden rounded-full border-2 border-[#0f766e]/40 bg-[#0f766e] text-2xl font-extrabold text-white shadow-md dark:border-[#2dd4bf]/40">
                    <template x-if="avatarPreview">
                        <img :src="avatarPreview" alt="Avatar preview" class="h-full w-full object-cover" />
                    </template>
                    <template x-if="!avatarPreview">
                        <span x-text="authUser?.initials || 'U'"></span>
                    </template>
                </div>

                <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-[#d6cbb4] bg-white px-4 py-2 text-xs font-bold text-[#172a37] shadow-sm transition hover:border-[#0f766e] hover:text-[#0f766e] dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#edf2f6] dark:hover:border-[#2dd4bf] dark:hover:text-[#2dd4bf]">
                    <span class="text-[15px]" data-lucide="upload"></span>
                    <span>Choose Photo</span>
                    <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" @change="onAvatarFilePicked($event)" />
                </label>

                <p class="text-center text-[11px] text-[#6f7e75] dark:text-[#7f91a0]">
                    JPG, PNG, or WebP. Automatically cropped to a crisp square.
                </p>

                <p x-show="avatarError" x-cloak class="text-center text-xs font-semibold text-red-500" x-text="avatarError"></p>
            </div>

            <div class="mt-5 flex items-center justify-between gap-2 border-t border-[#e5dcc9] pt-4 dark:border-[#26323e]">
                <button type="button"
                        x-show="authUser?.avatarUrl || avatarPreview"
                        :disabled="avatarSaving"
                        @click="saveAvatar(true)"
                        class="inline-flex h-9 items-center gap-1.5 rounded-xl px-3 text-xs font-bold text-[#c2410c] transition hover:bg-[#ea580c]/10 dark:text-[#fb923c] disabled:opacity-50">
                    <span class="text-[14px]" data-lucide="trash-2"></span>
                    <span>Remove</span>
                </button>
                <div class="ml-auto flex items-center gap-2">
                    <button type="button" @click="avatarModalOpen = false"
                            class="inline-flex h-9 items-center rounded-xl border border-[#dcd2bd] bg-white px-3.5 text-xs font-bold text-[#37474f] transition hover:border-[#0f766e] dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#b5c3ce]">
                        Cancel
                    </button>
                    <button type="button"
                            :disabled="avatarSaving || !avatarPreview"
                            @click="saveAvatar(false)"
                            class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-[#0f766e] px-4 text-xs font-bold text-white shadow-sm transition hover:bg-[#115e59] disabled:opacity-50">
                        <span x-text="avatarSaving ? 'Saving...' : 'Save Photo'">Save Photo</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    @include('partials.animated-favicon')
</body>
</html>

