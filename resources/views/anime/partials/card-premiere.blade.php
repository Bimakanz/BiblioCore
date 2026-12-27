@php
    $releaseLabel = 'TBA';
    $nextAt = $anime['nextAiringAt'] ?? null;
    if ($nextAt && $nextAt > time()) {
        $diff = $nextAt - time();
        $days = (int) floor($diff / 86400);
        if ($days <= 60) {
            $hours = (int) floor(($diff % 86400) / 3600);
            $releaseLabel = $days > 0 ? "Premieres in {$days}d" : "Premieres in {$hours}h";
        }
    }
    if ($releaseLabel === 'TBA') {
        if (!empty($anime['startDate'])) {
            $releaseLabel = $anime['startDate'];
        } elseif (!empty($anime['season'])) {
            $releaseLabel = $anime['season'];
        } elseif (!empty($anime['year'])) {
            $releaseLabel = (string) $anime['year'];
        }
    }

    $favPayload = [
        'id' => $anime['id'],
        'title' => $anime['title'],
        'coverUrl' => $anime['coverUrl'] ?? '',
        'status' => $anime['status'] ?? 'Coming Soon',
        'format' => $anime['format'] ?? 'TV',
    ];
@endphp

<article class="card-cv group relative flex h-full flex-col overflow-hidden rounded-2xl border border-[#e0d9c8] bg-white shadow-sm transition duration-300 hover:-translate-y-0.5 hover:border-[#0f766e]/50 hover:shadow-[0_18px_38px_-18px_rgba(23,42,55,0.4)]">
    <a href="{{ route('anime.show', ['id' => $anime['id']]) }}" class="relative block aspect-video overflow-hidden bg-[#172a37]">
        <img src="{{ $anime['bannerUrl'] ?: $anime['coverUrl'] }}" alt="{{ $anime['title'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
             class="h-full w-full object-cover object-top transition duration-500 group-hover:scale-105" />
        <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#0b1a23]/80 via-[#0b1a23]/15 to-transparent"></div>

        {{-- Release date / countdown badge --}}
        <span class="absolute left-3 top-3 inline-flex items-center gap-1.5 rounded-full bg-black/70 px-2.5 py-1 text-[11px] font-semibold text-white backdrop-blur-sm">
            <span class="text-[13px] text-[#2dd4bf]" data-lucide="calendar"></span>
            {{ $releaseLabel }}
        </span>

        {{-- Format pill --}}
        @if(!empty($anime['format']))
            <span class="absolute right-3 top-3 rounded-full bg-black/65 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-white/90 backdrop-blur-sm">
                {{ $anime['format'] }}
            </span>
        @endif

        {{-- Bottom meta bar on artwork --}}
        <div class="absolute inset-x-3 bottom-2.5 flex items-center justify-between gap-2">
            <span class="rounded-full bg-white/15 px-2.5 py-0.5 text-[10px] font-semibold text-white backdrop-blur-sm">
                Coming Soon
            </span>
            @if(!empty($anime['episodes']))
                <span class="text-[11px] font-semibold text-white/85 tabular-nums">{{ $anime['episodes'] }} EP</span>
            @endif
        </div>
    </a>

    <div class="flex flex-1 flex-col justify-between gap-3 p-4">
        <div class="space-y-1.5">
            <div class="flex items-start justify-between gap-2">
                <a href="{{ route('anime.show', ['id' => $anime['id']]) }}"
                   class="line-clamp-1 flex-1 text-sm font-bold text-[#172a37] transition-colors group-hover:text-[#0f766e]"
                   title="{{ $anime['title'] }}">
                    {{ $anime['title'] }}
                </a>
                <button type="button"
                        @click.prevent.stop="toggleAnimeFav(@js($favPayload))"
                        :aria-pressed="isAnimeFav(@js($anime['id'])) ? 'true' : 'false'"
                        :title="isAnimeFav(@js($anime['id'])) ? 'Saved to watchlist' : 'Save to watchlist'"
                        class="inline-flex h-7 flex-shrink-0 items-center gap-1 rounded-full border px-2.5 text-[11px] font-semibold transition"
                        :class="isAnimeFav(@js($anime['id']))
                            ? 'border-[#0f766e] bg-[#0f766e] text-white hover:border-[#115e59] hover:bg-[#115e59]'
                            : 'border-[#dcd2bd] bg-[#fbf9f4] text-[#4c5b54] hover:border-[#0f766e] hover:text-[#0f766e]'">
                    <span class="text-[13px]" x-show="isAnimeFav(@js($anime['id']))" x-cloak data-lucide="bookmark-check"></span>
                    <span class="text-[13px]" x-show="!isAnimeFav(@js($anime['id']))" data-lucide="bookmark"></span>
                    <span x-text="isAnimeFav(@js($anime['id'])) ? 'Saved' : 'Save'"></span>
                </button>
            </div>

            @if(!empty($anime['description']) && $anime['description'] !== 'No synopsis available.')
                <p class="line-clamp-2 text-xs leading-relaxed text-[#6f7e75]">{{ $anime['description'] }}</p>
            @endif
        </div>

        @if(!empty($anime['genres']))
            <div class="flex flex-wrap gap-1.5">
                @foreach(array_slice($anime['genres'], 0, 3) as $genre)
                    <span class="rounded-full bg-[#f6f1e8] px-2 py-0.5 text-[10px] font-semibold text-[#5f6b63]">{{ $genre }}</span>
                @endforeach
            </div>
        @endif
    </div>
</article>
