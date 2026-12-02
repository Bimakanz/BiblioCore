@php
    $parts = [];
    if (!empty($anime['year'])) {
        $parts[] = $anime['year'];
    }
    if (!empty($anime['episodes'])) {
        $parts[] = $anime['episodes'] . ' EP';
    }

    $countdownLabel = null;
    if (($showCountdown ?? false) && !empty($anime['nextAiringAt']) && $anime['nextAiringAt'] > time()) {
        $diff = $anime['nextAiringAt'] - time();
        $days = (int) floor($diff / 86400);
        $hours = (int) floor(($diff % 86400) / 3600);
        $epPrefix = !empty($anime['nextAiringEp']) ? 'Ep ' . $anime['nextAiringEp'] . ' · ' : '';
        if ($days > 0) {
            $countdownLabel = $epPrefix . $days . 'd ' . $hours . 'h';
        } elseif ($hours > 0) {
            $countdownLabel = $epPrefix . $hours . 'h';
        } else {
            $mins = max(1, (int) floor($diff / 60));
            $countdownLabel = $epPrefix . $mins . 'm';
        }
    }
    $isUpcoming = ($anime['statusRaw'] ?? '') === 'NOT_YET_RELEASED' || ($anime['status'] ?? '') === 'Coming Soon';
@endphp

<a href="{{ route('anime.show', ['id' => $anime['id']]) }}"
   class="card-cv group flex min-w-0 flex-col gap-1.5 sm:gap-2">
    <div class="relative aspect-[2/3] w-full overflow-hidden rounded-lg sm:rounded-xl border border-[#dcd2bd] bg-[#eaddc2] shadow-sm transition duration-300 group-hover:-translate-y-1 group-hover:border-[#0f766e]/60 group-hover:shadow-lg">
        <img src="{{ $anime['coverUrl'] }}" alt="{{ $anime['title'] }}" loading="lazy" decoding="async" referrerpolicy="no-referrer"
             class="h-full w-full object-cover object-top transition duration-500 group-hover:scale-105" />

        <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#172a37]/75 via-transparent to-transparent"></div>

        @if($countdownLabel)
            <span class="absolute left-1.5 top-1.5 sm:left-2 sm:top-2 inline-flex items-center gap-0.5 sm:gap-1 rounded-full bg-black/75 px-1.5 py-0.5 sm:px-2 font-mono text-[9px] sm:text-[10px] font-semibold text-white backdrop-blur-sm tabular-nums">
                <span class="material-symbols-rounded text-[10px] sm:text-[11px] text-[#2dd4bf]">schedule</span>{{ $countdownLabel }}
            </span>
        @endif

        @if($anime['score'])
            <span class="absolute right-1.5 top-1.5 sm:right-2 sm:top-2 inline-flex items-center gap-0.5 rounded-full bg-black/70 px-1 py-0.5 sm:px-1.5 font-mono text-[9px] sm:text-[10px] font-bold text-white">
                <span class="material-symbols-rounded text-[10px] sm:text-[11px] text-[#fbbf24]">star</span>{{ $anime['score'] }}
            </span>
        @endif

        @if($isUpcoming)
            <span class="absolute bottom-1.5 left-1.5 sm:bottom-2 sm:left-2 rounded-full bg-[#0f766e] px-1.5 py-0.5 sm:px-2 font-mono text-[8px] sm:text-[9px] font-bold uppercase tracking-wide text-white">
                Soon
            </span>
        @else
            <span class="absolute bottom-1.5 left-1.5 sm:bottom-2 sm:left-2 rounded-full bg-[#f97316] px-1.5 py-0.5 sm:px-2 font-mono text-[8px] sm:text-[9px] font-bold uppercase tracking-wide text-white opacity-0 transition group-hover:opacity-100">
                Play
            </span>
        @endif
    </div>

    <div class="min-w-0">
        <h3 class="line-clamp-2 text-xs font-semibold leading-tight text-[#172a37] transition-colors group-hover:text-[#0f766e] sm:text-[13px] sm:leading-snug break-words"
            title="{{ $anime['title'] }}">{{ $anime['title'] }}</h3>
        <div class="mt-1 flex flex-wrap items-center gap-1 sm:gap-1.5 text-[10px] sm:text-[11px] font-medium text-[#7b8a82]">
            @if(!empty($anime['format']))
                <span class="rounded px-1 py-0.2 sm:px-1.5 sm:py-0.5 anime-type-label text-[9px] sm:text-[10px] font-bold uppercase tracking-wider">
                    {{ $anime['format'] }}
                </span>
            @endif
            @if(count($parts))
                <span class="text-[#84948a] hidden xs:inline">-</span>
                <span class="truncate max-w-full">{{ implode(' · ', $parts) }}</span>
            @endif
        </div>
    </div>
</a>
