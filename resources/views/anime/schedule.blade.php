<x-manga-layout title="Airing Schedule — BiblioAnime" description="Weekly anime broadcast timeline in your local timezone.">
    <div x-data="{
            items: @js($scheduleItems ?? []),
            nowSec: Math.floor(Date.now() / 1000),
            selectedDay: '',
            filterMode: 'all',
            tzLabel: '',
            savedIds: {},
            tickTimer: null,
            dayKey(tsSec) {
                const d = new Date(tsSec * 1000);
                const y = d.getFullYear();
                const m = String(d.getMonth() + 1).padStart(2, '0');
                const day = String(d.getDate()).padStart(2, '0');
                return y + '-' + m + '-' + day;
            },
            isSaved(id) {
                return Boolean(this.savedIds[id]);
            },
            get todayKey() {
                return this.dayKey(this.nowSec);
            },
            get isSelectedToday() {
                return this.selectedDay === this.todayKey;
            },
            get days() {
                const out = [];
                const base = new Date(this.nowSec * 1000);
                base.setHours(0, 0, 0, 0);
                const weekdayFmt = new Intl.DateTimeFormat(undefined, { weekday: 'short' });
                const monthFmt = new Intl.DateTimeFormat(undefined, { month: 'short' });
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
                        shortDay: offset === 0 ? 'Today' : weekdayFmt.format(d),
                        dateNum: d.getDate(),
                        monthShort: monthFmt.format(d),
                        count: counts[k] || 0,
                        hasSaved: Boolean(hasSaved[k]),
                    });
                }
                return out;
            },
            get upNext() {
                return this.items.find(item => item.airingAt > this.nowSec) || null;
            },
            get savedCountOnDay() {
                return this.items.filter(item => this.dayKey(item.airingAt) === this.selectedDay && this.savedIds[item.id]).length;
            },
            get activeItems() {
                let list = this.items.filter(item => this.dayKey(item.airingAt) === this.selectedDay);
                if (this.filterMode === 'upcoming') {
                    list = list.filter(item => item.airingAt > this.nowSec);
                } else if (this.filterMode === 'saved') {
                    list = list.filter(item => this.savedIds[item.id]);
                }
                return list;
            },
            get nowDividerIndex() {
                if (!this.isSelectedToday || this.filterMode === 'upcoming') return -1;
                const list = this.activeItems;
                if (!list.length) return -1;
                const firstUpcoming = list.findIndex(item => item.airingAt > this.nowSec);
                if (firstUpcoming === 0) return 0;
                if (firstUpcoming > 0) return firstUpcoming;
                return list.length;
            },
            formatClock(tsSec) {
                const d = new Date(tsSec * 1000);
                return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
            },
            formatCountdown(tsSec) {
                const diff = Math.max(0, tsSec - this.nowSec);
                const totalMin = Math.ceil(diff / 60);
                if (totalMin < 60) return totalMin + 'm';
                const hrs = Math.floor(totalMin / 60);
                const mins = totalMin % 60;
                if (hrs < 24) return mins > 0 ? hrs + 'h ' + mins + 'm' : hrs + 'h';
                const d = Math.floor(hrs / 24);
                const remH = hrs % 24;
                return remH > 0 ? d + 'd ' + remH + 'h' : d + 'd';
            },
            relativeStatus(tsSec) {
                const diff = tsSec - this.nowSec;
                if (diff <= 0) {
                    const agoMin = Math.floor(Math.abs(diff) / 60);
                    if (agoMin < 60) return agoMin <= 1 ? 'Just aired' : agoMin + 'm ago';
                    const agoHr = Math.floor(agoMin / 60);
                    return agoHr < 24 ? agoHr + 'h ago' : 'Aired';
                }
                return 'In ' + this.formatCountdown(tsSec);
            },
            isAired(tsSec) {
                return tsSec <= this.nowSec;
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
         @biblio:library-synced.window="refreshSaved()"
         @biblio:library-changed.window="refreshSaved()"
         class="mx-auto max-w-5xl space-y-6 pb-12 sm:space-y-8">

        {{-- Breadcrumb & Header --}}
        <div class="space-y-4">
            <div class="flex items-center gap-2 text-xs font-medium text-[#6f7e75] dark:text-[#9c9a92]">
                <a href="{{ route('anime.index') }}" class="inline-flex items-center gap-1 transition hover:text-[#0f766e] dark:hover:text-[#2dd4bf]">
                    <span class="text-sm" data-lucide="arrow-left"></span> Anime Home
                </a>
                <span class="text-sm opacity-60" data-lucide="chevron-right"></span>
                <span class="text-[#172a37] dark:text-[#f1efe9]">Airing Schedule</span>
            </div>

            <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h1 class="font-display text-2xl font-extrabold tracking-tight text-[#172a37] dark:text-[#f1efe9] sm:text-3xl">
                        Airing Schedule
                    </h1>
                    <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs font-medium text-[#6f7e75] dark:text-[#9c9a92]">
                        <span>{{ ucfirst(strtolower($seasonInfo['season'] ?? 'Current')) }} {{ $seasonInfo['year'] ?? date('Y') }}</span>
                        <span class="opacity-50">&middot;</span>
                        <span class="inline-flex items-center gap-1">
                            <span class="text-xs text-[#0f766e] dark:text-[#2dd4bf]" data-lucide="clock"></span>
                            <span x-text="tzLabel || 'Local time'">Local time</span>
                        </span>
                    </p>
                </div>

                {{-- Filter segmented control --}}
                <div class="inline-flex self-start rounded-full border border-[#e0d9c8] bg-white p-0.5 dark:border-[#2a2a2f] dark:bg-[#161618] sm:self-auto">
                    <button type="button" @click="filterMode = 'all'"
                            class="rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
                            :class="filterMode === 'all' ? 'bg-[#0f766e] text-white' : 'text-[#5b6961] hover:text-[#172a37] dark:text-[#b7b5ae] dark:hover:text-[#f1efe9]'">
                        All
                    </button>
                    <button type="button" @click="filterMode = 'upcoming'"
                            class="rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
                            :class="filterMode === 'upcoming' ? 'bg-[#0f766e] text-white' : 'text-[#5b6961] hover:text-[#172a37] dark:text-[#b7b5ae] dark:hover:text-[#f1efe9]'">
                        Upcoming
                    </button>
                    <button type="button" @click="filterMode = 'saved'"
                            class="inline-flex items-center gap-1.5 rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
                            :class="filterMode === 'saved' ? 'bg-[#0f766e] text-white' : 'text-[#5b6961] hover:text-[#172a37] dark:text-[#b7b5ae] dark:hover:text-[#f1efe9]'">
                        <span>My List</span>
                        <template x-if="savedCountOnDay > 0">
                            <span class="font-mono text-[10px] tabular-nums"
                                  :class="filterMode === 'saved' ? 'text-white/85' : 'text-[#f97316]'"
                                  x-text="savedCountOnDay"></span>
                        </template>
                    </button>
                </div>
            </div>
        </div>

        {{-- One bright moment: "Up Next" Broadcast Spotlight --}}
        <template x-if="upNext">
            <a :href="'/anime/' + upNext.id"
               class="group relative block overflow-hidden rounded-3xl border border-[#2a2a2f]/80 bg-[#111316] transition hover:border-[#2dd4bf]/55">
                <img :src="upNext.bannerUrl || upNext.coverUrl" alt="" aria-hidden="true" loading="eager" decoding="async" referrerpolicy="no-referrer"
                     class="pointer-events-none absolute inset-0 h-full w-full object-cover object-center transition duration-700 group-hover:scale-[1.03]"
                     :class="upNext.bannerUrl ? 'opacity-45' : 'opacity-30 blur-md scale-110'" />
                <div class="pointer-events-none absolute inset-0 bg-gradient-to-r from-[#0c0e11]/95 via-[#0c0e11]/82 to-[#0c0e11]/45"></div>

                <div class="relative z-10 flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between sm:gap-6 sm:p-6">
                    <div class="flex min-w-0 items-center gap-4">
                        <div class="h-[96px] w-[68px] flex-shrink-0 overflow-hidden rounded-xl border border-white/20 bg-[#1c1c20] shadow-lg sm:h-[116px] sm:w-[82px]">
                            <img :src="upNext.coverUrl" :alt="upNext.title" loading="eager" decoding="async" referrerpolicy="no-referrer"
                                 class="h-full w-full object-cover object-top transition duration-500 group-hover:scale-105" />
                        </div>

                        <div class="min-w-0 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-[#ea580c] px-2.5 py-0.5 text-[11px] font-bold text-white">
                                    <span class="h-1.5 w-1.5 rounded-full bg-white"></span>
                                    Up next
                                </span>
                                <span class="font-mono text-white/85 tabular-nums" x-text="formatClock(upNext.airingAt)"></span>
                                <span class="rounded-md bg-white/15 px-2 py-0.5 text-[11px] font-semibold text-white tabular-nums"
                                      x-text="'Ep ' + upNext.episode"></span>
                            </div>

                            <h2 class="line-clamp-2 font-display text-lg font-extrabold leading-snug text-white transition-colors group-hover:text-[#fde68a] sm:text-2xl"
                                x-text="upNext.title"></h2>

                            <div class="flex flex-wrap items-center gap-2 text-xs font-medium text-white/75">
                                <span x-text="upNext.format || 'TV'"></span>
                                <template x-if="upNext.genres && upNext.genres.length">
                                    <span>&middot; <span x-text="upNext.genres.join(' · ')"></span></span>
                                </template>
                                <template x-if="upNext.score">
                                    <span class="tabular-nums">&middot; &#9733; <span x-text="upNext.score"></span></span>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Live Countdown Block --}}
                    <div class="flex items-center justify-between gap-4 border-t border-white/10 pt-3 sm:flex-col sm:items-end sm:justify-center sm:border-0 sm:pt-0">
                        <div class="sm:text-right">
                            <p class="text-[11px] font-medium text-white/65">Airing in</p>
                            <p class="font-mono text-2xl font-extrabold tracking-tight text-[#5eead4] tabular-nums sm:text-3xl"
                               x-text="formatCountdown(upNext.airingAt)"></p>
                        </div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-white/12 px-3.5 py-1.5 text-xs font-semibold text-white backdrop-blur-sm transition group-hover:bg-white/20">
                            Open series <span class="text-sm" data-lucide="arrow-right"></span>
                        </span>
                    </div>
                </div>
            </a>
        </template>

        {{-- Sticky Mobile-First 7-Day Selector --}}
        <div class="sticky top-[102px] z-20 -mx-4 border-y border-[#e5decb]/85 bg-[#f6f1e8]/95 px-4 py-2.5 backdrop-blur-md dark:border-[#242428] dark:bg-[#0e0e0f]/95 md:static md:mx-0 md:border-0 md:bg-transparent md:p-0 md:backdrop-blur-none md:dark:bg-transparent">
            <div class="flex gap-2 overflow-x-auto no-scrollbar snap-x snap-mandatory sm:grid sm:grid-cols-7 sm:overflow-visible">
                <template x-for="day in days" :key="day.key">
                    <button type="button"
                            @click="selectedDay = day.key"
                            class="snap-start relative flex min-w-[84px] sm:min-w-0 flex-shrink-0 flex-col items-center justify-center rounded-2xl border px-3 py-2 text-center transition active:scale-[0.98]"
                            :class="selectedDay === day.key
                                ? 'border-[#0f766e] bg-[#0f766e] text-white'
                                : 'border-[#e0d9c8] bg-white text-[#172a37] hover:border-[#0f766e]/50 dark:border-[#2a2a2f] dark:bg-[#161618] dark:text-[#f1efe9] dark:hover:border-[#2dd4bf]/45'">
                        <template x-if="day.hasSaved">
                            <span class="absolute right-2 top-2 h-1.5 w-1.5 rounded-full"
                                  :class="selectedDay === day.key ? 'bg-[#fde68a]' : 'bg-[#f97316]'"
                                  title="Includes anime from your list"></span>
                        </template>
                        <span class="text-[11px] font-semibold"
                              :class="selectedDay === day.key ? 'text-white/85' : (day.isToday ? 'text-[#ea580c] dark:text-[#fb923c]' : 'text-[#6f7e75] dark:text-[#9c9a92]')"
                              x-text="day.shortDay"></span>
                        <span class="mt-0.5 font-display text-base font-bold tabular-nums leading-tight"
                              x-text="day.dateNum + ' ' + day.monthShort"></span>
                        <span class="mt-0.5 text-[11px] font-medium tabular-nums"
                              :class="selectedDay === day.key ? 'text-white/80' : 'text-[#7b8a82] dark:text-[#8e8c84]'"
                              x-text="day.count + ' eps'"></span>
                    </button>
                </template>
            </div>
        </div>

        {{-- Editorial Vertical Broadcast Timeline --}}
        <template x-if="activeItems.length > 0">
            <div class="relative">
                <template x-for="(item, idx) in activeItems" :key="item.id + '-' + item.episode">
                    <div>
                        {{-- Live NOW Marker inserted right before the first upcoming episode today --}}
                        <template x-if="nowDividerIndex === idx">
                            <div class="flex items-center gap-3 py-3" aria-label="Current time marker">
                                <span class="inline-flex w-14 flex-shrink-0 items-center justify-center rounded-full bg-[#ea580c] px-2 py-0.5 font-mono text-[10px] font-bold text-white tabular-nums sm:w-16"
                                      x-text="'NOW'"></span>
                                <div class="h-px flex-1 bg-[#ea580c]/75"></div>
                                <span class="font-mono text-[11px] font-semibold text-[#ea580c] dark:text-[#fb923c] tabular-nums"
                                      x-text="formatClock(nowSec)"></span>
                            </div>
                        </template>

                        <a :href="'/anime/' + item.id"
                           class="group relative flex items-start gap-3 border-b border-[#e5decb]/85 py-3.5 transition-colors hover:bg-white/75 dark:border-[#222226] dark:hover:bg-[#161618]/80 sm:items-center sm:gap-5 sm:rounded-2xl sm:px-3"
                           :class="isAired(item.airingAt) ? 'opacity-80 hover:opacity-100' : ''">

                            {{-- Time rail column --}}
                            <div class="flex w-14 flex-shrink-0 flex-col items-start pt-0.5 sm:w-16 sm:pt-0">
                                <span class="font-mono text-sm font-bold tabular-nums sm:text-base"
                                      :class="isSoon(item.airingAt)
                                        ? 'text-[#ea580c] dark:text-[#fb923c]'
                                        : (isAired(item.airingAt) ? 'text-[#6f7e75] dark:text-[#8e8c84]' : 'text-[#172a37] dark:text-[#f1efe9]')"
                                      x-text="formatClock(item.airingAt)"></span>
                                <span class="mt-0.5 text-[11px] font-medium tabular-nums"
                                      :class="isSoon(item.airingAt)
                                        ? 'text-[#ea580c] dark:text-[#fb923c]'
                                        : (isAired(item.airingAt) ? 'text-[#7b8a82] dark:text-[#82807a]' : 'text-[#0f766e] dark:text-[#2dd4bf]')"
                                      x-text="relativeStatus(item.airingAt)"></span>
                            </div>

                            {{-- Vertical timeline axis + node --}}
                            <div class="relative hidden self-stretch sm:flex sm:w-4 sm:flex-col sm:items-center sm:justify-center">
                                <span aria-hidden="true" class="pointer-events-none absolute -top-4 -bottom-4 left-1/2 w-px -translate-x-1/2 bg-[#e0d9c8] dark:bg-[#26262b]"></span>
                                <span class="relative z-10 h-2.5 w-2.5 rounded-full ring-4 ring-[#f6f1e8] transition group-hover:scale-125 dark:ring-[#0e0e0f]"
                                      :class="isSoon(item.airingAt)
                                        ? 'bg-[#ea580c]'
                                        : (isAired(item.airingAt) ? 'bg-[#c5bca7] dark:bg-[#3a3a40]' : 'bg-[#0f766e] dark:bg-[#2dd4bf]')"></span>
                            </div>

                            {{-- Poster --}}
                            <div class="relative h-[80px] w-[56px] flex-shrink-0 overflow-hidden rounded-xl bg-[#e8e1d2] dark:bg-[#1e1e21] sm:h-[88px] sm:w-[62px]">
                                <img :src="item.coverUrl" :alt="item.title" loading="lazy" decoding="async" referrerpolicy="no-referrer"
                                     class="h-full w-full object-cover object-top transition duration-300 group-hover:scale-105" />
                            </div>

                            {{-- Title & Meta --}}
                            <div class="min-w-0 flex-1 space-y-1.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="inline-flex items-center rounded-md bg-[#0f766e]/12 px-2 py-0.5 text-[11px] font-bold text-[#0f766e] dark:bg-[#2dd4bf]/15 dark:text-[#2dd4bf] tabular-nums"
                                          x-text="'Ep ' + item.episode"></span>
                                    <template x-if="isSaved(item.id)">
                                        <span class="inline-flex items-center rounded-md bg-[#f97316]/12 px-2 py-0.5 text-[11px] font-semibold text-[#c2410c] dark:bg-[#f97316]/18 dark:text-[#fdba74]">
                                            In your list
                                        </span>
                                    </template>
                                    <span class="text-[11px] font-medium text-[#7b8a82] dark:text-[#8e8c84]"
                                          x-text="item.format || 'TV'"></span>
                                </div>

                                <h2 class="line-clamp-2 font-display text-[15px] font-bold leading-snug text-[#172a37] transition-colors group-hover:text-[#0f766e] dark:text-[#f1efe9] dark:group-hover:text-[#2dd4bf] sm:text-base"
                                    x-text="item.title"></h2>

                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs font-medium text-[#6f7e75] dark:text-[#9c9a92]">
                                    <template x-if="item.genres && item.genres.length">
                                        <span x-text="item.genres.join(' · ')"></span>
                                    </template>
                                    <template x-if="item.score">
                                        <span class="tabular-nums">
                                            <span x-show="item.genres && item.genres.length">&middot; </span>&#9733; <span x-text="item.score"></span>
                                        </span>
                                    </template>
                                </div>
                            </div>

                            <span class="mt-1 flex-shrink-0 text-base text-[#84948a] transition group-hover:translate-x-0.5 group-hover:text-[#0f766e] dark:group-hover:text-[#2dd4bf] sm:mt-0" data-lucide="chevron-right"></span>
                        </a>
                    </div>
                </template>

                {{-- If all episodes today have already aired, place NOW marker at the bottom --}}
                <template x-if="nowDividerIndex === activeItems.length">
                    <div class="flex items-center gap-3 pt-4" aria-label="Current time marker">
                        <span class="inline-flex w-14 flex-shrink-0 items-center justify-center rounded-full bg-[#ea580c] px-2 py-0.5 font-mono text-[10px] font-bold text-white tabular-nums sm:w-16">NOW</span>
                        <div class="h-px flex-1 bg-[#ea580c]/75"></div>
                        <span class="font-mono text-[11px] font-semibold text-[#ea580c] dark:text-[#fb923c] tabular-nums"
                              x-text="formatClock(nowSec) + ' · All aired today'"></span>
                    </div>
                </template>
            </div>
        </template>

        {{-- Empty state --}}
        <template x-if="activeItems.length === 0">
            <div class="rounded-3xl border border-dashed border-[#dcd2bd] bg-white/70 px-6 py-12 text-center dark:border-[#2a2a2f] dark:bg-[#161618]/70">
                <p class="font-display text-base font-bold text-[#172a37] dark:text-[#f1efe9]">
                    <span x-show="filterMode === 'saved'">No anime from your list airs on this day</span>
                    <span x-show="filterMode === 'upcoming'">All episodes for this day have already aired</span>
                    <span x-show="filterMode === 'all'">No scheduled releases on this day</span>
                </p>
                <p class="mt-1 text-xs text-[#6f7e75] dark:text-[#9c9a92]">
                    <span x-show="filterMode === 'saved'">Bookmark or watch an anime to track its airing day here.</span>
                    <span x-show="filterMode !== 'saved'">Switch to another day or view all releases for this date.</span>
                </p>
                <button type="button" x-show="filterMode !== 'all'" @click="filterMode = 'all'"
                        class="mt-4 inline-flex items-center rounded-full bg-[#0f766e] px-4 py-2 text-xs font-semibold text-white transition hover:bg-[#115e59]">
                    Show all releases
                </button>
            </div>
        </template>
    </div>
</x-manga-layout>
