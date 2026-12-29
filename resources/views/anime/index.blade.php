<x-manga-layout title="BiblioAnime — Watch Anime with English Subs for Free" :has-hero="$mode === 'home' && !empty($hero)">
    @if($mode === 'home')
        {{-- ===== HERO SLIDER: Full-bleed iQIYI-inspired layout ===== --}}
        @if(!empty($hero))
            <section x-data="{
                    active: 0,
                    total: {{ count($hero) }},
                    loaded: { 0: true },
                    timer: null,
                    preloadTimer: null,
                    visHandler: null,
                    reducedQuery: null,
                    reducedHandler: null,
                    isReducedMotion() {
                        return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
                    },
                    touchStartX: 0,
                    touchEndX: 0,
                    ensureLoaded(idx) {
                        if (this.total <= 0) return;
                        const cur = ((idx % this.total) + this.total) % this.total;
                        this.loaded[cur] = true;
                        if (this.total > 1) {
                            this.loaded[(cur + 1) % this.total] = true;
                        }
                    },
                    next() {
                        this.active = (this.active + 1) % this.total;
                        this.ensureLoaded(this.active);
                    },
                    prev() {
                        this.active = (this.active - 1 + this.total) % this.total;
                        this.ensureLoaded(this.active);
                    },
                    goTo(i) {
                        this.active = i;
                        this.ensureLoaded(i);
                        this.stop();
                        this.start();
                    },
                    handleTouchStart(e) {
                        this.stop();
                        if (e.changedTouches && e.changedTouches[0]) {
                            this.touchStartX = e.changedTouches[0].screenX;
                        }
                    },
                    handleTouchEnd(e) {
                        if (e.changedTouches && e.changedTouches[0]) {
                            this.touchEndX = e.changedTouches[0].screenX;
                            const diff = this.touchStartX - this.touchEndX;
                            if (Math.abs(diff) > 40) {
                                if (diff > 0) {
                                    this.next();
                                } else {
                                    this.prev();
                                }
                            }
                        }
                        this.start();
                    },
                    start() {
                        if (this.isReducedMotion() || document.hidden || this.total <= 1) return;
                        if (!this.timer) {
                            this.timer = setInterval(() => this.next(), 6000);
                        }
                    },
                    stop() {
                        if (this.timer) {
                            clearInterval(this.timer);
                            this.timer = null;
                        }
                    },
                    init() {
                        this.visHandler = () => {
                            if (document.hidden) {
                                this.stop();
                            } else {
                                this.start();
                            }
                        };
                        document.addEventListener('visibilitychange', this.visHandler);

                        if (window.matchMedia) {
                            this.reducedQuery = window.matchMedia('(prefers-reduced-motion: reduce)');
                            this.reducedHandler = (e) => {
                                if (e.matches) {
                                    this.stop();
                                } else {
                                    this.start();
                                }
                            };
                            if (this.reducedQuery.addEventListener) {
                                this.reducedQuery.addEventListener('change', this.reducedHandler);
                            } else if (this.reducedQuery.addListener) {
                                this.reducedQuery.addListener(this.reducedHandler);
                            }
                        }

                        if (typeof this.$cleanup === 'function') {
                            this.$cleanup(() => this.destroy());
                        }

                        this.preloadTimer = setTimeout(() => this.ensureLoaded(0), 1800);
                        this.start();
                    },
                    destroy() {
                        this.stop();
                        if (this.preloadTimer) {
                            clearTimeout(this.preloadTimer);
                            this.preloadTimer = null;
                        }
                        if (this.visHandler) {
                            document.removeEventListener('visibilitychange', this.visHandler);
                            this.visHandler = null;
                        }
                        if (this.reducedQuery && this.reducedHandler) {
                            if (this.reducedQuery.removeEventListener) {
                                this.reducedQuery.removeEventListener('change', this.reducedHandler);
                            } else if (this.reducedQuery.removeListener) {
                                this.reducedQuery.removeListener(this.reducedHandler);
                            }
                            this.reducedHandler = null;
                        }
                    }
                }"
                @mouseenter="stop()"
                @mouseleave="start()"
                @touchstart.passive="handleTouchStart($event)"
                @touchend.passive="handleTouchEnd($event)"
                class="relative isolate z-0 w-full h-[70svh] min-h-[460px] max-h-[620px] sm:h-[560px] lg:h-[600px] overflow-hidden bg-transparent select-none">

                @foreach($hero as $i => $slide)
                    @php
                        $desktopArt = $slide['heroUrl'] ?: ($slide['bannerUrl'] ?? null);
                        $mobileArt = !empty($slide['coverUrl']) ? $slide['coverUrl'] : $desktopArt;
                        $hasLandscape = ($slide['heroArtType'] ?? ($desktopArt ? 'landscape' : 'portrait')) === 'landscape' && !empty($desktopArt);
                        $isPortraitFallback = !$hasLandscape && !empty($mobileArt);
                    @endphp
                    <div class="absolute inset-0 transition-opacity duration-700 ease-in-out"
                         :class="active === {{ $i }} ? 'opacity-100 z-10' : 'opacity-0 z-0 pointer-events-none'">
                        {{-- Backdrop: mobile loads vertical cover; desktop loads HD landscape banner or blurred ambient backdrop --}}
                        <div class="absolute inset-0 hero-backdrop-mask">
                            @if($hasLandscape || $isPortraitFallback)
                                @if($i > 0)<template x-if="loaded[{{ $i }}]">@endif
                                    <picture>
                                        @if($mobileArt)
                                            <source media="(max-width: 639px)" srcset="{{ $mobileArt }}">
                                        @endif
                                        <img src="{{ $hasLandscape ? $desktopArt : $mobileArt }}"
                                             alt="{{ $slide['title'] }}"
                                             @if($i === 0) fetchpriority="high" @endif
                                             decoding="async"
                                             referrerpolicy="no-referrer"
                                             class="absolute inset-0 h-full w-full object-cover object-top sm:object-center {{ $isPortraitFallback ? 'sm:blur-2xl sm:scale-110 sm:brightness-[0.42] sm:saturate-125' : '' }}" />
                                    </picture>
                                @if($i > 0)</template>@endif
                            @else
                                <div class="absolute inset-0 bg-gradient-to-br from-[#172a37] via-[#111e28] to-[#0e1419]"></div>
                            @endif

                            {{-- Top dark gradient for transparent navbar legibility --}}
                            <div class="absolute inset-x-0 top-0 h-32 sm:h-36 bg-gradient-to-b from-black/75 via-black/35 to-transparent sm:from-black/85 sm:via-black/40 z-10"></div>

                            {{-- Mobile bottom dark gradient (~42% height, transparent to 85-90% dark navy) --}}
                            <div class="sm:hidden absolute inset-x-0 bottom-0 h-[42%] bg-gradient-to-t from-[#0b141a]/90 via-[#0b141a]/65 via-55% to-transparent z-10"></div>

                            {{-- Desktop/tablet left dark gradient --}}
                            <div class="hidden sm:block absolute inset-0 bg-gradient-to-r from-[#0b141a]/95 via-[#0b141a]/65 via-45% to-transparent z-10"></div>
                        </div>

                        {{-- Text content block (+ crisp framed poster on desktop when slide has portrait cover only) --}}
                        <div class="relative mx-auto flex h-full w-full max-w-[1440px] flex-col sm:flex-row justify-end sm:justify-between items-center sm:items-end text-center sm:text-left gap-8 px-4 sm:px-6 lg:px-7 pt-20 pb-[92px] sm:pb-16 lg:pb-16 z-30">
                            <div class="w-full max-w-2xl space-y-2 sm:space-y-4">
                                <div class="inline-flex w-fit mx-auto sm:mx-0 items-center gap-1 rounded-full bg-[#f97316] px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-[0.16em] text-white sm:gap-1.5 sm:px-3.5 sm:py-1 sm:text-[11px] shadow-sm">
                                    <span class="text-[13px] sm:text-sm" data-lucide="flame"></span>
                                    Trending #{{ $i + 1 }}
                                </div>

                                <h1 class="line-clamp-2 text-2xl font-extrabold leading-tight tracking-tight text-white drop-shadow-md sm:text-4xl xl:text-5xl break-words">
                                    {{ $slide['title'] }}
                                </h1>

                                <div class="flex flex-nowrap sm:flex-wrap items-center justify-center sm:justify-start gap-1.5 text-[11px] font-semibold text-white/90 sm:gap-2 sm:text-xs overflow-hidden">
                                    @if($slide['score'])
                                        <span class="flex-shrink-0 inline-flex items-center gap-1 rounded-full bg-white/20 px-2 py-0.5 sm:px-2.5 backdrop-blur-md">
                                            <span class="text-xs sm:text-sm text-[#fbbf24]" data-lucide="star"></span>{{ $slide['score'] }}
                                        </span>
                                    @endif
                                    @if($slide['year'])
                                        <span class="flex-shrink-0 rounded-full bg-white/20 px-2 py-0.5 sm:px-2.5 backdrop-blur-md">{{ $slide['year'] }}</span>
                                    @endif
                                    <span class="hidden sm:inline-flex flex-shrink-0 rounded-full bg-white/20 px-2.5 py-0.5 backdrop-blur-md">{{ $slide['format'] }}</span>
                                    @if($slide['episodes'])
                                        <span class="hidden sm:inline-flex flex-shrink-0 rounded-full bg-white/20 px-2.5 py-0.5 backdrop-blur-md">{{ $slide['episodes'] }} EP</span>
                                    @endif
                                    <span class="flex-shrink-0 rounded-full bg-[#0f766e] px-2 py-0.5 sm:px-2.5 text-white shadow-sm">{{ $slide['status'] }}</span>
                                </div>

                                <div class="hidden sm:block">
                                    <p class="text-xs leading-relaxed text-white/80 line-clamp-2 drop-shadow-sm sm:text-sm">
                                        {{ $slide['description'] }}
                                    </p>
                                </div>

                                <div class="flex w-full sm:w-auto items-center justify-center sm:justify-start gap-2.5 pt-1 sm:gap-3">
                                    <a href="{{ route('anime.show', ['id' => $slide['id']]) }}"
                                       class="hero-mobile-btn-primary flex-1 sm:flex-initial inline-flex h-[46px] sm:h-auto sm:min-h-[44px] items-center justify-center gap-1.5 rounded-full bg-white px-5 py-2.5 text-xs font-bold text-[#172a37] shadow-lg transition hover:bg-[#f97316] hover:text-white sm:gap-2 sm:text-sm">
                                        <span class="text-[18px] sm:text-xl" data-lucide="circle-play"></span> Watch Now
                                    </a>
                                    <a href="{{ route('anime.index', ['category' => 'trending']) }}"
                                       class="hero-glass-btn flex-1 sm:flex-initial inline-flex h-[46px] sm:h-auto sm:min-h-[44px] items-center justify-center gap-1.5 rounded-full px-5 py-2.5 text-xs font-bold text-white transition sm:gap-2 sm:text-sm">
                                        All Trending
                                    </a>
                                </div>
                            </div>

                            @if($isPortraitFallback)
                                <a href="{{ route('anime.show', ['id' => $slide['id']]) }}"
                                   class="hidden sm:block flex-shrink-0 mb-2 mr-2 lg:mr-6 group/poster">
                                    @if($i > 0)<template x-if="loaded[{{ $i }}]">@endif
                                        <div class="relative aspect-[2/3] h-[310px] lg:h-[370px] overflow-hidden rounded-2xl ring-1 ring-white/20 shadow-[0_24px_60px_-12px_rgba(0,0,0,0.75)] transition-transform duration-500 group-hover/poster:scale-[1.02]">
                                            <img src="{{ $mobileArt }}"
                                                 alt="{{ $slide['title'] }}"
                                                 @if($i === 0) fetchpriority="high" @endif
                                                 decoding="async"
                                                 referrerpolicy="no-referrer"
                                                 class="h-full w-full object-cover" />
                                        </div>
                                    @if($i > 0)</template>@endif
                                </a>
                            @endif
                        </div>
                    </div>
                @endforeach

                {{-- Dot Indicators: mobile centered above fade zone; desktop bottom-right --}}
                <div class="absolute inset-x-0 bottom-[52px] justify-center gap-0.5 sm:gap-0 sm:inset-x-auto sm:right-6 lg:right-12 sm:bottom-6 lg:bottom-7 z-30 flex items-center">
                    @foreach(array_slice($hero, 0, 6) as $i => $slide)
                        <button type="button" @click="goTo({{ $i }})"
                                :aria-label="'Go to slide {{ $i + 1 }}'"
                                class="group flex min-w-[32px] h-11 sm:w-11 items-center justify-center focus:outline-none"
                                :class="active === {{ $i }} ? '-mx-1 sm:mx-0' : '-mx-2.5 sm:mx-0'">
                            <span class="block h-1.5 rounded-full drop-shadow-sm transition-all duration-300"
                                  :class="active === {{ $i }} ? 'w-5 bg-white dark:bg-white sm:w-6' : 'w-1.5 bg-white/50 dark:bg-white/50 sm:bg-white/40 group-hover:bg-white/70'"></span>
                        </button>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- ===== MAIN HOME CONTENT ===== --}}
        <div class="mx-auto w-full max-w-[1440px] px-4 sm:px-6 lg:px-7 space-y-9 pt-5 sm:pt-4 relative z-20">

            {{-- ===== CONTINUE WATCHING (cinematic wide resume cards, deduplicated per anime) ===== --}}
            <section x-data="{
                        rawItems: JSON.parse(localStorage.getItem('biblioanime_history') || '[]'),
                        canLeft: false,
                        canRight: false,
                        refreshHistory() {
                            try {
                                const parsed = JSON.parse(localStorage.getItem('biblioanime_history') || '[]');
                                this.rawItems = Array.isArray(parsed) ? parsed : [];
                            } catch (e) {
                                this.rawItems = [];
                            }
                            this.$nextTick(() => this.syncArrows());
                        },
                        get items() {
                            const seen = new Set();
                            const unique = [];
                            for (const item of this.rawItems) {
                                if (!item || !item.id) continue;
                                const key = String(item.id);
                                if (seen.has(key)) continue;
                                seen.add(key);
                                unique.push(item);
                                if (unique.length >= 10) break;
                            }
                            return unique;
                        },
                        syncArrows() {
                            const el = this.$refs.rail;
                            if (!el) return;
                            this.canLeft = el.scrollLeft > 8;
                            this.canRight = el.scrollLeft + el.clientWidth < el.scrollWidth - 8;
                        },
                        scrollRail(dir) {
                            const el = this.$refs.rail;
                            if (!el) return;
                            el.scrollBy({ left: dir * Math.max(320, el.clientWidth * 0.78), behavior: 'smooth' });
                        },
                        progressPct(item) {
                            const pos = Number(item.positionSec || 0);
                            const dur = Number(item.durationSec || 0);
                            if (dur <= 0 || pos <= 0) return 0;
                            return Math.min(100, Math.max(4, Math.round((pos / dur) * 100)));
                        },
                        remainingLabel(item) {
                            const pos = Number(item.positionSec || 0);
                            const dur = Number(item.durationSec || 0);
                            if (dur <= 0 || pos <= 0) return '';
                            const rem = Math.max(0, Math.round((dur - pos) / 60));
                            if (pos / dur >= 0.95 || rem === 0) return 'Finished';
                            return rem + 'm left';
                        },
                        rel(item) {
                            const raw = item.updatedAt || item.watchedAt;
                            if (raw) {
                                const d = Number(raw) || (raw ? Date.parse(raw) : 0);
                                if (d && d > 1577836800000) {
                                    const diff = Math.max(0, Date.now() - d);
                                    const m = Math.floor(diff / 60000);
                                    if (m < 1) return 'Just now';
                                    if (m < 60) return m + 'm ago';
                                    const h = Math.floor(m / 60);
                                    if (h < 24) return h + 'h ago';
                                    return Math.floor(h / 24) + 'd ago';
                                }
                            }
                            return 'Recently';
                        }
                     }"
                     x-init="$nextTick(() => syncArrows())"
                     @biblio:library-synced.window="refreshHistory()"
                     @biblio:library-changed.window="refreshHistory()"
                     @resize.window.debounce.150ms="syncArrows()"
                     x-show="items.length > 0" x-cloak>
                <div class="mb-4 flex flex-wrap items-end justify-between gap-2">
                    <div>
                        <p class="font-mono text-[10px] uppercase tracking-[0.18em] text-[#84948a]">Pick up where you left off</p>
                        <h2 class="font-display text-xl font-bold text-[#172a37] sm:text-2xl">Continue Watching</h2>
                    </div>
                    <x-section-link @click="openHistory()" class="bg-white dark:bg-[#161618] relative z-30 shadow-sm">View all history</x-section-link>
                </div>

                <div class="group/rail relative">
                    <button type="button" x-show="canLeft" x-cloak @click="scrollRail(-1)" aria-label="Scroll left"
                            class="hidden md:grid absolute -left-3 top-1/2 z-20 h-10 w-10 -translate-y-1/2 place-items-center rounded-full border border-[#e0d9c8] bg-white/95 text-[#172a37] shadow-md opacity-0 transition hover:border-[#0f766e] hover:text-[#0f766e] group-hover/rail:opacity-100 focus-visible:opacity-100">
                        <span class="text-lg" data-lucide="chevron-left"></span>
                    </button>
                    <button type="button" x-show="canRight" x-cloak @click="scrollRail(1)" aria-label="Scroll right"
                            class="hidden md:grid absolute -right-3 top-1/2 z-20 h-10 w-10 -translate-y-1/2 place-items-center rounded-full border border-[#e0d9c8] bg-white/95 text-[#172a37] shadow-md opacity-0 transition hover:border-[#0f766e] hover:text-[#0f766e] group-hover/rail:opacity-100 focus-visible:opacity-100">
                        <span class="text-lg" data-lucide="chevron-right"></span>
                    </button>

                    <div x-ref="rail" @scroll.passive="syncArrows()" class="rail-x no-scrollbar !pb-1">
                        <template x-for="item in items" :key="item.id + '-' + (item.episodeId || '')">
                            <a :href="'/anime/' + item.id + '/watch?ep=' + encodeURIComponent(item.episodeId || '') + '&n=' + encodeURIComponent(item.episodeNumber || 1) + '&t=' + Math.max(0, Math.floor((item.positionSec || 0) - 5)) + (item.server ? '&server=' + encodeURIComponent(item.server) : '') + (item.audio === 'dub' ? '&audio=dub' : '')"
                               class="group relative block aspect-[16/10] w-[272px] overflow-hidden rounded-2xl border border-[#dcd2bd] bg-[#13232e] shadow-sm transition duration-300 hover:-translate-y-0.5 hover:border-[#0f766e]/70 hover:shadow-[0_18px_36px_-16px_rgba(23,42,55,0.55)] sm:w-[316px]">
                                <img :src="item.bannerUrl || item.coverUrl || noCoverSvg" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                     class="h-full w-full object-cover object-top opacity-90 transition duration-500 group-hover:scale-105 group-hover:opacity-100" />
                                <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#08131a]/95 via-[#08131a]/40 to-[#08131a]/15"></div>

                                {{-- Top bar: Episode pill + remaining time --}}
                                <div class="absolute inset-x-3 top-3 flex items-center justify-between gap-2">
                                    <span class="inline-flex items-center rounded-full bg-black/65 px-2.5 py-0.5 text-[11px] font-bold text-white backdrop-blur-sm tabular-nums">
                                        Ep <span class="ml-0.5" x-text="item.episodeNumber || '1'"></span>
                                    </span>
                                    <span x-show="remainingLabel(item)" x-text="remainingLabel(item)"
                                          class="rounded-full bg-black/60 px-2.5 py-0.5 text-[10px] font-semibold text-white/85 backdrop-blur-sm tabular-nums"></span>
                                </div>

                                {{-- Subtle centered frosted play cue on hover --}}
                                <div class="pointer-events-none absolute inset-0 flex items-center justify-center">
                                    <span class="grid h-12 w-12 scale-90 place-items-center rounded-full bg-white/20 text-white opacity-0 ring-1 ring-white/35 backdrop-blur-md transition duration-200 group-hover:scale-100 group-hover:opacity-100">
                                        <span class="text-[22px]" data-lucide="play"></span>
                                    </span>
                                </div>

                                {{-- Bottom title + timestamp --}}
                                <div class="absolute inset-x-3.5 bottom-3">
                                    <h3 class="truncate font-display text-sm font-bold text-white drop-shadow-sm transition-colors group-hover:text-[#fde68a]" x-text="item.title"></h3>
                                    <div class="mt-0.5 flex items-center justify-between gap-2 text-[11px] font-medium text-white/70">
                                        <span x-text="rel(item)"></span>
                                        <span x-show="progressPct(item) > 0" class="font-mono text-[10px] font-semibold text-[#2dd4bf] tabular-nums" x-text="progressPct(item) + '%'"></span>
                                    </div>
                                </div>

                                {{-- Flush edge-to-edge bottom progress track --}}
                                <div class="absolute inset-x-0 bottom-0 h-[3.5px] bg-white/20">
                                    <div class="h-full bg-[#2dd4bf] transition-all" :style="'width:' + (progressPct(item) || 0) + '%'"></div>
                                </div>
                            </a>
                        </template>
                    </div>
                </div>
            </section>

            @if(empty($hero) && empty($trending) && empty($topRated) && empty($upcoming))
                <section class="rounded-3xl border border-[#dcd2bd] bg-white/90 px-6 py-12 text-center shadow-sm">
                    <span class="mx-auto mb-3 grid h-12 w-12 place-items-center rounded-2xl bg-[#0f766e]/10 text-[#0f766e]">
                        <span class="text-2xl" data-lucide="tv"></span>
                    </span>
                    <h2 class="font-display text-lg font-bold text-[#172a37]">Anime catalog is temporarily unavailable</h2>
                    <p class="mx-auto mt-1.5 max-w-md text-xs text-[#6f7e75]">
                        Our upstream anime source (AniList) took too long to respond. Try refreshing in a moment.
                    </p>
                    <button type="button" onclick="window.location.reload()"
                            class="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-[#0f766e] px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-[#115e59]">
                        Reload Page
                    </button>
                </section>
            @endif

            {{-- 1. TRENDING CHART / TOP 10 RIGHT NOW (Editorial Cinema Chart) --}}
            @php
                $top10 = array_slice($trending ?? [], 0, 10);
                $rank1 = $top10[0] ?? null;
                $runnersUp = array_slice($top10, 1, 2);
                $podium = array_slice($top10, 0, 3);
                $rest = array_slice($top10, 3);
                $podiumAccent = [
                    0 => ['num' => '01', 'tag' => 'bg-[#fbbf24] text-[#172a37]', 'stroke' => 'rgba(251, 191, 36, 0.32)', 'glow' => 'text-[#fbbf24]'],
                    1 => ['num' => '02', 'tag' => 'bg-[#e2e8f0] text-[#172a37]', 'stroke' => 'rgba(226, 232, 240, 0.28)', 'glow' => 'text-[#e2e8f0]'],
                    2 => ['num' => '03', 'tag' => 'bg-[#f97316] text-white', 'stroke' => 'rgba(249, 115, 22, 0.34)', 'glow' => 'text-[#fb923c]'],
                ];
            @endphp
            @if(count($top10))
                <section>
                    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                        <div class="flex items-baseline gap-3">
                            <h2 class="font-display text-xl font-extrabold tracking-tight text-[#172a37] sm:text-2xl">Top {{ count($top10) }} right now</h2>
                            <span class="hidden text-xs font-medium text-[#84948a] sm:inline">Live weekly ranking</span>
                        </div>
                        <x-section-link :href="route('anime.index', ['category' => 'trending'])">Full ranking</x-section-link>
                    </div>

                    {{-- Mobile (<sm): Horizontal Editorial Snap Deck (distinctive cover-stage cards, not 3 identical stacked boxes) --}}
                    <div class="-mx-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-4 pb-1 no-scrollbar sm:hidden">
                        @foreach($podium as $i => $anime)
                            @php $acc = $podiumAccent[$i] ?? $podiumAccent[2]; @endphp
                            <a href="{{ route('anime.show', ['id' => $anime['id']]) }}"
                               class="group relative flex flex-shrink-0 snap-start flex-col justify-between overflow-hidden rounded-[22px] border border-[#e0d9c8] bg-[#121417] p-4 shadow-sm {{ $i === 0 ? 'w-[84vw] max-w-[330px] min-h-[268px]' : 'w-[76vw] max-w-[296px] min-h-[268px]' }}">
                                <img src="{{ $anime['bannerUrl'] ?: $anime['coverUrl'] }}" alt="{{ $anime['title'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                     class="absolute inset-0 h-full w-full object-cover object-top opacity-70 transition duration-500 group-hover:scale-105" />
                                <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#0b0d10] via-[#0b0d10]/65 to-[#0b0d10]/20"></div>

                                {{-- Oversized architectural numeral --}}
                                <span aria-hidden="true"
                                      class="pointer-events-none absolute -right-2 -top-4 select-none font-display text-[104px] font-black leading-none tracking-tighter tabular-nums text-transparent"
                                      style="-webkit-text-stroke: 1.5px {{ $acc['stroke'] }};">
                                    {{ $acc['num'] }}
                                </span>

                                {{-- Top bar: rank label + score --}}
                                <div class="relative flex items-center justify-between gap-2">
                                    <span class="inline-flex h-6 items-center rounded-full px-2.5 text-[10px] font-extrabold tracking-wide tabular-nums {{ $acc['tag'] }}">
                                        NO. {{ $acc['num'] }}
                                    </span>
                                    @if($anime['score'])
                                        <span class="inline-flex items-center gap-1 rounded-full bg-black/65 px-2.5 py-0.5 text-[11px] font-bold text-white backdrop-blur-sm tabular-nums">
                                            <span class="text-xs text-[#fbbf24]" data-lucide="star"></span>{{ $anime['score'] }}
                                        </span>
                                    @endif
                                </div>

                                {{-- Bottom editorial split: framed mini poster + title & meta --}}
                                <div class="relative mt-auto flex items-end gap-3 pt-10">
                                    <img src="{{ $anime['coverUrl'] }}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                         class="h-[92px] w-[64px] flex-shrink-0 rounded-lg border border-white/20 object-cover object-top shadow-lg" />
                                    <div class="min-w-0 flex-1">
                                        <h3 class="line-clamp-2 font-display text-[15px] font-extrabold leading-snug text-white">
                                            {{ $anime['title'] }}
                                        </h3>
                                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[10px] font-semibold text-white/80">
                                            <span class="rounded bg-white/15 px-1.5 py-0.5">{{ $anime['format'] }}</span>
                                            @if($anime['year'])
                                                <span>{{ $anime['year'] }}</span>
                                            @endif
                                            @if($anime['episodes'])
                                                <span>&middot; {{ $anime['episodes'] }} EP</span>
                                            @endif
                                        </div>
                                        @if($i === 0 && !empty($anime['description']))
                                            <p class="mt-1.5 line-clamp-2 text-[11px] leading-relaxed text-white/65">{{ $anime['description'] }}</p>
                                        @endif
                                    </div>
                                </div>
                            </a>
                        @endforeach
                    </div>

                    {{-- Tablet & Desktop (sm+): Asymmetric Editorial Podium (#1 monolith left + #2 & #3 stacked split strips right) --}}
                    @if($rank1)
                        <div class="hidden gap-4 sm:grid lg:grid-cols-12">
                            {{-- Rank #1 Feature Monolith --}}
                            <a href="{{ route('anime.show', ['id' => $rank1['id']]) }}"
                               class="group relative flex min-h-[300px] flex-col justify-between overflow-hidden rounded-3xl border border-[#e0d9c8] bg-[#121417] p-6 shadow-sm transition-[border-color,box-shadow] duration-300 hover:border-[#fbbf24]/60 hover:shadow-[0_24px_48px_-22px_rgba(0,0,0,0.65)] lg:col-span-7 lg:min-h-[348px]">
                                <img src="{{ $rank1['bannerUrl'] ?: $rank1['coverUrl'] }}" alt="{{ $rank1['title'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                     class="absolute inset-0 h-full w-full object-cover object-top opacity-80 transition duration-700 group-hover:scale-[1.03]" />
                                <div class="pointer-events-none absolute inset-0 bg-gradient-to-tr from-[#0a0c0e]/95 via-[#0a0c0e]/60 to-[#0a0c0e]/15"></div>

                                {{-- Architectural oversized 01 watermark --}}
                                <span aria-hidden="true"
                                      class="pointer-events-none absolute -right-2 -top-6 select-none font-display text-[156px] font-black leading-none tracking-tighter tabular-nums text-transparent transition-opacity duration-300 group-hover:opacity-90"
                                      style="-webkit-text-stroke: 2px rgba(251, 191, 36, 0.28);">
                                    01
                                </span>

                                <div class="relative flex items-center justify-between gap-2">
                                    <span class="inline-flex h-7 items-center gap-1.5 rounded-full bg-[#fbbf24] px-3 text-xs font-extrabold tracking-wide text-[#172a37] tabular-nums shadow-sm">
                                        NO. 01
                                    </span>
                                    @if($rank1['score'])
                                        <span class="inline-flex items-center gap-1 rounded-full bg-black/65 px-3 py-1 text-xs font-bold text-white backdrop-blur-md tabular-nums">
                                            <span class="text-[13px] text-[#fbbf24]" data-lucide="star"></span>{{ $rank1['score'] }}
                                        </span>
                                    @endif
                                </div>

                                <div class="relative mt-auto flex items-end gap-4 pt-12">
                                    <img src="{{ $rank1['coverUrl'] }}" alt="" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                         class="h-[120px] w-[84px] flex-shrink-0 rounded-xl border border-white/25 object-cover object-top shadow-2xl transition duration-300 group-hover:-translate-y-0.5" />
                                    <div class="min-w-0 flex-1 space-y-2">
                                        <h3 class="line-clamp-2 font-display text-xl font-extrabold leading-tight text-white transition-colors group-hover:text-[#fde68a] lg:text-2xl">
                                            {{ $rank1['title'] }}
                                        </h3>
                                        <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-semibold text-white/85">
                                            <span class="rounded-md bg-white/15 px-2 py-0.5 backdrop-blur-sm">{{ $rank1['format'] }}</span>
                                            @if($rank1['year'])
                                                <span class="rounded-md bg-white/15 px-2 py-0.5 backdrop-blur-sm">{{ $rank1['year'] }}</span>
                                            @endif
                                            @if($rank1['episodes'])
                                                <span class="rounded-md bg-white/15 px-2 py-0.5 backdrop-blur-sm">{{ $rank1['episodes'] }} EP</span>
                                            @endif
                                        </div>
                                        @if(!empty($rank1['description']))
                                            <p class="line-clamp-2 max-w-xl text-xs leading-relaxed text-white/70">{{ $rank1['description'] }}</p>
                                        @endif
                                    </div>
                                </div>
                            </a>

                            {{-- Rank #2 & #3 Twin Editorial Strips --}}
                            <div class="grid gap-4 sm:grid-cols-2 lg:col-span-5 lg:grid-cols-1">
                                @foreach($runnersUp as $idx => $anime)
                                    @php $acc = $podiumAccent[$idx + 1] ?? $podiumAccent[2]; @endphp
                                    <a href="{{ route('anime.show', ['id' => $anime['id']]) }}"
                                       class="group relative flex min-h-[164px] items-center gap-4 overflow-hidden rounded-3xl border border-[#e0d9c8] bg-[#121417] p-4 shadow-sm transition-[border-color,box-shadow] duration-300 hover:border-[#2dd4bf]/50 hover:shadow-[0_20px_40px_-20px_rgba(0,0,0,0.6)]">
                                        <img src="{{ $anime['bannerUrl'] ?: $anime['coverUrl'] }}" alt="" aria-hidden="true" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                             class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center opacity-35 transition duration-700 group-hover:scale-[1.04] group-hover:opacity-45" />
                                        <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-[#0b0d10]/95 via-[#0b0d10]/80 to-[#0b0d10]/55"></div>

                                        {{-- Oversized architectural numeral anchored bottom-right --}}
                                        <span aria-hidden="true"
                                              class="pointer-events-none absolute -bottom-3 right-3 select-none font-display text-[88px] font-black leading-none tracking-tighter tabular-nums text-transparent"
                                              style="-webkit-text-stroke: 1.5px {{ $acc['stroke'] }};">
                                            {{ $acc['num'] }}
                                        </span>

                                        <img src="{{ $anime['coverUrl'] }}" alt="{{ $anime['title'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                             class="relative z-10 h-[124px] w-[84px] flex-shrink-0 rounded-xl border border-white/20 object-cover object-top shadow-lg" />

                                        <div class="relative z-10 flex min-w-0 flex-1 flex-col justify-between self-stretch py-0.5 pr-6">
                                            <div class="flex items-center gap-2">
                                                <span class="inline-flex h-6 items-center rounded-full px-2.5 text-[10px] font-extrabold tracking-wide tabular-nums {{ $acc['tag'] }}">
                                                    NO. {{ $acc['num'] }}
                                                </span>
                                                @if($anime['score'])
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-black/55 px-2 py-0.5 text-[11px] font-bold text-white tabular-nums">
                                                        <span class="text-xs text-[#fbbf24]" data-lucide="star"></span>{{ $anime['score'] }}
                                                    </span>
                                                @endif
                                            </div>

                                            <div class="mt-2">
                                                <h3 class="line-clamp-2 font-display text-base font-extrabold leading-snug text-white transition-colors group-hover:text-[#fde68a]">
                                                    {{ $anime['title'] }}
                                                </h3>
                                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px] font-semibold text-white/75">
                                                    <span class="rounded bg-white/12 px-1.5 py-0.5">{{ $anime['format'] }}</span>
                                                    @if($anime['year'])
                                                        <span>{{ $anime['year'] }}</span>
                                                    @endif
                                                    @if($anime['episodes'])
                                                        <span>&middot; {{ $anime['episodes'] }} EP</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Ranks 4 to 10: cohesive editorial poster shelf --}}
                    @if(count($rest))
                        <div class="mt-4 rounded-2xl border border-[#e0d9c8] bg-white/75 p-3.5 shadow-sm sm:rounded-3xl sm:p-5">
                            <div class="mb-3 flex items-center justify-between">
                                <p class="text-xs font-bold text-[#6f7e75]">Ranks 04 &ndash; {{ str_pad((string) count($top10), 2, '0', STR_PAD_LEFT) }}</p>
                                <span class="text-[11px] font-medium text-[#84948a] lg:hidden">Swipe &rarr;</span>
                            </div>
                            <div class="rail-x no-scrollbar !pb-0">
                                @foreach($rest as $i => $anime)
                                    @php $rankNum = str_pad((string) ($i + 4), 2, '0', STR_PAD_LEFT); @endphp
                                    <a href="{{ route('anime.show', ['id' => $anime['id']]) }}" class="group w-[118px] sm:w-[134px] lg:w-auto lg:flex-1">
                                        <div class="relative aspect-[2/3] overflow-hidden rounded-xl border border-[#dcd2bd] bg-[#eaddc2] shadow-sm transition-[border-color,transform] duration-300 group-hover:-translate-y-0.5 group-hover:border-[#0f766e]/60">
                                            <img src="{{ $anime['coverUrl'] }}" alt="{{ $anime['title'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                                 class="h-full w-full object-cover object-top transition duration-500 group-hover:scale-105" />
                                            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#0b0d10]/90 via-[#0b0d10]/15 to-transparent"></div>
                                            <span class="absolute bottom-1 left-2 font-display text-2xl font-black leading-none tracking-tight text-white drop-shadow-[0_2px_6px_rgba(0,0,0,0.65)] tabular-nums">
                                                {{ $rankNum }}
                                            </span>
                                            @if($anime['score'])
                                                <span class="absolute right-1.5 top-1.5 inline-flex items-center gap-0.5 rounded-full bg-black/70 px-1.5 py-0.5 text-[10px] font-bold text-white tabular-nums">
                                                    <span class="text-[11px] text-[#fbbf24]" data-lucide="star"></span>{{ $anime['score'] }}
                                                </span>
                                            @endif
                                        </div>
                                        <h4 class="mt-2 line-clamp-2 min-h-[2.1rem] text-xs font-bold leading-snug text-[#172a37] transition-colors group-hover:text-[#0f766e]" title="{{ $anime['title'] }}">{{ $anime['title'] }}</h4>
                                        @if($anime['year'] || $anime['episodes'])
                                            <div class="mt-0.5 flex items-center gap-1.5 text-[10px] font-medium text-[#7b8a82] tabular-nums">
                                                @if($anime['year'])<span>{{ $anime['year'] }}</span>@endif
                                                @if($anime['episodes'])<span>&middot; {{ $anime['episodes'] }} EP</span>@endif
                                            </div>
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </section>
            @endif

            {{-- 3.5. WEEKLY AIRING SCHEDULE (poster-first broadcast rail, zero navbar clutter) --}}
            @if(!empty($airingSchedule))
                <section class="section-cv"
                         x-data="{
                            items: @js($airingSchedule),
                            nowSec: Math.floor(Date.now() / 1000),
                            selectedDay: '',
                            savedIds: {},
                            canLeft: false,
                            canRight: false,
                            dayKey(tsSec) {
                                const d = new Date(tsSec * 1000);
                                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
                            },
                            isSaved(id) {
                                return Boolean(this.savedIds[id]);
                            },
                            get days() {
                                const out = [];
                                const base = new Date(this.nowSec * 1000);
                                base.setHours(0, 0, 0, 0);
                                const weekdayFmt = new Intl.DateTimeFormat(undefined, { weekday: 'short' });
                                const counts = {};
                                const hasSaved = {};
                                for (const item of this.items) {
                                    const k = this.dayKey(item.airingAt);
                                    counts[k] = (counts[k] || 0) + 1;
                                    if (this.savedIds[item.id]) hasSaved[k] = true;
                                }
                                for (let offset = 0; offset < 7; offset++) {
                                    const d = new Date(base.getTime() + offset * 86400000);
                                    const k = this.dayKey(Math.floor(d.getTime() / 1000));
                                    out.push({
                                        key: k,
                                        isToday: offset === 0,
                                        label: offset === 0 ? 'Today' : weekdayFmt.format(d),
                                        dateNum: d.getDate(),
                                        count: counts[k] || 0,
                                        hasSaved: Boolean(hasSaved[k]),
                                    });
                                }
                                return out;
                            },
                            get dayItems() {
                                return this.items.filter(item => this.dayKey(item.airingAt) === this.selectedDay);
                            },
                            get activeDayMeta() {
                                return this.days.find(d => d.key === this.selectedDay) || null;
                            },
                            selectDay(key) {
                                this.selectedDay = key;
                                this.$nextTick(() => {
                                    if (this.$refs.rail) {
                                        this.$refs.rail.scrollTo({ left: 0, behavior: 'smooth' });
                                    }
                                    this.syncArrows();
                                });
                            },
                            syncArrows() {
                                const el = this.$refs.rail;
                                if (!el) {
                                    this.canLeft = false;
                                    this.canRight = false;
                                    return;
                                }
                                this.canLeft = el.scrollLeft > 8;
                                this.canRight = el.scrollLeft + el.clientWidth < el.scrollWidth - 8;
                            },
                            scrollRail(dir) {
                                const el = this.$refs.rail;
                                if (!el) return;
                                el.scrollBy({ left: dir * Math.max(300, el.clientWidth * 0.78), behavior: 'smooth' });
                            },
                            formatClock(tsSec) {
                                const d = new Date(tsSec * 1000);
                                return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
                            },
                            relativeStatus(tsSec) {
                                const diff = tsSec - this.nowSec;
                                if (diff <= 0) return 'Aired';
                                const mins = Math.ceil(diff / 60);
                                if (mins < 60) return 'In ' + mins + 'm';
                                const hrs = Math.floor(mins / 60);
                                if (hrs < 24) return 'In ' + hrs + 'h' + (mins % 60 ? ' ' + (mins % 60) + 'm' : '');
                                return 'In ' + Math.floor(hrs / 24) + 'd';
                            },
                            isSoon(tsSec) {
                                const diff = tsSec - this.nowSec;
                                return diff > 0 && diff <= 3600 * 3;
                            },
                            refreshSaved() {
                                try {
                                    const map = {};
                                    const favs = JSON.parse(localStorage.getItem('biblioanime_favs') || '[]');
                                    const hist = JSON.parse(localStorage.getItem('biblioanime_history') || '[]');
                                    if (Array.isArray(favs)) favs.forEach(f => { if (f && f.id) map[String(f.id)] = true; });
                                    if (Array.isArray(hist)) hist.forEach(h => { if (h && h.id) map[String(h.id)] = true; });
                                    this.savedIds = map;
                                } catch (e) {}
                            },
                            init() {
                                this.selectedDay = this.dayKey(this.nowSec);
                                this.refreshSaved();
                                this.$nextTick(() => this.syncArrows());
                            }
                         }"
                         @biblio:library-synced.window="refreshSaved()"
                         @biblio:library-changed.window="refreshSaved()"
                         @resize.window.debounce.150ms="syncArrows()">
                    <div class="mb-4 flex flex-wrap items-end justify-between gap-2.5">
                        <div class="flex items-baseline gap-3">
                            <h2 class="font-display text-xl font-bold tracking-tight text-[#172a37] sm:text-2xl">Airing Schedule</h2>
                            <span class="text-xs font-medium text-[#6f7e75] dark:text-[#9c9a92] tabular-nums"
                                  x-text="dayItems.length + (dayItems.length === 1 ? ' episode' : ' episodes')"></span>
                        </div>
                        <x-section-link :href="route('anime.schedule')">Full timeline</x-section-link>
                    </div>

                    {{-- 7-day compact pill bar --}}
                    <div class="mb-4 flex gap-1.5 overflow-x-auto no-scrollbar snap-x pb-1">
                        <template x-for="day in days" :key="day.key">
                            <button type="button"
                                    @click="selectDay(day.key)"
                                    class="snap-start inline-flex min-h-[38px] flex-shrink-0 items-center gap-1.5 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition active:scale-[0.97]"
                                    :class="selectedDay === day.key
                                        ? 'border-[#0f766e] bg-[#0f766e] text-white'
                                        : 'border-[#e0d9c8] bg-white text-[#4c5b54] hover:border-[#0f766e]/50 hover:text-[#172a37] dark:border-[#2a2a2f] dark:bg-[#161618] dark:text-[#b7b5ae] dark:hover:text-[#f1efe9]'">
                                <span x-text="day.label"></span>
                                <span class="font-mono text-[11px] tabular-nums opacity-75" x-text="day.dateNum"></span>
                                <template x-if="day.hasSaved">
                                    <span class="h-1.5 w-1.5 rounded-full"
                                          :class="selectedDay === day.key ? 'bg-[#fde68a]' : 'bg-[#f97316]'"
                                          title="Includes anime from your list"></span>
                                </template>
                            </button>
                        </template>
                    </div>

                    {{-- Poster-First Broadcast Rail --}}
                    <template x-if="dayItems.length > 0">
                        <div class="group/rail relative">
                            <button type="button" x-show="canLeft" x-cloak @click="scrollRail(-1)" aria-label="Scroll schedule left"
                                    class="hidden md:grid absolute -left-3 top-[42%] z-20 h-10 w-10 -translate-y-1/2 place-items-center rounded-full border border-[#e0d9c8] bg-white/95 text-[#172a37] shadow-md opacity-0 transition hover:border-[#0f766e] hover:text-[#0f766e] group-hover/rail:opacity-100 focus-visible:opacity-100 dark:border-[#2a2a2f] dark:bg-[#161618]/95 dark:text-[#f1efe9]">
                                <span class="text-lg" data-lucide="chevron-left"></span>
                            </button>
                            <button type="button" x-show="canRight" x-cloak @click="scrollRail(1)" aria-label="Scroll schedule right"
                                    class="hidden md:grid absolute -right-3 top-[42%] z-20 h-10 w-10 -translate-y-1/2 place-items-center rounded-full border border-[#e0d9c8] bg-white/95 text-[#172a37] shadow-md opacity-0 transition hover:border-[#0f766e] hover:text-[#0f766e] group-hover/rail:opacity-100 focus-visible:opacity-100 dark:border-[#2a2a2f] dark:bg-[#161618]/95 dark:text-[#f1efe9]">
                                <span class="text-lg" data-lucide="chevron-right"></span>
                            </button>

                            <div x-ref="rail" @scroll.passive="syncArrows()" class="rail-x no-scrollbar !pb-1">
                                <template x-for="item in dayItems.slice(0, 12)" :key="item.id + '-' + item.episode">
                                    <a :href="'/anime/' + item.id"
                                       class="group block w-[144px] sm:w-[162px] flex-shrink-0">
                                        <div class="relative aspect-[2/3] overflow-hidden rounded-2xl border border-[#dcd2bd] bg-[#eaddc2] transition-[border-color,transform] duration-300 group-hover:-translate-y-0.5 group-hover:border-[#0f766e]/65 dark:border-[#2a2a2f] dark:bg-[#1c1c20] dark:group-hover:border-[#2dd4bf]/60">
                                            <img :src="item.coverUrl" :alt="item.title" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                                 class="h-full w-full object-cover object-top transition duration-500 group-hover:scale-105" />
                                            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#0b0d10]/90 via-[#0b0d10]/15 to-[#0b0d10]/35"></div>

                                            {{-- Top-left local air time stamp --}}
                                            <span class="absolute left-2 top-2 inline-flex items-center rounded-md px-2 py-0.5 font-mono text-[11px] font-bold tabular-nums backdrop-blur-md"
                                                  :class="isSoon(item.airingAt)
                                                    ? 'bg-[#ea580c] text-white'
                                                    : (item.airingAt <= nowSec ? 'bg-black/65 text-white/80' : 'bg-black/75 text-white')"
                                                  x-text="formatClock(item.airingAt)"></span>

                                            {{-- Top-right library marker --}}
                                            <template x-if="isSaved(item.id)">
                                                <span class="absolute right-2 top-2 inline-flex items-center rounded-md bg-[#0f766e]/90 px-1.5 py-0.5 text-[9px] font-bold text-white backdrop-blur-sm">
                                                    Saved
                                                </span>
                                            </template>

                                            {{-- Bottom episode + countdown bar --}}
                                            <div class="absolute inset-x-2 bottom-2 flex items-center justify-between gap-1.5">
                                                <span class="inline-flex items-center rounded-md bg-white/15 px-1.5 py-0.5 text-[10px] font-bold text-white backdrop-blur-sm tabular-nums"
                                                      x-text="'Ep ' + item.episode"></span>
                                                <span class="truncate text-[10px] font-semibold tabular-nums"
                                                      :class="isSoon(item.airingAt) ? 'text-[#fdba74]' : (item.airingAt <= nowSec ? 'text-white/70' : 'text-[#5eead4]')"
                                                      x-text="relativeStatus(item.airingAt)"></span>
                                            </div>
                                        </div>

                                        <h3 class="mt-2 line-clamp-2 min-h-[2.25rem] text-[13px] font-semibold leading-snug text-[#172a37] transition-colors group-hover:text-[#0f766e] dark:text-[#f1efe9] dark:group-hover:text-[#2dd4bf]"
                                            x-text="item.title"></h3>
                                        <div class="mt-0.5 flex items-center gap-1.5 text-[11px] font-medium text-[#7b8a82] dark:text-[#8e8c84] tabular-nums">
                                            <span x-text="item.format || 'TV'"></span>
                                            <template x-if="item.score">
                                                <span>&middot; &#9733; <span x-text="item.score"></span></span>
                                            </template>
                                        </div>
                                    </a>
                                </template>

                                {{-- End card to full timeline when a day has more than 12 releases --}}
                                <template x-if="dayItems.length > 12">
                                    <a href="{{ route('anime.schedule') }}"
                                       class="group flex w-[144px] sm:w-[162px] flex-shrink-0 flex-col items-center justify-center rounded-2xl border border-dashed border-[#dcd2bd] bg-white/60 p-4 text-center transition hover:border-[#0f766e] hover:bg-white dark:border-[#2a2a2f] dark:bg-[#161618]/60 dark:hover:border-[#2dd4bf]">
                                        <span class="font-display text-2xl font-bold text-[#0f766e] dark:text-[#2dd4bf] tabular-nums"
                                              x-text="'+' + (dayItems.length - 12)"></span>
                                        <span class="mt-1 text-xs font-semibold text-[#172a37] dark:text-[#f1efe9]">More on timeline</span>
                                        <span class="mt-2 inline-flex items-center gap-1 text-[11px] font-semibold text-[#6f7e75] group-hover:text-[#0f766e] dark:text-[#9c9a92] dark:group-hover:text-[#2dd4bf]">
                                            View all <span class="text-xs" data-lucide="arrow-right"></span>
                                        </span>
                                    </a>
                                </template>
                            </div>
                        </div>
                    </template>

                    <template x-if="dayItems.length === 0">
                        <div class="rounded-2xl border border-dashed border-[#dcd2bd] bg-white/60 px-4 py-8 text-center text-xs font-medium text-[#6f7e75] dark:border-[#2a2a2f] dark:bg-[#161618]/60 dark:text-[#8e8c84]">
                            No scheduled episodes on this day.
                        </div>
                    </template>
                </section>
            @endif

            {{-- 4. HIGHEST RATED: FEATURED + RANKED LIST --}}
            @php
                $topPick = $topRated[0] ?? null;
                $topRest = array_slice($topRated ?? [], 1, 5);
            @endphp
            @if($topPick)
                <section class="section-cv">
                    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-[#84948a]">All-time favourites</p>
                            <h2 class="font-display text-xl font-bold tracking-tight text-[#172a37] sm:text-2xl">Highest rated</h2>
                        </div>
                        <x-section-link :href="route('anime.index', ['category' => 'top'])">View all</x-section-link>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
                        {{-- #1 Spotlight --}}
                        <a href="{{ route('anime.show', ['id' => $topPick['id']]) }}"
                           class="group relative flex min-h-[280px] flex-col justify-between overflow-hidden rounded-2xl border border-[#e0d9c8] bg-[#172a37] p-5 shadow-sm transition duration-300 hover:shadow-[0_22px_48px_-20px_rgba(23,42,55,0.6)] sm:min-h-[340px] sm:rounded-3xl sm:p-7">
                            <img src="{{ $topPick['bannerUrl'] ?: $topPick['coverUrl'] }}" alt="{{ $topPick['title'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                 class="absolute inset-0 h-full w-full object-cover object-top opacity-75 transition duration-700 group-hover:scale-105" />
                            <div class="absolute inset-0 bg-gradient-to-t from-[#0b1a23]/95 via-[#0b1a23]/55 to-[#0b1a23]/15"></div>

                            <div class="relative flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-[#fbbf24] px-3 py-1 text-[11px] font-extrabold uppercase tracking-wide text-[#172a37] shadow-sm">
                                    <span class="text-[15px]" data-lucide="award"></span>
                                    #1 Highest Rated
                                </span>
                                @if($topPick['score'])
                                    <span class="inline-flex items-center gap-1 rounded-full bg-black/65 px-3 py-1 text-sm font-extrabold text-white tabular-nums">
                                        <span class="text-[15px] text-[#fbbf24]" data-lucide="star"></span>{{ number_format((float) $topPick['score'], 1) }}
                                    </span>
                                @endif
                            </div>

                            <div class="relative mt-auto space-y-3 pt-16">
                                <h3 class="font-display text-2xl font-extrabold leading-tight text-white transition-colors group-hover:text-[#fde68a] sm:text-3xl">{{ $topPick['title'] }}</h3>
                                <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-semibold text-white/90">
                                    <span class="rounded-md bg-white/15 px-2.5 py-0.5">{{ $topPick['format'] }}</span>
                                    @if($topPick['year'])
                                        <span class="rounded-md bg-white/15 px-2.5 py-0.5">{{ $topPick['year'] }}</span>
                                    @endif
                                    @if($topPick['episodes'])
                                        <span class="rounded-md bg-white/15 px-2.5 py-0.5">{{ $topPick['episodes'] }} EP</span>
                                    @endif
                                </div>
                                @if(!empty($topPick['description']))
                                    <p class="max-w-lg text-xs leading-relaxed text-white/75 line-clamp-2 sm:text-sm">{{ $topPick['description'] }}</p>
                                @endif
                                <div class="pt-1">
                                    <span class="inline-flex items-center gap-2 rounded-full bg-white px-4 py-2 text-xs font-bold text-[#172a37] shadow-sm transition group-hover:bg-[#f97316] group-hover:text-white dark:bg-white dark:text-[#172a37] dark:group-hover:bg-[#f97316] dark:group-hover:text-white">
                                        <span class="text-[17px]" data-lucide="circle-play"></span>
                                        Watch Now
                                    </span>
                                </div>
                            </div>
                        </a>

                        {{-- Ranks #2 to #6 with poster thumbnails --}}
                        <div class="flex flex-col justify-between overflow-hidden rounded-2xl border border-[#e0d9c8] bg-white p-2 shadow-sm sm:rounded-3xl sm:p-2.5">
                            @foreach($topRest as $i => $anime)
                                <a href="{{ route('anime.show', ['id' => $anime['id']]) }}"
                                   class="group flex items-center gap-3 rounded-xl px-2.5 py-2 transition hover:bg-[#f6f1e8] sm:gap-3.5 sm:px-3">
                                    <span class="flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-lg bg-[#f6f1e8] text-xs font-extrabold text-[#5f6b63] tabular-nums transition group-hover:bg-[#0f766e] group-hover:text-white">
                                        {{ $i + 2 }}
                                    </span>
                                    <img src="{{ $anime['coverUrl'] }}" alt="{{ $anime['title'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                         class="h-14 w-10 flex-shrink-0 rounded-lg border border-[#dcd2bd] object-cover object-top shadow-sm" />
                                    <div class="min-w-0 flex-1">
                                        <h3 class="truncate text-sm font-bold text-[#172a37] transition-colors group-hover:text-[#0f766e]">{{ $anime['title'] }}</h3>
                                        <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] font-medium text-[#7b8a82]">
                                            <span class="rounded bg-[#f6f1e8] px-1.5 py-0.5 text-[10px] font-semibold text-[#5f6b63]">{{ $anime['format'] }}</span>
                                            @if($anime['year'])<span>{{ $anime['year'] }}</span>@endif
                                            @if($anime['episodes'])<span>{{ $anime['episodes'] }} EP</span>@endif
                                        </div>
                                    </div>
                                    @if($anime['score'])
                                        <span class="inline-flex flex-shrink-0 items-center gap-1 rounded-full bg-[#fef3c7] px-2.5 py-1 text-xs font-bold text-[#92400e] tabular-nums">
                                            <span class="text-[13px] text-[#f59e0b]" data-lucide="star"></span>{{ number_format((float) $anime['score'], 1) }}
                                        </span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            {{-- 6. COMING SOON — EDITORIAL PREMIERE SLATE --}}
            @php
                $premiereLead = $upcoming[0] ?? null;
                $premiereSlate = array_slice($upcoming ?? [], 1, 5);
                $premiereMore = array_slice($upcoming ?? [], 6, 4);

                $formatRelease = function (array $item): string {
                    $nextAt = $item['nextAiringAt'] ?? null;
                    if ($nextAt && $nextAt > time()) {
                        $diff = $nextAt - time();
                        $days = (int) floor($diff / 86400);
                        if ($days <= 60) {
                            $hours = (int) floor(($diff % 86400) / 3600);
                            return $days > 0 ? "In {$days}d" : "In {$hours}h";
                        }
                    }
                    if (!empty($item['startDate'])) return $item['startDate'];
                    if (!empty($item['season'])) return $item['season'];
                    if (!empty($item['year'])) return (string) $item['year'];
                    return 'TBA';
                };
            @endphp
            @if($premiereLead)
                @php
                    $leadRelease = $formatRelease($premiereLead);
                    $leadFav = [
                        'id' => $premiereLead['id'],
                        'title' => $premiereLead['title'],
                        'coverUrl' => $premiereLead['coverUrl'] ?? '',
                        'status' => $premiereLead['status'] ?? 'Coming Soon',
                        'format' => $premiereLead['format'] ?? 'TV',
                    ];
                @endphp
                <section class="section-cv">
                    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                        <div>
                            <p class="font-mono text-[10px] uppercase tracking-[0.18em] text-[#84948a]">Upcoming slate</p>
                            <h2 class="font-display text-xl font-bold tracking-tight text-[#172a37] sm:text-2xl">Coming Soon</h2>
                            <p class="mt-1 text-xs text-[#6f7e75]">Most anticipated premieres — save titles to your watchlist before they air</p>
                        </div>
                        <x-section-link :href="route('anime.index', ['category' => 'upcoming'])">All premieres</x-section-link>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)]">
                        {{-- Left: Featured Premiere Spotlight --}}
                        <div class="group relative flex min-h-[340px] flex-col justify-between overflow-hidden rounded-3xl border border-[#e0d9c8] bg-[#13232e] p-5 shadow-sm transition duration-300 hover:shadow-[0_24px_50px_-20px_rgba(23,42,55,0.65)] sm:min-h-[410px] sm:p-7">
                            <img src="{{ $premiereLead['bannerUrl'] ?: $premiereLead['coverUrl'] }}" alt="{{ $premiereLead['title'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                 class="absolute inset-0 h-full w-full object-cover object-top opacity-75 transition duration-700 group-hover:scale-105" />
                            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#08131a] via-[#08131a]/55 to-[#08131a]/20"></div>
                            <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-[#08131a]/80 via-transparent to-transparent"></div>

                            {{-- Top pills --}}
                            <div class="relative flex flex-wrap items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-[#0f766e] px-3 py-1 text-[11px] font-bold text-white shadow-sm">
                                    <span class="text-[14px]" data-lucide="calendar"></span>
                                    {{ $leadRelease }}
                                </span>
                                <div class="flex items-center gap-1.5">
                                    @if(!empty($premiereLead['format']))
                                        <span class="rounded-full bg-black/60 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wide text-white/90 backdrop-blur-sm">{{ $premiereLead['format'] }}</span>
                                    @endif
                                    @if(!empty($premiereLead['episodes']))
                                        <span class="rounded-full bg-black/60 px-2.5 py-1 text-[10px] font-bold text-white/90 backdrop-blur-sm tabular-nums">{{ $premiereLead['episodes'] }} EP</span>
                                    @endif
                                </div>
                            </div>

                            {{-- Bottom editorial info & actions --}}
                            <div class="relative mt-auto space-y-3 pt-16">
                                <a href="{{ route('anime.show', ['id' => $premiereLead['id']]) }}" class="block">
                                    <h3 class="font-display text-2xl font-extrabold leading-tight text-white transition-colors group-hover:text-[#fde68a] sm:text-3xl">
                                        {{ $premiereLead['title'] }}
                                    </h3>
                                </a>

                                @if(!empty($premiereLead['genres']))
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach(array_slice($premiereLead['genres'], 0, 4) as $genre)
                                            <span class="rounded-md bg-white/15 px-2.5 py-0.5 text-[11px] font-semibold text-white/90 backdrop-blur-sm">{{ $genre }}</span>
                                        @endforeach
                                    </div>
                                @endif

                                @if(!empty($premiereLead['description']) && $premiereLead['description'] !== 'No synopsis available.')
                                    <p class="max-w-xl text-xs leading-relaxed text-white/75 line-clamp-2 sm:text-sm">{{ $premiereLead['description'] }}</p>
                                @endif

                                <div class="flex flex-wrap items-center gap-2.5 pt-1">
                                    <button type="button"
                                            @click.prevent="toggleAnimeFav(@js($leadFav))"
                                            :aria-pressed="isAnimeFav(@js($premiereLead['id'])) ? 'true' : 'false'"
                                            class="inline-flex items-center gap-2 rounded-full px-4 py-2 text-xs font-bold shadow-sm transition"
                                            :class="isAnimeFav(@js($premiereLead['id']))
                                                ? 'bg-[#0f766e] text-white hover:bg-[#115e59] dark:bg-[#0f766e] dark:text-white dark:hover:bg-[#115e59]'
                                                : 'bg-white text-[#172a37] hover:bg-[#f97316] hover:text-white dark:bg-white dark:text-[#172a37] dark:hover:bg-[#f97316] dark:hover:text-white'">
                                        <span class="text-[15px]" x-show="isAnimeFav(@js($premiereLead['id']))" x-cloak data-lucide="bookmark-check"></span>
                                        <span class="text-[15px]" x-show="!isAnimeFav(@js($premiereLead['id']))" data-lucide="bookmark"></span>
                                        <span x-text="isAnimeFav(@js($premiereLead['id'])) ? 'Saved to Watchlist' : 'Save to Watchlist'"></span>
                                    </button>
                                    <a href="{{ route('anime.show', ['id' => $premiereLead['id']]) }}"
                                       class="inline-flex items-center gap-1.5 rounded-full border border-white/30 bg-white/10 px-4 py-2 text-xs font-semibold text-white backdrop-blur-sm transition hover:bg-white/20">
                                        Details
                                        <span class="text-[14px]" data-lucide="arrow-right"></span>
                                    </a>
                                </div>
                            </div>
                        </div>

                        {{-- Right: Upcoming Release Calendar List --}}
                        <div class="flex flex-col overflow-hidden rounded-3xl border border-[#e0d9c8] bg-white shadow-sm">
                            <div class="flex items-center justify-between border-b border-[#efe8da] px-4 py-3 sm:px-5">
                                <span class="font-mono text-[10px] font-bold uppercase tracking-[0.16em] text-[#84948a]">Release program</span>
                                <span class="text-[11px] font-semibold text-[#6f7e75]">{{ count($upcoming) }} upcoming</span>
                            </div>

                            <div class="flex flex-1 flex-col divide-y divide-[#efe8da] px-2 py-1 sm:px-3">
                                @foreach($premiereSlate as $anime)
                                    @php
                                        $relDate = $formatRelease($anime);
                                        $rowFav = [
                                            'id' => $anime['id'],
                                            'title' => $anime['title'],
                                            'coverUrl' => $anime['coverUrl'] ?? '',
                                            'status' => $anime['status'] ?? 'Coming Soon',
                                            'format' => $anime['format'] ?? 'TV',
                                        ];
                                    @endphp
                                    <div class="group flex items-center gap-3 rounded-xl px-2 py-2.5 transition hover:bg-[#f6f1e8]/80">
                                        <a href="{{ route('anime.show', ['id' => $anime['id']]) }}" class="relative h-16 w-11 flex-shrink-0 overflow-hidden rounded-lg border border-[#dcd2bd] bg-[#eaddc2] shadow-sm">
                                            <img src="{{ $anime['coverUrl'] }}" alt="{{ $anime['title'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                                 class="h-full w-full object-cover object-top transition duration-300 group-hover:scale-105" />
                                        </a>
                                        <a href="{{ route('anime.show', ['id' => $anime['id']]) }}" class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="inline-flex items-center gap-1 rounded-md bg-[#0f766e]/10 px-1.5 py-0.5 font-mono text-[10px] font-bold text-[#0f766e]">
                                                    <span class="text-[11px]" data-lucide="calendar"></span>{{ $relDate }}
                                                </span>
                                                @if(!empty($anime['format']))
                                                    <span class="rounded bg-[#f6f1e8] px-1.5 py-0.5 text-[10px] font-semibold text-[#5f6b63]">{{ $anime['format'] }}</span>
                                                @endif
                                            </div>
                                            <h3 class="mt-1 truncate text-sm font-bold text-[#172a37] transition-colors group-hover:text-[#0f766e]" title="{{ $anime['title'] }}">
                                                {{ $anime['title'] }}
                                            </h3>
                                            @if(!empty($anime['genres']))
                                                <p class="mt-0.5 truncate text-[11px] font-medium text-[#7b8a82]">
                                                    {{ implode(' · ', array_slice($anime['genres'], 0, 3)) }}
                                                </p>
                                            @endif
                                        </a>
                                        <button type="button"
                                                @click.prevent.stop="toggleAnimeFav(@js($rowFav))"
                                                :aria-pressed="isAnimeFav(@js($anime['id'])) ? 'true' : 'false'"
                                                :title="isAnimeFav(@js($anime['id'])) ? 'Saved to watchlist' : 'Save to watchlist'"
                                                class="grid h-8 w-8 flex-shrink-0 place-items-center rounded-full border transition"
                                                :class="isAnimeFav(@js($anime['id']))
                                                    ? 'border-[#0f766e] bg-[#0f766e] text-white hover:border-[#115e59] hover:bg-[#115e59]'
                                                    : 'border-[#dcd2bd] bg-[#fbf9f4] text-[#5f6b63] hover:border-[#0f766e] hover:text-[#0f766e]'">
                                            <span class="text-[15px]" x-show="isAnimeFav(@js($anime['id']))" x-cloak data-lucide="bookmark-check"></span>
                                            <span class="text-[15px]" x-show="!isAnimeFav(@js($anime['id']))" data-lucide="bookmark"></span>
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    {{-- Additional upcoming titles strip --}}
                    @if(count($premiereMore))
                        <div class="mt-4 grid grid-cols-2 gap-3.5 sm:grid-cols-4">
                            @foreach($premiereMore as $anime)
                                @php $relDate = $formatRelease($anime); @endphp
                                <a href="{{ route('anime.show', ['id' => $anime['id']]) }}"
                                   class="group relative flex min-h-[148px] flex-col justify-between overflow-hidden rounded-2xl border border-[#e0d9c8] bg-[#13232e] p-3.5 shadow-sm transition duration-300 hover:-translate-y-0.5 hover:border-[#0f766e]/60 hover:shadow-lg">
                                    <img src="{{ $anime['bannerUrl'] ?: $anime['coverUrl'] }}" alt="{{ $anime['title'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                         class="absolute inset-0 h-full w-full object-cover object-top opacity-70 transition duration-500 group-hover:scale-105" />
                                    <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#08131a]/95 via-[#08131a]/45 to-[#08131a]/15"></div>
                                    <div class="relative flex items-center justify-between gap-1.5">
                                        <span class="inline-flex items-center gap-1 rounded-full bg-black/65 px-2 py-0.5 font-mono text-[10px] font-semibold text-[#2dd4bf] backdrop-blur-sm">
                                            {{ $relDate }}
                                        </span>
                                        @if(!empty($anime['format']))
                                            <span class="rounded-full bg-black/55 px-2 py-0.5 text-[9px] font-bold uppercase text-white/85">{{ $anime['format'] }}</span>
                                        @endif
                                    </div>
                                    <h3 class="relative mt-auto line-clamp-2 pt-8 text-xs font-bold leading-snug text-white transition-colors group-hover:text-[#fde68a] sm:text-[13px]">
                                        {{ $anime['title'] }}
                                    </h3>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </section>
            @endif

        </div>
    @else
        {{-- ===== BROWSE / SEARCH / CATEGORY — EDITORIAL CATALOG HUB ===== --}}
        @php
            $catLabels = [
                'popular' => 'Popular',
                'trending' => 'Trending',
                'top' => 'Highest Rated',
                'ongoing' => 'Ongoing',
                'completed' => 'Finished',
                'upcoming' => 'Coming Soon',
            ];
            $catMeta = [
                'popular' => ['title' => 'Popular Anime', 'desc' => 'Most watched series and films across the catalog'],
                'trending' => ['title' => 'Trending Now', 'desc' => 'Titles climbing the charts this week'],
                'season' => ['title' => ucfirst(strtolower($seasonInfo['season'])) . ' ' . $seasonInfo['year'] . ' Lineup', 'desc' => 'New episodes broadcasting this season'],
                'top' => ['title' => 'Highest Rated', 'desc' => 'All-time audience favorites ranked by score'],
                'ongoing' => ['title' => 'Currently Airing', 'desc' => 'Active series with fresh weekly episodes'],
                'completed' => ['title' => 'Finished Series', 'desc' => 'Complete stories ready to binge from episode one'],
                'upcoming' => ['title' => 'Upcoming Premieres', 'desc' => 'Announced titles arriving in upcoming seasons'],
            ];
            $activeMeta = $catMeta[$currentCategory] ?? ['title' => 'Anime Catalog', 'desc' => 'Browse series, films, and seasonal releases'];
            $stageHeroImg = $animes[0]['bannerUrl'] ?? $animes[0]['coverUrl'] ?? null;
            $isUpcomingBrowse = $currentCategory === 'upcoming' && $search === '';
            $showAiringBadges = in_array($currentCategory, ['season', 'ongoing'], true) && $search === '';
        @endphp

        <div class="mx-auto w-full max-w-[1440px] px-4 sm:px-6 lg:px-7 space-y-6"
             x-data="{
                 viewMode: (() => {
                     try { return localStorage.getItem('biblioanime_catalog_view') === 'list' ? 'list' : 'grid'; }
                     catch { return 'grid'; }
                 })(),
                 setView(m) {
                     this.viewMode = m;
                     try { localStorage.setItem('biblioanime_catalog_view', m); } catch {}
                 }
             }">

            {{-- Atmospheric Category Stage Header --}}
            <div class="relative overflow-hidden rounded-3xl border border-[#e0d9c8] bg-[#13232e] px-5 py-6 shadow-sm sm:px-7 sm:py-8">
                @if($stageHeroImg)
                    <img src="{{ $stageHeroImg }}" alt="" aria-hidden="true" loading="eager" referrerpolicy="no-referrer"
                         class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center opacity-30 blur-[2px] scale-105" />
                @endif
                <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-[#0a161f]/95 via-[#13232e]/85 to-[#13232e]/70"></div>

                <div class="relative flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-[#0f766e] px-2.5 py-0.5 font-mono text-[10px] font-bold uppercase tracking-[0.14em] text-white">
                                {{ $search !== '' ? 'Search' : ($catLabels[$currentCategory] ?? 'Catalog') }}
                            </span>
                            @if($currentGenre)
                                <span class="inline-flex items-center gap-1 rounded-full bg-white/15 px-2.5 py-0.5 text-[11px] font-semibold text-white/90">
                                    <span class="text-xs text-[#2dd4bf]" data-lucide="tag"></span>{{ $currentGenre }}
                                </span>
                            @endif
                            <span class="font-mono text-[11px] font-semibold text-white/65 tabular-nums">
                                {{ number_format($total) }} titles
                            </span>
                        </div>

                        <h1 class="font-display text-2xl font-extrabold tracking-tight text-white sm:text-3xl">
                            @if($search !== '')
                                Results for &ldquo;{{ $search }}&rdquo;
                            @else
                                {{ $activeMeta['title'] }}
                            @endif
                        </h1>
                        <p class="max-w-xl text-xs text-white/75 sm:text-sm">
                            @if($search !== '')
                                Showing matching anime across all formats and seasons
                            @else
                                {{ $activeMeta['desc'] }}
                            @endif
                        </p>
                    </div>

                    {{-- Inline Catalog Search --}}
                    <form action="{{ route('anime.index') }}" method="GET" class="w-full lg:w-80">
                        @if($currentGenre)
                            <input type="hidden" name="genre" value="{{ $currentGenre }}">
                        @endif
                        <div class="relative">
                            <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-base text-white/55" data-lucide="search"></span>
                            <input type="text" name="q" value="{{ $search }}" placeholder="Search anime titles..."
                                   class="w-full rounded-full border border-white/20 bg-white/10 py-2.5 pl-10 pr-10 text-xs font-medium text-white placeholder-white/55 backdrop-blur-md transition focus:border-[#2dd4bf] focus:bg-white/15 focus:outline-none sm:text-sm" />
                            @if($search !== '')
                                <a href="{{ route('anime.index', array_filter(['category' => $currentCategory, 'genre' => $currentGenre])) }}"
                                   aria-label="Clear search"
                                   class="absolute right-3 top-1/2 -translate-y-1/2 rounded-full p-1 text-white/70 transition hover:bg-white/15 hover:text-white">
                                    <span class="text-sm" data-lucide="x"></span>
                                </a>
                            @endif
                        </div>
                    </form>
                </div>
            </div>

            @php
                $catLabels = ['popular' => 'Popular', 'trending' => 'Trending', 'top' => 'Highest Rated', 'ongoing' => 'Ongoing', 'completed' => 'Finished', 'upcoming' => 'Coming Soon'];
                $formatLabels = ['TV' => 'Series (TV)', 'MOVIE' => 'Movie', 'OVA' => 'OVA', 'ONA' => 'ONA', 'SPECIAL' => 'Special'];
                $sortLabels = ['year_desc' => 'Year: Newest', 'year_asc' => 'Year: Oldest', 'score_desc' => 'Highest Rated', 'popularity_desc' => 'Most Popular'];
                $activeFormat = $currentFormat ?? '';
                $activeSort = $currentSort ?? '';
            @endphp
            {{-- Unified Filter & View Toolbar --}}
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-[#e0d9c8] bg-white/90 p-2.5 shadow-sm sm:px-3.5">
                {{-- Category chips --}}
                <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar py-0.5 max-w-full sm:flex-wrap" role="tablist" aria-label="Anime categories">
                    @foreach($catLabels as $key => $label)
                        <a href="{{ route('anime.index', array_merge(request()->except(['category', 'page', 'q']), ['category' => $key])) }}"
                           role="tab"
                           @if($currentCategory === $key && $search === '') aria-selected="true" @endif
                           class="inline-flex h-8 items-center rounded-full px-3.5 text-xs font-bold transition flex-shrink-0 {{ $currentCategory === $key && $search === '' ? 'bg-[#0f766e] text-white shadow-sm' : 'border border-transparent bg-[#f6f1e8]/80 text-[#4c5b54] hover:border-[#0f766e]/35 hover:text-[#0f766e]' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>

                {{-- Right controls: Genre + Type + Sort + Reset + View Switcher --}}
                <div class="flex flex-wrap items-center gap-2">
                    {{-- Genre dropdown --}}
                    <div class="relative" x-data="{ open: false }" @keydown.escape="open = false">
                        <button type="button" @click="open = !open"
                                class="inline-flex h-8 items-center gap-1.5 rounded-full border border-[#dcd2bd] bg-[#fbf9f4] px-3.5 text-xs font-bold text-[#172a37] transition hover:border-[#0f766e]/50 hover:bg-white">
                            <span class="text-sm text-[#0f766e]" data-lucide="tag"></span>
                            <span>{{ $currentGenre ?: 'All Genres' }}</span>
                            <span class="text-sm transition-transform duration-200" data-lucide="chevron-down" :class="open ? 'rotate-180' : ''"></span>
                        </button>
                        <div x-show="open" x-cloak @click.outside="open = false"
                             class="absolute left-0 sm:left-auto sm:right-0 z-30 mt-2 w-56 max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl border border-[#e0d9c8] bg-white p-1.5 shadow-[0_20px_45px_-18px_rgba(23,42,55,0.45)]">
                            <div class="custom-scroll max-h-72 overflow-y-auto">
                                <a href="{{ route('anime.index', request()->except(['genre', 'page'])) }}"
                                   class="flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold transition {{ !$currentGenre ? 'bg-[#0f766e] text-white' : 'text-[#4c5b54] hover:bg-[#f6f1e8]' }}">
                                    All Genres
                                    @if(!$currentGenre)<span class="text-sm" data-lucide="check"></span>@endif
                                </a>
                                @foreach($genres as $genre)
                                    <a href="{{ route('anime.index', array_merge(request()->except(['page']), ['genre' => $genre])) }}"
                                       class="flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold transition {{ $currentGenre === $genre ? 'bg-[#0f766e] text-white' : 'text-[#4c5b54] hover:bg-[#f6f1e8]' }}">
                                        {{ $genre }}
                                        @if($currentGenre === $genre)<span class="text-sm" data-lucide="check"></span>@endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    {{-- Format dropdown (Series/TV, Movie, OVA, ONA, Special) --}}
                    <div class="relative" x-data="{ open: false }" @keydown.escape="open = false">
                        <button type="button" @click="open = !open"
                                class="inline-flex h-8 items-center gap-1.5 rounded-full border border-[#dcd2bd] bg-[#fbf9f4] px-3.5 text-xs font-bold text-[#172a37] transition hover:border-[#0f766e]/50 hover:bg-white">
                            <span class="text-sm text-[#0f766e]" data-lucide="tv"></span>
                            <span>{{ $formatLabels[$activeFormat] ?? 'All Types' }}</span>
                            <span class="text-sm transition-transform duration-200" data-lucide="chevron-down" :class="open ? 'rotate-180' : ''"></span>
                        </button>
                        <div x-show="open" x-cloak @click.outside="open = false"
                             class="absolute left-0 sm:left-auto sm:right-0 z-30 mt-2 w-48 max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl border border-[#e0d9c8] bg-white p-1.5 shadow-[0_20px_45px_-18px_rgba(23,42,55,0.45)]">
                            <a href="{{ route('anime.index', request()->except(['format', 'page'])) }}"
                               class="flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold transition {{ !$activeFormat ? 'bg-[#0f766e] text-white' : 'text-[#4c5b54] hover:bg-[#f6f1e8]' }}">
                                All Types
                                @if(!$activeFormat)<span class="text-sm" data-lucide="check"></span>@endif
                            </a>
                            @foreach($formatLabels as $fKey => $fLabel)
                                <a href="{{ route('anime.index', array_merge(request()->except(['page']), ['format' => $fKey])) }}"
                                   class="flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold transition {{ $activeFormat === $fKey ? 'bg-[#0f766e] text-white' : 'text-[#4c5b54] hover:bg-[#f6f1e8]' }}">
                                    {{ $fLabel }}
                                    @if($activeFormat === $fKey)<span class="text-sm" data-lucide="check"></span>@endif
                                </a>
                            @endforeach
                        </div>
                    </div>

                    {{-- Sort / Year order dropdown --}}
                    <div class="relative" x-data="{ open: false }" @keydown.escape="open = false">
                        <button type="button" @click="open = !open"
                                class="inline-flex h-8 items-center gap-1.5 rounded-full border border-[#dcd2bd] bg-[#fbf9f4] px-3.5 text-xs font-bold text-[#172a37] transition hover:border-[#0f766e]/50 hover:bg-white">
                            <span class="text-sm text-[#0f766e]" data-lucide="arrow-up-down"></span>
                            <span>{{ $sortLabels[$activeSort] ?? ($search !== '' ? 'Relevance' : 'Default') }}</span>
                            <span class="text-sm transition-transform duration-200" data-lucide="chevron-down" :class="open ? 'rotate-180' : ''"></span>
                        </button>
                        <div x-show="open" x-cloak @click.outside="open = false"
                             class="absolute left-0 sm:left-auto sm:right-0 z-30 mt-2 w-48 max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl border border-[#e0d9c8] bg-white p-1.5 shadow-[0_20px_45px_-18px_rgba(23,42,55,0.45)]">
                            <a href="{{ route('anime.index', request()->except(['sort', 'page'])) }}"
                               class="flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold transition {{ !$activeSort ? 'bg-[#0f766e] text-white' : 'text-[#4c5b54] hover:bg-[#f6f1e8]' }}">
                                {{ $search !== '' ? 'Relevance' : 'Default' }}
                                @if(!$activeSort)<span class="text-sm" data-lucide="check"></span>@endif
                            </a>
                            @foreach($sortLabels as $sKey => $sLabel)
                                <a href="{{ route('anime.index', array_merge(request()->except(['page']), ['sort' => $sKey])) }}"
                                   class="flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold transition {{ $activeSort === $sKey ? 'bg-[#0f766e] text-white' : 'text-[#4c5b54] hover:bg-[#f6f1e8]' }}">
                                    {{ $sLabel }}
                                    @if($activeSort === $sKey)<span class="text-sm" data-lucide="check"></span>@endif
                                </a>
                            @endforeach
                        </div>
                    </div>

                    @if($currentGenre || $activeFormat || $activeSort || $search !== '')
                        <a href="{{ route('anime.index', ['category' => $currentCategory]) }}"
                           class="inline-flex h-8 items-center gap-1 rounded-full border border-[#dcd2bd] px-3 text-xs font-semibold text-[#6f7e75] transition hover:border-[#f97316]/50 hover:text-[#f97316]">
                            <span class="text-xs" data-lucide="x"></span>
                            Reset
                        </a>
                    @endif

                    {{-- Grid / Detailed List switcher --}}
                    <div class="inline-flex items-center rounded-full border border-[#dcd2bd] bg-[#fbf9f4] p-0.5" role="group" aria-label="Layout view">
                        <button type="button" @click="setView('grid')" :aria-pressed="viewMode === 'grid'"
                                title="Grid view"
                                class="inline-flex h-7 w-8 items-center justify-center rounded-full transition"
                                :class="viewMode === 'grid' ? 'bg-[#0f766e] text-white shadow-sm' : 'text-[#6f7e75] hover:text-[#172a37]'">
                            <span class="text-[15px]" data-lucide="layout-grid"></span>
                        </button>
                        <button type="button" @click="setView('list')" :aria-pressed="viewMode === 'list'"
                                title="Detailed list view"
                                class="inline-flex h-7 w-8 items-center justify-center rounded-full transition"
                                :class="viewMode === 'list' ? 'bg-[#0f766e] text-white shadow-sm' : 'text-[#6f7e75] hover:text-[#172a37]'">
                            <span class="text-[15px]" data-lucide="list"></span>
                        </button>
                    </div>
                </div>
            </div>

            @if(empty($animes))
                <div class="rounded-3xl border border-[#dcd2bd] bg-white/80 py-16 text-center shadow-sm">
                    <span class="text-4xl text-[#c1cbbb]" data-lucide="search-x"></span>
                    <p class="mt-2.5 font-display text-base font-bold text-[#172a37]">No matching anime found</p>
                    <p class="mt-1 text-xs text-[#6f7e75]">Try another keyword, switch category, or clear the active genre filter.</p>
                    <div class="mt-4">
                        <a href="{{ route('anime.index', ['category' => 'popular']) }}"
                           class="inline-flex items-center gap-1.5 rounded-full bg-[#0f766e] px-4 py-2 text-xs font-bold text-white transition hover:bg-[#115e59]">
                            Browse Popular Anime
                        </a>
                    </div>
                </div>
            @else
                {{-- GRID VIEW --}}
                <div x-show="viewMode === 'grid'">
                    @if($isUpcomingBrowse)
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach($animes as $anime)
                                @include('anime.partials.card-premiere', ['anime' => $anime])
                            @endforeach
                        </div>
                    @else
                        <div class="grid grid-cols-3 gap-2 sm:grid-cols-4 sm:gap-4 lg:grid-cols-6 lg:gap-5">
                            @foreach($animes as $anime)
                                @include('anime.partials.card-poster', ['anime' => $anime, 'showCountdown' => $showAiringBadges])
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- DETAILED LIST VIEW --}}
                <div x-show="viewMode === 'list'" x-cloak class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    @foreach($animes as $anime)
                        @php
                            $listFav = [
                                'id' => $anime['id'],
                                'title' => $anime['title'],
                                'coverUrl' => $anime['coverUrl'] ?? '',
                                'status' => $anime['status'] ?? 'Ongoing',
                                'format' => $anime['format'] ?? 'TV',
                            ];
                        @endphp
                        <article class="card-cv group flex gap-4 rounded-2xl border border-[#e0d9c8] bg-white p-3.5 shadow-sm transition hover:border-[#0f766e]/50 hover:shadow-md">
                            <a href="{{ route('anime.show', ['id' => $anime['id']]) }}"
                               class="relative h-36 w-24 flex-shrink-0 overflow-hidden rounded-xl border border-[#dcd2bd] bg-[#eaddc2] shadow-sm">
                                <img src="{{ $anime['coverUrl'] }}" alt="{{ $anime['title'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                     class="h-full w-full object-cover object-top transition duration-500 group-hover:scale-105" />
                                @if($anime['score'])
                                    <span class="absolute right-1.5 top-1.5 inline-flex items-center gap-0.5 rounded-full bg-black/75 px-1.5 py-0.5 font-mono text-[10px] font-bold text-white tabular-nums">
                                        <span class="text-[10px] text-[#fbbf24]" data-lucide="star"></span>{{ $anime['score'] }}
                                    </span>
                                @endif
                            </a>

                            <div class="flex min-w-0 flex-1 flex-col justify-between gap-2">
                                <div>
                                    <div class="flex items-start justify-between gap-2">
                                        <a href="{{ route('anime.show', ['id' => $anime['id']]) }}"
                                           class="line-clamp-1 font-display text-sm font-bold text-[#172a37] transition-colors group-hover:text-[#0f766e] sm:text-base"
                                           title="{{ $anime['title'] }}">
                                            {{ $anime['title'] }}
                                        </a>
                                        <button type="button"
                                                @click.prevent.stop="toggleAnimeFav(@js($listFav))"
                                                :aria-pressed="isAnimeFav(@js($anime['id'])) ? 'true' : 'false'"
                                                :title="isAnimeFav(@js($anime['id'])) ? 'Saved to watchlist' : 'Save to watchlist'"
                                                class="grid h-7 w-7 flex-shrink-0 place-items-center rounded-full border transition"
                                                :class="isAnimeFav(@js($anime['id']))
                                                    ? 'border-[#0f766e] bg-[#0f766e] text-white hover:border-[#115e59] hover:bg-[#115e59]'
                                                    : 'border-[#dcd2bd] bg-[#fbf9f4] text-[#5f6b63] hover:border-[#0f766e] hover:text-[#0f766e]'">
                                            <span class="text-[14px]" x-show="isAnimeFav(@js($anime['id']))" x-cloak data-lucide="bookmark-check"></span>
                                            <span class="text-[14px]" x-show="!isAnimeFav(@js($anime['id']))" data-lucide="bookmark"></span>
                                        </button>
                                    </div>

                                    <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[11px] font-semibold text-[#6f7e75]">
                                        @if(!empty($anime['format']))
                                            <span class="rounded bg-[#f6f1e8] px-1.5 py-0.5 text-[10px] font-bold text-[#172a37]">{{ $anime['format'] }}</span>
                                        @endif
                                        @if(!empty($anime['status']))
                                            <span class="rounded bg-[#0f766e]/10 px-1.5 py-0.5 text-[10px] font-bold text-[#0f766e]">{{ $anime['status'] }}</span>
                                        @endif
                                        @if(!empty($anime['year']))
                                            <span>{{ $anime['year'] }}</span>
                                        @endif
                                        @if(!empty($anime['episodes']))
                                            <span>&middot; {{ $anime['episodes'] }} EP</span>
                                        @endif
                                    </div>

                                    @if(!empty($anime['description']) && $anime['description'] !== 'No synopsis available.')
                                        <p class="mt-2 line-clamp-2 text-xs leading-relaxed text-[#5f6b63]">{{ $anime['description'] }}</p>
                                    @endif
                                </div>

                                @if(!empty($anime['genres']))
                                    <div class="flex flex-wrap gap-1">
                                        @foreach(array_slice($anime['genres'], 0, 4) as $genre)
                                            <span class="rounded-full bg-[#f6f1e8] px-2 py-0.5 text-[10px] font-semibold text-[#5f6b63]">{{ $genre }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>

                @include('partials.pagination', ['page' => $page, 'totalPages' => $totalPages, 'routeName' => 'anime.index'])
            @endif
        </div>
    @endif
</x-manga-layout>
