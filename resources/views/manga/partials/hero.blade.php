{{--
    Manga home hero.
    Full-bleed edge-to-edge layout matching anime home.
--}}
@php
    if (!isset($heroSlides) || !is_array($heroSlides)) {
        $heroSlides = [];
        if ($search === '') {
            $seenHero = [];
            foreach ($mangas as $item) {
                $key = strtolower(preg_replace('/[^a-z0-9]/', '', $item['title'] ?? ''));
                if ($key === '' || isset($seenHero[$key])) {
                    continue;
                }
                $seenHero[$key] = true;
                $heroSlides[] = $item;
                if (count($heroSlides) === 6) {
                    break;
                }
            }
        }
    }
@endphp

@if(count($heroSlides))
    <section x-data="{
            active: 0,
            total: {{ count($heroSlides) }},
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

        @foreach($heroSlides as $i => $slide)
            @php
                $desktopArt = $slide['heroUrl'] ?? ($slide['bannerUrl'] ?? null);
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
                                <img src="{{ $hasLandscape ? $desktopArt : $mobileArt }}" alt="{{ $slide['title'] }}"
                                     @if($i === 0) fetchpriority="high" @endif
                                     decoding="async" referrerpolicy="no-referrer"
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
                            @if(!empty($slide['year']))
                                <span class="flex-shrink-0 rounded-full bg-white/20 px-2 py-0.5 sm:px-2.5 backdrop-blur-md">{{ $slide['year'] }}</span>
                            @endif
                            <span class="hidden sm:inline-flex flex-shrink-0 rounded-full bg-white/20 px-2.5 py-0.5 backdrop-blur-md">{{ $slide['format'] ?? 'MANGA' }}</span>
                            @if(!empty($slide['contentRating']))
                                <span class="flex-shrink-0 rounded-full bg-white/20 px-2 py-0.5 sm:px-2.5 backdrop-blur-md">{{ $slide['contentRating'] }}</span>
                            @endif
                            <span class="flex-shrink-0 rounded-full bg-[#0f766e] px-2 py-0.5 sm:px-2.5 text-white shadow-sm">{{ $slide['status'] ?? 'Ongoing' }}</span>
                        </div>

                        <div class="hidden sm:block">
                            <p class="text-xs leading-relaxed text-white/80 line-clamp-2 drop-shadow-sm sm:text-sm">
                                {{ \Illuminate\Support\Str::limit(strip_tags($slide['description'] ?? ''), 240) }}
                            </p>
                        </div>

                        <div class="flex w-full sm:w-auto items-center justify-center sm:justify-start gap-2.5 pt-1 sm:gap-3">
                            <a href="{{ route('manga.show', $slide['id']) }}"
                               class="hero-mobile-btn-primary flex-1 sm:flex-initial inline-flex h-[46px] sm:h-auto sm:min-h-[44px] items-center justify-center gap-1.5 rounded-full bg-white px-5 py-2.5 text-xs font-bold text-[#172a37] shadow-lg transition hover:bg-[#f97316] hover:text-white sm:gap-2 sm:text-sm">
                                <span class="text-[18px] sm:text-xl" data-lucide="book-open"></span> Read Now
                            </a>
                            <a href="{{ route('manga.index', ['category' => 'trending']) }}"
                               class="hero-glass-btn flex-1 sm:flex-initial inline-flex h-[46px] sm:h-auto sm:min-h-[44px] items-center justify-center gap-1.5 rounded-full px-5 py-2.5 text-xs font-bold text-white transition sm:gap-2 sm:text-sm">
                                All Trending
                            </a>
                        </div>
                    </div>

                    @if($isPortraitFallback)
                        <a href="{{ route('manga.show', $slide['id']) }}"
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
            @foreach(array_slice($heroSlides, 0, 6) as $i => $slide)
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
