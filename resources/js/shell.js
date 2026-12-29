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
        meta.setAttribute('content', isDark ? '#0e0e0f' : '#0f766e');
    }

    return isDark;
}

function readUserHint() {
    try {
        const raw = localStorage.getItem('biblio_user_hint');
        if (!raw) return null;
        const parsed = JSON.parse(raw);
        return parsed && parsed.username ? parsed : null;
    } catch {
        return null;
    }
}

function mergeHistoryLists(existing, incoming, limit) {
    const map = new Map();
    for (const item of [...(existing || []), ...(incoming || [])]) {
        if (!item || !item.id) continue;
        const key = String(item.id);
        const prev = map.get(key);
        const ts = Number(item.updatedAt || 0);
        if (!prev || ts >= Number(prev.updatedAt || 0)) {
            map.set(key, { ...item, id: key });
        }
    }
    return Array.from(map.values())
        .sort((a, b) => Number(b.updatedAt || 0) - Number(a.updatedAt || 0))
        .slice(0, limit);
}

function mergeFavLists(existing, incoming, limit = 200) {
    const map = new Map();
    for (const item of [...(incoming || []), ...(existing || [])]) {
        if (!item || !item.id) continue;
        const key = String(item.id);
        if (map.has(key)) continue;
        map.set(key, { ...item, id: key });
        if (map.size >= limit) break;
    }
    return Array.from(map.values());
}

function libraryFingerprint(animeHist, mangaHist, animeFavs, mangaFavs) {
    const ah = (Array.isArray(animeHist) ? animeHist : []).map((i) => [
        String(i?.id || ''),
        String(i?.episodeId || ''),
        Number(i?.episodeNumber || 0),
        Math.floor(Number(i?.positionSec || 0)),
        Math.floor(Number(i?.durationSec || 0)),
        String(i?.server || ''),
        i?.audio === 'dub' ? 'dub' : 'sub',
        !!i?.finished,
    ]);
    const mh = (Array.isArray(mangaHist) ? mangaHist : []).map((i) => [
        String(i?.id || ''),
        String(i?.chapterId || ''),
        String(i?.chapterNumber || '0'),
        String(i?.source || 'MangaDex'),
        String(i?.language || 'id'),
        i?.readPath ? String(i.readPath) : '',
        Math.max(1, Number(i?.page || 1)),
        Math.max(0, Number(i?.totalPages || 0)),
    ]);
    const mapFav = (list) =>
        (Array.isArray(list) ? list : []).map((i) => [
            String(i?.id || ''),
            String(i?.title || ''),
            String(i?.status || 'Ongoing'),
            String(i?.format || ''),
        ]);
    return JSON.stringify([ah, mh, mapFav(animeFavs), mapFav(mangaFavs)]);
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
        openNavMenu: null,
        _navCloseTimer: null,
        profileMenuOpen: false,
        avatarModalOpen: false,
        avatarPreview: null,
        avatarSaving: false,
        avatarError: '',
        authUser: readUserHint(),
        authChecked: false,
        csrfToken: '',
        syncState: 'idle',
        _syncTimer: null,
        _pendingSyncMode: null,
        _lastSyncedFingerprint: null,
        _lastHydrateAt: 0,
        _hydrating: false,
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

            this.hydrateAccount();

            window.addEventListener('biblio:auth-updated', (ev) => {
                const detail = ev?.detail || {};
                if (detail.checked) {
                    this.authUser = detail.user || null;
                    if (detail.csrfToken) this.csrfToken = detail.csrfToken;
                }
            });

            window.addEventListener('biblio:library-changed', (ev) => {
                this.animeHistory = safeReadJson('biblioanime_history');
                this.readingHistory = safeReadJson('bibliomanga_history');
                this.animeFavorites = safeReadJson('biblioanime_favs');
                this.favorites = safeReadJson('bibliomanga_favs');
                if (this.authUser) {
                    const mode = ev?.detail?.mode === 'replace' ? 'replace' : 'merge';
                    if (ev?.detail?.keepalive) {
                        const effectiveMode = this._pendingSyncMode === 'replace' ? 'replace' : mode;
                        this._pendingSyncMode = null;
                        clearTimeout(this._syncTimer);
                        this.syncToServer(effectiveMode, false, true);
                    } else {
                        this.scheduleSync(mode, !!ev?.detail?.immediate, !!ev?.detail?.fast);
                    }
                }
            });

            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden') {
                    if (this.authUser && this._pendingSyncMode) {
                        this.flushPendingSync(true);
                    }
                } else if (document.visibilityState === 'visible') {
                    if (!this._hydrating && (Date.now() - this._lastHydrateAt) >= 15000) {
                        this.hydrateAccount();
                    }
                }
            });
            window.addEventListener('pagehide', () => {
                if (this.authUser && this._pendingSyncMode) {
                    this.flushPendingSync(true);
                }
            });
            window.addEventListener('pageshow', (ev) => {
                if (ev?.persisted && !this._hydrating && (Date.now() - this._lastHydrateAt) >= 15000) {
                    this.hydrateAccount();
                }
            });
        },

        toggleTheme(event) {
            const nextMode = this.darkMode ? 'light' : 'dark';
            const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            if (reduceMotion || typeof document.startViewTransition !== 'function') {
                this.setTheme(nextMode);
                return;
            }

            let x = window.innerWidth / 2;
            let y = 0;
            const target = event?.currentTarget;
            if (target && typeof target.getBoundingClientRect === 'function') {
                const rect = target.getBoundingClientRect();
                if (rect.width > 0 && rect.height > 0) {
                    x = rect.left + rect.width / 2;
                    y = rect.top + rect.height / 2;
                }
            } else if (event && typeof event.clientX === 'number' && typeof event.clientY === 'number') {
                x = event.clientX;
                y = event.clientY;
            }

            const endRadius = Math.hypot(
                Math.max(x, window.innerWidth - x),
                Math.max(y, window.innerHeight - y)
            );

            try {
                const transition = document.startViewTransition(() => {
                    this.setTheme(nextMode);
                });

                transition.ready.then(() => {
                    document.documentElement.animate(
                        {
                            clipPath: [
                                `circle(0px at ${x}px ${y}px)`,
                                `circle(${endRadius}px at ${x}px ${y}px)`,
                            ],
                        },
                        {
                            duration: 540,
                            easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
                            pseudoElement: '::view-transition-new(root)',
                        }
                    );
                }).catch(() => {});
            } catch {
                this.setTheme(nextMode);
            }
        },

        onProfileClick() {
            if (this.authUser) {
                window.location.href = '/profile';
                return;
            }
            this.toggleProfileMenu();
        },

        toggleProfileMenu() {
            this.profileMenuOpen = !this.profileMenuOpen;
            if (this.profileMenuOpen) {
                this.animeHistory = safeReadJson('biblioanime_history');
                this.readingHistory = safeReadJson('bibliomanga_history');
                this.animeFavorites = safeReadJson('biblioanime_favs');
                this.favorites = safeReadJson('bibliomanga_favs');
                if (typeof window.renderLucideIcons === 'function') {
                    setTimeout(() => window.renderLucideIcons(), 0);
                }
            }
        },

        async hydrateAccount() {
            if (this._hydrating) return;
            this._hydrating = true;
            try {
                const res = await fetch('/account/me', {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) {
                    this.authChecked = true;
                    window.__biblioAuth = { user: this.authUser, csrfToken: this.csrfToken, checked: true };
                    window.dispatchEvent(new CustomEvent('biblio:auth-updated', { detail: window.__biblioAuth }));
                    return;
                }
                const data = await res.json();
                this.csrfToken = data.csrfToken || '';
                this.authChecked = true;

                if (data.authenticated && data.user) {
                    this.authUser = data.user;
                    safeWriteJson('biblio_user_hint', data.user);
                    window.__biblioAuth = { user: data.user, csrfToken: this.csrfToken, checked: true };
                    window.dispatchEvent(new CustomEvent('biblio:auth-updated', { detail: window.__biblioAuth }));

                    const cloud = data.library || {};
                    const localAnimeHist = safeReadJson('biblioanime_history');
                    const localMangaHist = safeReadJson('bibliomanga_history');
                    const localAnimeFavs = safeReadJson('biblioanime_favs');
                    const localMangaFavs = safeReadJson('bibliomanga_favs');

                    const mergedAnimeHist = mergeHistoryLists(cloud.animeHistory, localAnimeHist, 30);
                    const mergedMangaHist = mergeHistoryLists(cloud.mangaHistory, localMangaHist, 50);
                    const mergedAnimeFavs = mergeFavLists(cloud.animeFavorites, localAnimeFavs, 200);
                    const mergedMangaFavs = mergeFavLists(cloud.mangaFavorites, localMangaFavs, 200);

                    this.animeHistory = mergedAnimeHist;
                    this.readingHistory = mergedMangaHist;
                    this.animeFavorites = mergedAnimeFavs;
                    this.favorites = mergedMangaFavs;

                    safeWriteJson('biblioanime_history', mergedAnimeHist);
                    safeWriteJson('bibliomanga_history', mergedMangaHist);
                    safeWriteJson('biblioanime_favs', mergedAnimeFavs);
                    safeWriteJson('bibliomanga_favs', mergedMangaFavs);

                    window.dispatchEvent(new CustomEvent('biblio:library-synced'));

                    const cloudFp = libraryFingerprint(
                        cloud.animeHistory,
                        cloud.mangaHistory,
                        cloud.animeFavorites,
                        cloud.mangaFavorites
                    );
                    const mergedFp = libraryFingerprint(
                        mergedAnimeHist,
                        mergedMangaHist,
                        mergedAnimeFavs,
                        mergedMangaFavs
                    );
                    this._lastSyncedFingerprint = cloudFp;

                    if (mergedFp !== cloudFp || this._pendingSyncMode) {
                        const mode = this._pendingSyncMode === 'replace' ? 'replace' : 'merge';
                        this._pendingSyncMode = null;
                        clearTimeout(this._syncTimer);
                        this.syncToServer(mode, false);
                    } else {
                        this.syncState = 'synced';
                    }
                } else {
                    this.authUser = null;
                    try {
                        localStorage.removeItem('biblio_user_hint');
                    } catch {
                        // Ignore
                    }
                    window.__biblioAuth = { user: null, csrfToken: this.csrfToken, checked: true };
                    window.dispatchEvent(new CustomEvent('biblio:auth-updated', { detail: window.__biblioAuth }));
                }
            } catch {
                this.authChecked = true;
                window.__biblioAuth = { user: this.authUser, csrfToken: this.csrfToken, checked: true };
                window.dispatchEvent(new CustomEvent('biblio:auth-updated', { detail: window.__biblioAuth }));
            } finally {
                this._hydrating = false;
                this._lastHydrateAt = Date.now();
            }
        },

        scheduleSync(mode = 'merge', immediate = false, fast = false) {
            if (!this.authUser) return;
            // Preserve 'replace' if any deletion was queued before debounce fires.
            if (this._pendingSyncMode !== 'replace') {
                this._pendingSyncMode = mode;
            }
            clearTimeout(this._syncTimer);
            if (immediate) {
                this.flushPendingSync(false);
                return;
            }
            const delayMs = (this._pendingSyncMode === 'replace' || fast) ? 2000 : 10000;
            this._syncTimer = setTimeout(() => this.flushPendingSync(false), delayMs);
        },

        flushPendingSync(useKeepalive = false) {
            const mode = this._pendingSyncMode || 'merge';
            this._pendingSyncMode = null;
            clearTimeout(this._syncTimer);
            return this.syncToServer(mode, false, useKeepalive);
        },

        async syncToServer(mode = 'merge', notify = false, useKeepalive = false) {
            if (!this.authUser) return;
            if (!this.csrfToken) {
                // Hydrate is still in-flight: queue mode so hydrateAccount() flushes once CSRF arrives.
                if (this._pendingSyncMode !== 'replace') {
                    this._pendingSyncMode = mode;
                }
                return;
            }
            const animeHistory = safeReadJson('biblioanime_history');
            const mangaHistory = safeReadJson('bibliomanga_history');
            const animeFavorites = safeReadJson('biblioanime_favs');
            const mangaFavorites = safeReadJson('bibliomanga_favs');
            const fp = libraryFingerprint(animeHistory, mangaHistory, animeFavorites, mangaFavorites);

            if (!notify && this._lastSyncedFingerprint !== null && fp === this._lastSyncedFingerprint) {
                this.syncState = 'synced';
                return;
            }

            if (useKeepalive) {
                this._lastSyncedFingerprint = fp;
            }

            this.syncState = 'syncing';
            let body = JSON.stringify({
                mode,
                animeHistory,
                mangaHistory,
                animeFavorites,
                mangaFavorites,
            });
            // Fetch keepalive enforces a 64 KiB body limit; trim to histories on merge
            // (server preserves existing favorites during merge).
            if (useKeepalive && mode === 'merge' && new Blob([body]).size > 56000) {
                body = JSON.stringify({
                    mode: 'merge',
                    animeHistory,
                    mangaHistory,
                });
            }

            try {
                const res = await fetch('/account/sync', {
                    method: 'POST',
                    credentials: 'same-origin',
                    keepalive: useKeepalive,
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body,
                });
                if (!res.ok) {
                    if (useKeepalive) this._lastSyncedFingerprint = null;
                    this.syncState = 'error';
                    if (notify) this.showDataStatus('Could not sync to your account.', 'error');
                    return;
                }
                const data = await res.json();
                if (data.library) {
                    this.animeHistory = data.library.animeHistory || [];
                    this.readingHistory = data.library.mangaHistory || [];
                    this.animeFavorites = data.library.animeFavorites || [];
                    this.favorites = data.library.mangaFavorites || [];
                    safeWriteJson('biblioanime_history', this.animeHistory);
                    safeWriteJson('bibliomanga_history', this.readingHistory);
                    safeWriteJson('biblioanime_favs', this.animeFavorites);
                    safeWriteJson('bibliomanga_favs', this.favorites);
                    this._lastSyncedFingerprint = libraryFingerprint(
                        this.animeHistory,
                        this.readingHistory,
                        this.animeFavorites,
                        this.favorites
                    );
                    window.dispatchEvent(new CustomEvent('biblio:library-synced'));
                } else {
                    this._lastSyncedFingerprint = fp;
                }
                this.syncState = 'synced';
                if (notify) this.showDataStatus('Synced to your account.');
            } catch {
                if (useKeepalive) this._lastSyncedFingerprint = null;
                this.syncState = 'error';
                if (notify) this.showDataStatus('Could not sync to your account.', 'error');
            }
        },

        async logoutAccount() {
            try {
                if (this._pendingSyncMode) {
                    await this.flushPendingSync(true);
                }
                await fetch('/logout', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken,
                        Accept: 'application/json',
                    },
                });
            } catch {
                // Continue cleanup
            }
            this.authUser = null;
            this.profileMenuOpen = false;
            try {
                localStorage.removeItem('biblio_user_hint');
            } catch {
                // Ignore
            }
            window.location.reload();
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

        openAvatarModal() {
            if (!this.authUser) return;
            this.profileMenuOpen = false;
            this.avatarPreview = this.authUser.avatarUrl || null;
            this.avatarError = '';
            this.avatarModalOpen = true;
            if (typeof window.renderLucideIcons === 'function') {
                setTimeout(() => window.renderLucideIcons(), 0);
            }
        },

        onAvatarFilePicked(event) {
            const input = event?.target;
            const file = input?.files?.[0];
            if (input) input.value = '';
            if (!file) return;

            this.avatarError = '';
            const type = (file.type || '').toLowerCase();
            if (!['image/jpeg', 'image/png', 'image/webp', 'image/gif'].includes(type)) {
                this.avatarError = 'Please select a JPG, PNG, or WebP image.';
                return;
            }

            const url = URL.createObjectURL(file);
            const img = new window.Image();
            img.onload = () => {
                try {
                    const size = 192;
                    const minSide = Math.min(img.width, img.height);
                    const sx = Math.floor((img.width - minSide) / 2);
                    const sy = Math.floor((img.height - minSide) / 2);

                    const canvas = document.createElement('canvas');
                    canvas.width = size;
                    canvas.height = size;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(img, sx, sy, minSide, minSide, 0, 0, size, size);

                    let dataUrl = canvas.toDataURL('image/webp', 0.85);
                    if (!dataUrl.startsWith('data:image/webp')) {
                        dataUrl = canvas.toDataURL('image/jpeg', 0.85);
                    }
                    this.avatarPreview = dataUrl;
                } catch {
                    this.avatarError = 'Could not process image.';
                } finally {
                    URL.revokeObjectURL(url);
                }
            };
            img.onerror = () => {
                URL.revokeObjectURL(url);
                this.avatarError = 'Invalid or unreadable image file.';
            };
            img.src = url;
        },

        async saveAvatar(remove = false) {
            if (!this.authUser || this.avatarSaving) return;
            this.avatarSaving = true;
            this.avatarError = '';

            try {
                const res = await fetch('/account/avatar', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                    },
                    body: JSON.stringify({
                        avatar: remove ? null : (this.avatarPreview || null),
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.avatarError = data.error || data.message || 'Failed to update photo.';
                    return;
                }

                this.authUser = { ...this.authUser, avatarUrl: data.avatarUrl || null };
                safeWriteJson('biblio_user_hint', this.authUser);
                window.__biblioAuth = { user: this.authUser, csrfToken: this.csrfToken, checked: true };
                window.dispatchEvent(new CustomEvent('biblio:auth-updated', { detail: window.__biblioAuth }));
                this.avatarPreview = this.authUser.avatarUrl;
                this.avatarModalOpen = false;
            } catch {
                this.avatarError = 'Network error. Please try again.';
            } finally {
                this.avatarSaving = false;
            }
        },

        openNavDropdown(name) {
            clearTimeout(this._navCloseTimer);
            this.openNavMenu = name;
        },

        scheduleCloseNavDropdown(name) {
            clearTimeout(this._navCloseTimer);
            this._navCloseTimer = setTimeout(() => {
                if (this.openNavMenu === name) {
                    this.openNavMenu = null;
                }
            }, 120);
        },

        toggleNavDropdown(name) {
            clearTimeout(this._navCloseTimer);
            this.openNavMenu = this.openNavMenu === name ? null : name;
        },

        closeAllModals() {
            this.favModalOpen = false;
            this.historyModalOpen = false;
            this.settingsModalOpen = false;
            clearTimeout(this._navCloseTimer);
            this.openNavMenu = null;
            this.profileMenuOpen = false;
            this.avatarModalOpen = false;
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
            this.scheduleSync('replace');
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
            this.scheduleSync('replace');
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
            this.scheduleSync('replace', true);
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
            this.scheduleSync('replace', true);
        },

        removeHistory(mangaId) {
            this.readingHistory = this.readingHistory.filter((h) => h.id !== mangaId);
            safeWriteJson('bibliomanga_history', this.readingHistory);
            this.scheduleSync('replace');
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
            this.scheduleSync('replace', true);
        },

        removeAnimeHistory(animeId) {
            this.animeHistory = this.animeHistory.filter((h) => h.id !== animeId);
            safeWriteJson('biblioanime_history', this.animeHistory);
            this.scheduleSync('replace');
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
                    Math.max(0, Math.floor((item.positionSec || 0) - 5)) +
                    (item.server ? '&server=' + encodeURIComponent(item.server) : '') +
                    (item.audio === 'dub' ? '&audio=dub' : '')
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
                this.scheduleSync('merge', true);
            } catch {
                this.showDataStatus('Invalid backup file.', 'error');
            } finally {
                if (event?.target) event.target.value = '';
            }
        },
    };
}
