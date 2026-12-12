{{--
    Shared live-search bar.

    $variant = 'topbar' | 'mobile'

    Uses the layout variables:
    $homeRoute, $liveSearchEndpoint, $detailBase, $searchAllBase, $searchPlaceholder.
--}}
@php
    $variant = $variant ?? 'topbar';
    $hasHero = $hasHero ?? ($isAnimeHome ?? false);
    $initialQuery = (string) request('q', '');
    $queryJson = json_encode($initialQuery, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);
    $inputId = $variant === 'mobile' ? 'liveSearchMobile' : 'liveSearchDesktop';
@endphp

<div class="relative w-full {{ $variant === 'topbar' ? 'md:max-w-[320px] lg:max-w-[400px] xl:max-w-[480px] 2xl:max-w-[520px]' : '' }}"
     x-data="liveSearch({{ $queryJson }}, @js($liveSearchEndpoint))"
     @click.away="open = false">
    <form action="{{ $homeRoute }}" method="GET" class="w-full" role="search">
        @if(request('category'))
            <input type="hidden" name="category" value="{{ request('category') }}">
        @endif
        <div class="relative w-full">
            <input type="text"
                   id="{{ $inputId }}"
                   name="q"
                   x-model="query"
                   @input.debounce.150ms="search()"
                   @focus="if (results.length > 0 || searched) open = true"
                   @keydown.escape="open = false"
                   placeholder="{{ $searchPlaceholder }}"
                   autocomplete="off"
                   aria-label="{{ $searchPlaceholder }}"
                   class="w-full font-medium transition focus:outline-none focus:ring-2 {{ $variant === 'topbar' ? 'h-10 lg:h-11 rounded-2xl pl-4 pr-11 text-sm' : 'h-9 rounded-xl pl-3.5 pr-10 text-xs sm:text-[13px]' }} {{ $hasHero ? '' : 'border border-[#dcd2bd] bg-white/90 text-[#172a37] placeholder:text-[#84948a] focus:border-[#0f766e] focus:bg-white focus:ring-[#0f766e]/15' }}"
                   @if($hasHero)
                   :class="!scrolled ? 'border border-white/25 bg-black/35 text-white placeholder:text-white/70 backdrop-blur-md shadow-[inset_0_1px_0_rgba(255,255,255,0.16)] focus:bg-black/50 focus:border-white/45 focus:ring-white/20' : 'border border-[#dcd2bd] bg-white/90 text-[#172a37] placeholder:text-[#84948a] focus:border-[#0f766e] focus:bg-white focus:ring-[#0f766e]/15'"
                   @endif />

            <span class="pointer-events-none absolute {{ $variant === 'topbar' ? 'right-3.5' : 'right-3' }} top-1/2 -translate-y-1/2 transition {{ $hasHero ? '' : 'text-[#5f6b63]' }}"
                  @if($hasHero) :class="!scrolled ? 'text-white/75' : 'text-[#5f6b63]'" @endif
                  x-show="!loading">
                <span class="block {{ $variant === 'topbar' ? 'text-[20px]' : 'text-[19px]' }}" data-lucide="search"></span>
            </span>
            <span class="absolute {{ $variant === 'topbar' ? 'right-3.5' : 'right-3' }} top-1/2 -translate-y-1/2" x-show="loading" x-cloak>
                <span class="block h-4 w-4 animate-spin rounded-full border-2 border-[#0f766e] border-t-transparent"></span>
            </span>
        </div>
    </form>

    <div x-show="open && (results.length > 0 || (searched && !loading))"
         x-cloak
         x-transition:enter="transition ease-out duration-120"
         x-transition:enter-start="opacity-0 -translate-y-1"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-100"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="absolute top-full z-50 mt-2 space-y-1 overflow-y-auto rounded-2xl border border-[#dcd2bd] bg-white shadow-2xl custom-scroll {{ $variant === 'topbar' ? 'right-0 lg:left-0 lg:right-auto w-[420px] lg:w-[520px] xl:w-[580px] max-w-[calc(100vw-2rem)] max-h-[520px] p-2.5' : 'left-0 right-0 max-h-[420px] p-2' }}">
        <template x-for="item in results" :key="item.id">
            <a :href="'{{ $detailBase }}' + item.id"
               class="group flex items-center rounded-xl transition hover:bg-[#f6ecda]/60 {{ $variant === 'topbar' ? 'gap-3.5 p-2.5' : 'gap-3 p-2' }}">
                <img :src="item.coverUrl || noCoverSvg"
                     alt=""
                     loading="lazy"
                     decoding="async"
                     class="flex-shrink-0 rounded-lg object-cover shadow-sm {{ $variant === 'topbar' ? 'h-[72px] w-[52px]' : 'h-14 w-10' }}" />
                <div class="min-w-0 flex-1">
                    <h4 class="font-bold text-[#172a37] transition-colors group-hover:text-[#0f766e] {{ $variant === 'topbar' ? 'line-clamp-2 text-[15px] leading-snug' : 'truncate text-xs sm:text-sm' }}" x-text="item.title"></h4>
                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                        <span class="rounded bg-[#0f766e]/10 px-2 py-0.5 font-mono font-semibold uppercase text-[#0f766e] {{ $variant === 'topbar' ? 'text-[10px]' : 'text-[9px]' }}" x-text="item.status || 'Ongoing'"></span>
                        <span x-show="countBadge(item)"
                              class="rounded bg-[#f97316]/12 px-2 py-0.5 font-mono font-bold text-[#c2410c] {{ $variant === 'topbar' ? 'text-[10px]' : 'text-[9px]' }}"
                              x-text="countBadge(item)"></span>
                        <span x-show="item.format && item.format.toLowerCase() === 'novel'"
                              class="rounded bg-amber-500/10 px-2 py-0.5 font-mono font-semibold uppercase text-amber-700 {{ $variant === 'topbar' ? 'text-[10px]' : 'text-[9px]' }}">Novel</span>
                        <span x-show="item.year" class="font-mono text-[#84948a] {{ $variant === 'topbar' ? 'text-[11px]' : 'text-[10px]' }}" x-text="item.year"></span>
                    </div>
                </div>
                <span class="flex-shrink-0 text-[#84948a] transition group-hover:text-[#0f766e] {{ $variant === 'topbar' ? 'text-lg' : 'text-base' }}" data-lucide="chevron-right"></span>
            </a>
        </template>

        <div x-show="results.length === 0 && searched && !loading" class="py-6 text-center text-xs font-medium text-[#84948a]">
            No matching titles found.
        </div>

        <a x-show="results.length > 0"
           :href="'{{ $searchAllBase }}' + encodeURIComponent(query)"
           class="mt-1 block w-full rounded-xl border-t border-[#e0d9c8] py-2.5 text-center font-bold text-[#0f766e] transition hover:bg-[#0f766e]/10 {{ $variant === 'topbar' ? 'text-[13px]' : 'text-xs' }}">
            View all results &rarr;
        </a>
    </div>
</div>
