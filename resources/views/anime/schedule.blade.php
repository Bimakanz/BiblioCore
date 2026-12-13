<x-manga-layout title="Airing Schedule — BiblioAnime" description="Weekly anime release calendar in your local timezone.">
    <div x-data="{
            items: @js($scheduleItems ?? []),
            nowSec: Math.floor(Date.now() / 1000),
            selectedDay: '',
            filterMode: 'all',
            tzLabel: '',
            tickTimer: null,
            dayKey(tsSec) {
                const d = new Date(tsSec * 1000);
                const y = d.getFullYear();
                const m = String(d.getMonth() + 1).padStart(2, '0');
                const day = String(d.getDate()).padStart(2, '0');
                return y + '-' + m + '-' + day;
            },
            get days() {
                const out = [];
                const base = new Date(this.nowSec * 1000);
                base.setHours(0, 0, 0, 0);
                const weekdayFmt = new Intl.DateTimeFormat(undefined, { weekday: 'short' });
                const monthFmt = new Intl.DateTimeFormat(undefined, { month: 'short' });
                const counts = {};
                for (const item of this.items) {
                    const k = this.dayKey(item.airingAt);
                    counts[k] = (counts[k] || 0) + 1;
                }
                for (let offset = 0; offset < 7; offset++) {
                    const d = new Date(base.getTime() + offset * 86400000);
                    const k = this.dayKey(Math.floor(d.getTime() / 1000));
                    out.push({
                        key: k,
                        isToday: offset === 0,
                        shortDay: offset === 0 ? 'Today' : weekdayFmt.format(d),
                        dateNum: d.getDate(),
                        monthShort: monthFmt.format(d),
                        count: counts[k] || 0,
                    });
                }
                return out;
            },
            get activeItems() {
                const list = this.items.filter(item => this.dayKey(item.airingAt) === this.selectedDay);
                if (this.filterMode === 'upcoming') {
                    return list.filter(item => item.airingAt > this.nowSec);
                }
                return list;
            },
            formatClock(tsSec) {
                const d = new Date(tsSec * 1000);
                return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
            },
            relativeStatus(tsSec) {
                const diff = tsSec - this.nowSec;
                if (diff <= 0) {
                    const agoMin = Math.floor(Math.abs(diff) / 60);
                    if (agoMin < 60) return agoMin <= 1 ? 'Just aired' : agoMin + 'm ago';
                    const agoHr = Math.floor(agoMin / 60);
                    return agoHr < 24 ? agoHr + 'h ago' : 'Aired';
                }
                const totalMin = Math.ceil(diff / 60);
                if (totalMin < 60) return 'In ' + totalMin + 'm';
                const hrs = Math.floor(totalMin / 60);
                const mins = totalMin % 60;
                if (hrs < 24) return mins > 0 ? 'In ' + hrs + 'h ' + mins + 'm' : 'In ' + hrs + 'h';
                const d = Math.floor(hrs / 24);
                const remH = hrs % 24;
                return remH > 0 ? 'In ' + d + 'd ' + remH + 'h' : 'In ' + d + 'd';
            },
            isAired(tsSec) {
                return tsSec <= this.nowSec;
            },
            isSoon(tsSec) {
                const diff = tsSec - this.nowSec;
                return diff > 0 && diff <= 3600 * 3;
            },
            init() {
                this.selectedDay = this.dayKey(this.nowSec);
                try {
                    const tz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
                    const offMin = -new Date().getTimezoneOffset();
                    const sign = offMin >= 0 ? '+' : '-';
                    const absH = Math.floor(Math.abs(offMin) / 60);
                    const absM = Math.abs(offMin) % 60;
                    const utcStr = 'UTC' + sign + absH + (absM ? ':' + String(absM).padStart(2, '0') : '');
                    this.tzLabel = tz ? tz.replace(/_/g, ' ') + ' · ' + utcStr : utcStr;
                } catch (e) {
                    this.tzLabel = 'Local time';
                }
                this.tickTimer = setInterval(() => {
                    this.nowSec = Math.floor(Date.now() / 1000);
                }, 60000);
                if (typeof this.$cleanup === 'function') {
                    this.$cleanup(() => {
                        if (this.tickTimer) {
                            clearInterval(this.tickTimer);
                            this.tickTimer = null;
                        }
                    });
                }
            }
         }"
         class="space-y-5 sm:space-y-6 pb-8">

        {{-- Breadcrumb & Header --}}
        <div class="space-y-3">
            <div class="flex items-center gap-2 text-xs font-semibold text-[#84948a]">
                <a href="{{ route('anime.index') }}" class="inline-flex items-center gap-1 hover:text-[#0f766e]">
                    <span class="text-sm" data-lucide="arrow-left"></span> Anime Home
                </a>
                <span class="text-sm" data-lucide="chevron-right"></span>
                <span class="text-[#172a37] dark:text-[#f1efe9]">Airing Schedule</span>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <p class="font-mono text-[10px] uppercase tracking-[0.18em] text-[#84948a]">
                        {{ ucfirst(strtolower($seasonInfo['season'] ?? 'Current')) }} {{ $seasonInfo['year'] ?? date('Y') }} · Weekly release calendar
                    </p>
                    <h1 class="mt-0.5 font-display text-2xl font-extrabold tracking-tight text-[#172a37] dark:text-[#f1efe9] sm:text-3xl">
                        Airing Schedule
                    </h1>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-[#e0d9c8] bg-white px-3 py-1.5 text-[11px] font-semibold text-[#5b6961] dark:border-[#2a2a2f] dark:bg-[#161618] dark:text-[#b7b5ae]">
                        <span class="text-xs text-[#0f766e] dark:text-[#2dd4bf]" data-lucide="clock"></span>
                        <span x-text="tzLabel || 'Local time'">Local time</span>
                    </span>

                    <div class="inline-flex rounded-full border border-[#e0d9c8] bg-white p-0.5 dark:border-[#2a2a2f] dark:bg-[#161618]">
                        <button type="button" @click="filterMode = 'all'"
                                class="rounded-full px-3 py-1 text-[11px] font-bold transition"
                                :class="filterMode === 'all' ? 'bg-[#0f766e] text-white shadow-sm' : 'text-[#5b6961] hover:text-[#172a37] dark:text-[#b7b5ae] dark:hover:text-[#f1efe9]'">
                            All
                        </button>
                        <button type="button" @click="filterMode = 'upcoming'"
                                class="rounded-full px-3 py-1 text-[11px] font-bold transition"
                                :class="filterMode === 'upcoming' ? 'bg-[#0f766e] text-white shadow-sm' : 'text-[#5b6961] hover:text-[#172a37] dark:text-[#b7b5ae] dark:hover:text-[#f1efe9]'">
                            Upcoming
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Sticky Mobile-First 7-Day Selector --}}
        <div class="sticky top-[64px] z-20 -mx-4 border-y border-[#e5decb]/80 bg-[#f6f1e8]/95 px-4 py-2.5 backdrop-blur-md dark:border-[#2a2a2f]/90 dark:bg-[#0e0e0f]/95 sm:static sm:mx-0 sm:border-0 sm:bg-transparent sm:dark:bg-transparent sm:p-0 sm:backdrop-blur-none">
            <div class="flex gap-2 overflow-x-auto no-scrollbar snap-x snap-mandatory sm:grid sm:grid-cols-7 sm:overflow-visible">
                <template x-for="day in days" :key="day.key">
                    <button type="button"
                            @click="selectedDay = day.key"
                            class="snap-start flex min-w-[82px] sm:min-w-0 flex-shrink-0 flex-col items-center justify-center rounded-2xl border px-3 py-2 text-center transition active:scale-[0.98]"
                            :class="selectedDay === day.key
                                ? 'border-[#0f766e] bg-[#0f766e] text-white shadow-md shadow-[#0f766e]/20'
                                : 'border-[#e0d9c8] bg-white text-[#172a37] hover:border-[#0f766e]/50 dark:border-[#2a2a2f] dark:bg-[#161618] dark:text-[#f1efe9] dark:hover:border-[#2dd4bf]/40'">
                        <span class="text-[10px] font-bold uppercase tracking-[0.14em]"
                              :class="selectedDay === day.key ? 'text-white/85' : (day.isToday ? 'text-[#f97316]' : 'text-[#84948a]')"
                              x-text="day.shortDay"></span>
                        <span class="mt-0.5 font-display text-base font-extrabold tabular-nums leading-tight"
                              x-text="day.dateNum + ' ' + day.monthShort"></span>
                        <span class="mt-0.5 text-[10px] font-semibold tabular-nums"
                              :class="selectedDay === day.key ? 'text-white/80' : 'text-[#84948a]'"
                              x-text="day.count + ' eps'"></span>
                    </button>
                </template>
            </div>
        </div>

        {{-- Schedule List --}}
        <template x-if="activeItems.length > 0">
            <div class="grid grid-cols-1 gap-2.5 md:grid-cols-2 md:gap-3.5">
                <template x-for="item in activeItems" :key="item.id + '-' + item.episode">
                    <a :href="'/anime/' + item.id"
                       class="group flex items-center gap-3 rounded-2xl border border-[#e5decb] bg-white p-3 shadow-sm transition hover:border-[#0f766e]/55 hover:shadow-md active:scale-[0.99] dark:border-[#2a2a2f] dark:bg-[#161618] dark:hover:border-[#2dd4bf]/45">
                        {{-- Local release time --}}
                        <div class="flex w-12 sm:w-14 flex-shrink-0 flex-col items-center justify-center rounded-xl py-2 text-center"
                             :class="isAired(item.airingAt)
                                ? 'bg-[#f6f1e8] text-[#6f7e75] dark:bg-[#1e1e21] dark:text-[#82807a]'
                                : (isSoon(item.airingAt)
                                    ? 'bg-[#fff7ed] text-[#ea580c] dark:bg-[#f97316]/15 dark:text-[#fb923c]'
                                    : 'bg-[#0f766e]/10 text-[#0f766e] dark:bg-[#2dd4bf]/15 dark:text-[#2dd4bf]')">
                            <span class="font-mono text-sm sm:text-[15px] font-extrabold tabular-nums leading-none"
                                  x-text="formatClock(item.airingAt)"></span>
                            <span class="mt-1 text-[9px] font-bold uppercase tracking-wider opacity-80"
                                  x-text="isAired(item.airingAt) ? 'Aired' : 'Air'"></span>
                        </div>

                        {{-- Poster --}}
                        <div class="relative h-[68px] w-[48px] flex-shrink-0 overflow-hidden rounded-xl bg-[#e8e1d2] dark:bg-[#1e1e21]">
                            <img :src="item.coverUrl" :alt="item.title" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                 class="h-full w-full object-cover transition duration-300 group-hover:scale-105" />
                        </div>

                        {{-- Title & Episode Meta --}}
                        <div class="min-w-0 flex-1 space-y-1">
                            <h2 class="line-clamp-2 text-[13.5px] sm:text-sm font-bold leading-snug text-[#172a37] transition group-hover:text-[#0f766e] dark:text-[#f1efe9] dark:group-hover:text-[#2dd4bf]"
                                x-text="item.title"></h2>
                            <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-semibold">
                                <span class="inline-flex items-center rounded-full bg-[#0f766e]/12 px-2 py-0.5 font-bold text-[#0f766e] dark:bg-[#2dd4bf]/15 dark:text-[#2dd4bf]"
                                      x-text="'Ep ' + item.episode"></span>
                                <span class="tabular-nums"
                                      :class="isAired(item.airingAt)
                                          ? 'text-[#84948a]'
                                          : (isSoon(item.airingAt) ? 'text-[#f97316] font-bold' : 'text-[#5b6961] dark:text-[#b7b5ae]')"
                                      x-text="relativeStatus(item.airingAt)"></span>
                                <template x-if="item.score">
                                    <span class="inline-flex items-center gap-0.5 text-[#84948a] tabular-nums">
                                        · ★ <span x-text="item.score"></span>
                                    </span>
                                </template>
                            </div>
                        </div>

                        <span class="flex-shrink-0 text-base text-[#84948a] transition group-hover:translate-x-0.5 group-hover:text-[#0f766e] dark:group-hover:text-[#2dd4bf]" data-lucide="chevron-right"></span>
                    </a>
                </template>
            </div>
        </template>

        {{-- Empty state --}}
        <template x-if="activeItems.length === 0">
            <div class="rounded-3xl border border-dashed border-[#dcd2bd] bg-white/70 px-6 py-12 text-center dark:border-[#2a2a2f] dark:bg-[#161618]/70">
                <p class="font-display text-base font-bold text-[#172a37] dark:text-[#f1efe9]">
                    <span x-show="filterMode === 'upcoming'">All episodes for this day have already aired</span>
                    <span x-show="filterMode !== 'upcoming'">No scheduled releases on this day</span>
                </p>
                <p class="mt-1 text-xs text-[#6f7e75] dark:text-[#82807a]">
                    Try switching to another day or view all releases for today.
                </p>
                <button type="button" x-show="filterMode === 'upcoming'" @click="filterMode = 'all'"
                        class="mt-4 inline-flex items-center rounded-full bg-[#0f766e] px-4 py-2 text-xs font-bold text-white transition hover:bg-[#115e59]">
                    Show all today
                </button>
            </div>
        </template>
    </div>
</x-manga-layout>
