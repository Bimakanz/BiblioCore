const NO_COVER_SVG =
    "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 120 160'%3E%3Crect width='120' height='160' fill='%231c2834'/%3E%3Ctext x='60' y='84' text-anchor='middle' fill='%238c9eab' font-family='sans-serif' font-size='12' font-weight='700'%3ENo Cover%3C/text%3E%3C/svg%3E";

function safeReadJson(key, fallback = []) {
    try {
        const raw = localStorage.getItem(key);
        if (!raw) return fallback;
        const parsed = JSON.parse(raw);
        return Array.isArray(parsed) ? parsed : fallback;
    } catch {
        return fallback;
    }
}

function safeWriteJson(key, value) {
    try {
        localStorage.setItem(key, JSON.stringify(value));
    } catch {
        // Ignore quota / privacy-mode errors
    }
}

function applyTheme(mode) {
    const prefersDark =
        typeof window !== 'undefined' &&
        window.matchMedia &&
        window.matchMedia('(prefers-color-scheme: dark)').matches;
    const isDark = mode === 'dark' || (mode === 'system' && prefersDark);
    document.documentElement.classList.toggle('dark', isDark);

    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
        meta.setAttribute('content', isDark ? '#0e1419' : '#0f766e');
    }

    return isDark;
}

export function biblioShell(isAnimeMode = false) {
    const storedTheme = (() => {
        try {
            const v = localStorage.getItem('biblio_theme');
            return v === 'dark' || v === 'light' || v === 'system' ? v : 'light';
        } catch {
            return 'light';
        }
    })();

    return {
        noCoverSvg: NO_COVER_SVG,
        isAnimeMode: !!isAnimeMode,
        favorites: safeReadJson('bibliomanga_favs'),
        animeFavorites: safeReadJson('biblioanime_favs'),
        favTab: isAnimeMode ? 'anime' : 'manga',
        favModalOpen: false,
        readingHistory: safeReadJson('bibliomanga_history'),
        animeHistory: safeReadJson('biblioanime_history'),
        historyModalOpen: false,
        settingsModalOpen: false,
        moreMenuOpen: false,
        themeMode: storedTheme,
        darkMode: applyTheme(storedTheme),
        confirmClearHistory: false,
        confirmClearFavs: false,
        dataStatusMsg: '',
        dataStatusType: 'ok',
        _confirmTimers: {},

        init() {
            this.darkMode = applyTheme(this.themeMode);
            if (window.matchMedia) {
                const mq = window.matchMedia('(prefers-color-scheme: dark)');
                const onChange = () => {
                    if (this.themeMode === 'system') {
                        this.darkMode = applyTheme('system');
                    }
                };
                if (mq.addEventListener) {
                    mq.addEventListener('change', onChange);
                }
            }
        },

        setTheme(mode) {
            const valid = mode === 'dark' || mode === 'light' || mode === 'system' ? mode : 'light';
            this.themeMode = valid;
            this.darkMode = applyTheme(valid);
            try {
                localStorage.setItem('biblio_theme', valid);
            } catch {
                // Ignore storage errors
            }
        },

        setDarkMode(on) {
            this.setTheme(on ? 'dark' : 'light');
        },

        get visibleFavorites() {
            return this.favTab === 'anime' ? this.animeFavorites : this.favorites;
        },

        get totalFavoritesCount() {
            return this.favorites.length + this.animeFavorites.length;
        },

        get visibleHistory() {
            return this.isAnimeMode ? this.animeHistory : this.readingHistory;
        },

        openFavorites() {
            this.favorites = safeReadJson('bibliomanga_favs');
            this.animeFavorites = safeReadJson('biblioanime_favs');
            this.favTab = this.isAnimeMode ? 'anime' : 'manga';
            this.favModalOpen = true;
        },

        openHistory() {
            if (this.isAnimeMode) {
                this.loadAnimeHistory();
            } else {
                this.loadHistory();
            }
            this.historyModalOpen = true;
        },

        closeAllModals() {
            this.favModalOpen = false;
            this.historyModalOpen = false;
            this.settingsModalOpen = false;
            this.moreMenuOpen = false;
        },

        toggleFav(manga) {
            if (!manga || !manga.id) return;
            const idx = this.favorites.findIndex((f) => f.id === manga.id);
            if (idx >= 0) {
                this.favorites.splice(idx, 1);
            } else {
                this.favorites.unshift({
                    id: manga.id,
                    title: manga.title,
                    coverUrl: manga.coverUrl || '',
                    status: manga.status || 'Ongoing',
                });
            }
            safeWriteJson('bibliomanga_favs', this.favorites);
        },

        isFav(id) {
            return this.favorites.some((f) => f.id === id);
        },

        toggleAnimeFav(anime) {
            if (!anime || !anime.id) return;
            const idx = this.animeFavorites.findIndex((f) => f.id === anime.id);
            if (idx >= 0) {
                this.animeFavorites.splice(idx, 1);
            } else {
                this.animeFavorites.unshift({
                    id: anime.id,
                    title: anime.title,
                    coverUrl: anime.coverUrl || '',
                    status: anime.status || 'Ongoing',
                    format: anime.format || 'TV',
                });
            }
            safeWriteJson('biblioanime_favs', this.animeFavorites);
        },

        isAnimeFav(id) {
            return this.animeFavorites.some((f) => f.id === id);
        },

        removeVisibleFav(item) {
            if (this.favTab === 'anime') {
                this.toggleAnimeFav(item);
            } else {
                this.toggleFav(item);
            }
        },

        clearFavorites() {
            this.favorites = [];
            this.animeFavorites = [];
            try {
                localStorage.removeItem('bibliomanga_favs');
                localStorage.removeItem('biblioanime_favs');
            } catch {
                // Ignore
            }
        },

        requestClearFavs() {
            if (!this.confirmClearFavs) {
                this.confirmClearFavs = true;
                clearTimeout(this._confirmTimers.favs);
                this._confirmTimers.favs = setTimeout(() => {
                    this.confirmClearFavs = false;
                }, 4000);
                return;
            }
            clearTimeout(this._confirmTimers.favs);
            this.confirmClearFavs = false;
            this.clearFavorites();
            this.showDataStatus('All favorites cleared.');
        },

        loadHistory() {
            this.readingHistory = safeReadJson('bibliomanga_history');
        },

        clearHistory() {
            this.readingHistory = [];
            try {
                localStorage.removeItem('bibliomanga_history');
            } catch {
                // Ignore
            }
        },

        removeHistory(mangaId) {
            this.readingHistory = this.readingHistory.filter((h) => h.id !== mangaId);
            safeWriteJson('bibliomanga_history', this.readingHistory);
        },

        loadAnimeHistory() {
            this.animeHistory = safeReadJson('biblioanime_history');
        },

        clearAnimeHistory() {
            this.animeHistory = [];
            try {
                localStorage.removeItem('biblioanime_history');
            } catch {
                // Ignore
            }
        },

        removeAnimeHistory(animeId) {
            this.animeHistory = this.animeHistory.filter((h) => h.id !== animeId);
            safeWriteJson('biblioanime_history', this.animeHistory);
        },

        requestClearAllHistory() {
            if (!this.confirmClearHistory) {
                this.confirmClearHistory = true;
                clearTimeout(this._confirmTimers.history);
                this._confirmTimers.history = setTimeout(() => {
                    this.confirmClearHistory = false;
                }, 4000);
                return;
            }
            clearTimeout(this._confirmTimers.history);
            this.confirmClearHistory = false;
            this.clearHistory();
            this.clearAnimeHistory();
            this.showDataStatus('All history cleared.');
        },

        clearVisibleHistory() {
            if (!this.confirmClearHistory) {
                this.confirmClearHistory = true;
                clearTimeout(this._confirmTimers.history);
                this._confirmTimers.history = setTimeout(() => {
                    this.confirmClearHistory = false;
                }, 4000);
                return;
            }
            clearTimeout(this._confirmTimers.history);
            this.confirmClearHistory = false;
            if (this.isAnimeMode) {
                this.clearAnimeHistory();
            } else {
                this.clearHistory();
            }
        },

        removeHistoryItem(item) {
            if (this.isAnimeMode) {
                this.removeAnimeHistory(item.id);
            } else {
                this.removeHistory(item.id);
            }
        },

        continueHref(item) {
            if (!item) return '/';
            if (item.episodeId !== undefined || item.episodeNumber !== undefined) {
                return (
                    '/anime/' +
                    item.id +
                    '/watch?ep=' +
                    encodeURIComponent(item.episodeId || '') +
                    '&n=' +
                    encodeURIComponent(item.episodeNumber || 1) +
                    '&t=' +
                    Math.max(0, Math.floor((item.positionSec || 0) - 5))
                );
            }
            let url =
                '/manga/' +
                item.id +
                '/chapter/' +
                item.chapterId +
                '?ch=' +
                encodeURIComponent(item.chapterNumber || '') +
                '&source=' +
                encodeURIComponent(item.source || 'MangaDex');
            if (item.language) url += '&lang=' + encodeURIComponent(item.language);
            if (item.page && Number(item.page) > 1) {
                url += '&pg=' + encodeURIComponent(Math.floor(Number(item.page)));
            }
            if (item.readPath) {
                try {
                    url += '&p=' + encodeURIComponent(btoa(item.readPath));
                } catch {
                    // Ignore btoa errors
                }
            }
            return url;
        },

        historyHref(item) {
            return this.continueHref(item);
        },

        fmtTime(sec) {
            sec = Math.max(0, Math.floor(sec || 0));
            const h = Math.floor(sec / 3600);
            const m = Math.floor((sec % 3600) / 60);
            const s = sec % 60;
            const mm = h > 0 ? String(m).padStart(2, '0') : String(m);
            const ss = String(s).padStart(2, '0');
            return h > 0 ? h + ':' + mm + ':' + ss : mm + ':' + ss;
        },

        showDataStatus(msg, type = 'ok') {
            this.dataStatusMsg = msg;
            this.dataStatusType = type;
            clearTimeout(this._confirmTimers.status);
            this._confirmTimers.status = setTimeout(() => {
                this.dataStatusMsg = '';
            }, 4000);
        },

        exportLocalData() {
            const payload = {
                app: 'BiblioCore',
                version: 1,
                exportedAt: new Date().toISOString(),
                data: {
                    bibliomanga_favs: safeReadJson('bibliomanga_favs'),
                    biblioanime_favs: safeReadJson('biblioanime_favs'),
                    bibliomanga_history: safeReadJson('bibliomanga_history'),
                    biblioanime_history: safeReadJson('biblioanime_history'),
                },
            };
            const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            const date = new Date().toISOString().slice(0, 10);
            a.href = url;
            a.download = `bibliocore-backup-${date}.json`;
            document.body.appendChild(a);
            a.click();
            a.remove();
            URL.revokeObjectURL(url);
            this.showDataStatus('Backup exported successfully.');
        },

        async importLocalData(event) {
            const file = event?.target?.files?.[0];
            if (!file) return;
            try {
                const text = await file.text();
                const parsed = JSON.parse(text);
                const src = parsed?.data || parsed;
                if (!src || typeof src !== 'object') {
                    throw new Error('Invalid backup format');
                }
                const mergeById = (existing, incoming) => {
                    if (!Array.isArray(incoming)) return existing;
                    const map = new Map();
                    for (const item of [...incoming, ...existing]) {
                        if (item && item.id && !map.has(item.id)) {
                            map.set(item.id, item);
                        }
                    }
                    return Array.from(map.values()).slice(0, 200);
                };

                if (Array.isArray(src.bibliomanga_favs)) {
                    this.favorites = mergeById(this.favorites, src.bibliomanga_favs);
                    safeWriteJson('bibliomanga_favs', this.favorites);
                }
                if (Array.isArray(src.biblioanime_favs)) {
                    this.animeFavorites = mergeById(this.animeFavorites, src.biblioanime_favs);
                    safeWriteJson('biblioanime_favs', this.animeFavorites);
                }
                if (Array.isArray(src.bibliomanga_history)) {
                    this.readingHistory = mergeById(this.readingHistory, src.bibliomanga_history);
                    safeWriteJson('bibliomanga_history', this.readingHistory);
                }
                if (Array.isArray(src.biblioanime_history)) {
                    this.animeHistory = mergeById(this.animeHistory, src.biblioanime_history);
                    safeWriteJson('biblioanime_history', this.animeHistory);
                }
                this.showDataStatus('Backup imported and merged.');
            } catch {
                this.showDataStatus('Invalid backup file.', 'error');
            } finally {
                if (event?.target) event.target.value = '';
            }
        },
    };
}
