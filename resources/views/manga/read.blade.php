<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ch. {{ $currentChapter['chapter'] }} — {{ $manga['title'] }} | BiblioManga</title>

    {{-- Animated site icon. The ICO is the static fallback for Safari. --}}
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/gif" href="{{ asset('favicon.gif') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        [x-cloak] { display: none !important; }
        body { background-color: #08090a; color: #e2e8f0; }
        .reader-scroll::-webkit-scrollbar { width: 5px; }
        .reader-scroll::-webkit-scrollbar-track { background: #16181d; }
        .reader-scroll::-webkit-scrollbar-thumb { background: #0f766e; border-radius: 9999px; }
        .tap-zone { touch-action: manipulation; -webkit-tap-highlight-color: transparent; }
        .reader-range { accent-color: #2dd4bf; }
    </style>
</head>
<body x-data="{
        mangaId: @js($manga['id']),
        mangaTitle: @js($manga['title']),
        mangaCoverUrl: @js($manga['coverUrl']),
        mode: localStorage.getItem('reader_mode') || 'paged',
        quality: localStorage.getItem('reader_quality') || 'hd',
        handMode: localStorage.getItem('reader_hand_mode') || 'right', // 'right' (default) or 'left'
        currentPage: 1,
        _lastMangaSyncEmitAt: 0,
        _lastMangaSyncChapter: '',
        _lastMangaSyncPage: 0,
        pages: @js($pages),
        totalPages: {{ $totalPages }},
        currentChapter: @js($currentChapter),
        prevChapter: @js($prevChapter),
        nextChapter: @js($nextChapter),
        chapters: @js($sameLangChapters),
        chaptersUrl: @js(route('manga.chapters.json', ['id' => $manga['id']]) . '?lang=' . ($currentChapter['language'] ?? 'en')),
        chaptersLoading: false,
        chaptersTries: 0,
        autoContinueWhenLoaded: false,
        latestChapNum: {{ !empty($sameLangChapters[0]['chapter']) ? (int)$sameLangChapters[0]['chapter'] : (count($sameLangChapters) ?: 1) }},
        prefetchedNextChapter: null,
        prefetchedPrevChapter: null,
        progress: 0,
        showMenu: false,
        showChapterList: false,
        showComments: false,
        chapterQuery: '',
        chapterSortAsc: false,
        chapterLoading: false,
        chapterLimit: 60,
        autoNextArmed: false,
        autoNextDone: false,
        bottomSince: 0,
        isFullscreen: false,
        toastOpen: false,
        toastMsg: '',
        restoringPage: null,
        _restoreTimer: null,
        _saveHistTimer: null,
        
        init() {
            this.totalPages = this.pages.length;
            this.fillAdjacentFromList();
            this.restoreInitialPage();
            // Opening straight from history lands on a chapter whose shared
            // chapter-list cache may have expired. Without a list there is no
            // next/prev, and the reader wrongly claims the series ended.
            // Hydrate it asynchronously and re-derive the neighbours.
            this.loadChaptersIfEmpty();
            this.saveHistory({ onInit: true });
            this.preloadUpcomingPages();

            // Flush exact page on tab close / back navigation
            window.addEventListener('pagehide', () => this.saveHistory({ keepalive: true }));
            document.addEventListener('visibilitychange', () => {
                if (document.hidden) this.saveHistory({ keepalive: true });
            });

            // Cancel webtoon scroll-pin as soon as the user manually scrolls or interacts
            const cancelRestore = () => {
                if (this.restoringPage !== null) {
                    this.restoringPage = null;
                    clearTimeout(this._restoreTimer);
                }
            };
            window.addEventListener('wheel', cancelRestore, { passive: true });
            window.addEventListener('touchmove', cancelRestore, { passive: true });
            window.addEventListener('keydown', cancelRestore, { passive: true });

            // Silently prefetch next chapter in background for 0-delay instant reading
            setTimeout(() => {
                this.prefetchAdjacentChapters();
            }, 600);
        },

        restoreInitialPage() {
            const maxPg = Math.max(1, this.totalPages || this.pages.length || 1);
            let target = 1;
            try {
                const params = new URLSearchParams(window.location.search);
                const rawPg = params.get('pg');
                if (rawPg !== null && rawPg !== '') {
                    const parsed = parseInt(rawPg, 10);
                    if (!isNaN(parsed) && parsed >= 1) {
                        target = Math.min(maxPg, parsed);
                    }
                } else {
                    const hist = JSON.parse(localStorage.getItem('bibliomanga_history') || '[]');
                    const match = hist.find(h =>
                        h && String(h.id) === String(this.mangaId) &&
                        (String(h.chapterId || '') === String(this.currentChapter.id || '') ||
                         (h.chapterNumber && String(h.chapterNumber) === String(this.currentChapter.chapter)))
                    );
                    if (match && match.page && Number(match.page) > 1) {
                        target = Math.min(maxPg, parseInt(match.page, 10) || 1);
                    }
                }
            } catch (e) {}

            this.currentPage = target;
            if (this.mode === 'webtoon' && target > 1) {
                this.pinWebtoonToPage(target);
            }
        },

        pinWebtoonToPage(targetPage) {
            const target = Math.max(1, Math.min(this.totalPages || 1, parseInt(targetPage, 10) || 1));
            this.restoringPage = target;
            clearTimeout(this._restoreTimer);
            this.$nextTick(() => {
                this.scrollToPage(target, true);
                setTimeout(() => {
                    if (this.restoringPage === target) this.scrollToPage(target, true);
                }, 150);
                setTimeout(() => {
                    if (this.restoringPage === target) this.scrollToPage(target, true);
                }, 500);
            });
            this._restoreTimer = setTimeout(() => {
                this.restoringPage = null;
            }, 2600);
        },

        scrollToPage(targetPage, instant = true) {
            const el = document.getElementById('manga-page-' + targetPage);
            if (el) {
                el.scrollIntoView({ behavior: instant ? 'instant' : 'smooth', block: 'start' });
            }
        },

        onWebtoonImageLoad(pageNum) {
            if (this.mode === 'webtoon' && this.restoringPage !== null && pageNum <= this.restoringPage) {
                this.scrollToPage(this.restoringPage, true);
            }
        },

        scheduleSaveHistory() {
            clearTimeout(this._saveHistTimer);
            this._saveHistTimer = setTimeout(() => {
                this.saveHistory();
            }, 350);
        },

        // Some cached chapter sets arrive without prev/next metadata. Derive
        // them from the embedded chapter list so tap/scroll mode can always
        // advance to the next chapter.
        fillAdjacentFromList() {
            if (!Array.isArray(this.chapters) || !this.chapters.length) return;
            let idx = this.chapters.findIndex(c => c.id === this.currentChapter.id);
            // A history entry can carry an id that no longer exists (provider
            // reshuffle), so fall back to the chapter number.
            if (idx < 0 && this.currentChapter.chapter) {
                const num = parseFloat(this.currentChapter.chapter);
                if (!isNaN(num)) {
                    idx = this.chapters.findIndex(c => parseFloat(c.chapter) === num);
                    if (idx >= 0) {
                        const match = this.chapters[idx];
                        this.currentChapter = Object.assign({}, this.currentChapter, {
                            id: match.id,
                            provider: match.provider || this.currentChapter.provider,
                            chapter: match.chapter || this.currentChapter.chapter,
                        });
                    }
                }
            }
            if (idx < 0) return;
            // Descending list: index-1 is the newer chapter.
            if (!this.nextChapter && idx > 0) this.nextChapter = this.chapters[idx - 1];
            if (!this.prevChapter && idx < this.chapters.length - 1) this.prevChapter = this.chapters[idx + 1];
        },

        // Fetch the chapter list when the server rendered the reader without
        // one (cold/expired cache, direct link from history). Retries a few
        // times because the first aggregation may come back partial/empty.
        async loadChaptersIfEmpty() {
            if (this.chapters.length || this.chaptersLoading) {
                if (this.chapters.length) this.autoContinueWhenLoaded = false;
                return;
            }
            this.chaptersLoading = true;
            try {
                const res = await fetch(this.chaptersUrl, { headers: { Accept: 'application/json' } });
                if (res.ok) {
                    const data = await res.json();
                    const wanted = this.currentChapter.language || null;
                    let list = Array.isArray(data.chapters) ? data.chapters : [];
                    if (wanted) {
                        const sameLang = list.filter(c => (c.language || 'en') === wanted);
                        if (sameLang.length) list = sameLang;
                    }
                    if (list.length) {
                        this.chapters = list;
                        const latest = parseFloat(list[0].chapter);
                        if (!isNaN(latest)) this.latestChapNum = latest;
                        this.fillAdjacentFromList();
                        // The visitor explicitly tried to continue before the
                        // list was known: follow through now that it is.
                        if (this.autoContinueWhenLoaded && this.nextChapter) {
                            this.autoContinueWhenLoaded = false;
                            this.goToNextChapter();
                            return;
                        }
                        this.autoContinueWhenLoaded = false;
                        setTimeout(() => this.prefetchAdjacentChapters(), 400);
                    }
                }
            } catch (e) {}
            this.chaptersLoading = false;
            // Still nothing? Try again shortly (partial aggregation).
            if (!this.chapters.length && this.chaptersTries < 4) {
                this.chaptersTries++;
                setTimeout(() => this.loadChaptersIfEmpty(), 5000);
            }
        },

        saveHistory(opts = {}) {
            try {
                let hist = JSON.parse(localStorage.getItem('bibliomanga_history') || '[]');
                const prevEntry = hist.find(h => h && String(h.id) === String(this.mangaId));
                const chId = String(this.currentChapter.id || '');
                const pg = Math.max(1, parseInt(this.currentPage, 10) || 1);
                const nowMs = Date.now();
                if (opts.onInit && prevEntry
                    && String(prevEntry.chapterId || '') === chId
                    && Number(prevEntry.page || 1) === pg) {
                    this._lastMangaSyncChapter = chId;
                    this._lastMangaSyncPage = pg;
                    this._lastMangaSyncEmitAt = nowMs;
                    return;
                }
                hist = hist.filter(h => h && String(h.id) !== String(this.mangaId));
                hist.unshift({
                    id: String(this.mangaId),
                    title: this.mangaTitle,
                    coverUrl: this.mangaCoverUrl,
                    chapterId: this.currentChapter.id,
                    chapterNumber: this.currentChapter.chapter,
                    chapterTitle: this.currentChapter.title || '',
                    source: this.currentChapter.provider || 'MangaDex',
                    language: this.currentChapter.language || 'id',
                    readPath: this.currentChapter.readPath || null,
                    page: pg,
                    totalPages: Math.max(0, parseInt(this.totalPages || this.pages.length || 0, 10) || 0),
                    updatedAt: nowMs,
                    readAt: new Date().toLocaleDateString('en-US', { day: 'numeric', month: 'short' }) + ', ' + new Date().toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' })
                });
                if (hist.length > 50) hist = hist.slice(0, 50);
                localStorage.setItem('bibliomanga_history', JSON.stringify(hist));

                const dirty = chId !== this._lastMangaSyncChapter || pg !== this._lastMangaSyncPage;
                if (opts.onInit) {
                    this._lastMangaSyncChapter = chId;
                    this._lastMangaSyncPage = pg;
                    this._lastMangaSyncEmitAt = nowMs;
                    window.dispatchEvent(new CustomEvent('biblio:library-changed', {
                        detail: { kind: 'manga_history', mode: 'merge', fast: true }
                    }));
                } else if (opts.keepalive) {
                    if (dirty) {
                        this._lastMangaSyncChapter = chId;
                        this._lastMangaSyncPage = pg;
                        this._lastMangaSyncEmitAt = nowMs;
                        window.dispatchEvent(new CustomEvent('biblio:library-changed', {
                            detail: { kind: 'manga_history', mode: 'merge', keepalive: true }
                        }));
                    }
                } else if (dirty) {
                    const chapterChanged = this._lastMangaSyncChapter !== '' && chId !== this._lastMangaSyncChapter;
                    if (chapterChanged || (nowMs - this._lastMangaSyncEmitAt) >= 30000) {
                        this._lastMangaSyncChapter = chId;
                        this._lastMangaSyncPage = pg;
                        this._lastMangaSyncEmitAt = nowMs;
                        window.dispatchEvent(new CustomEvent('biblio:library-changed', {
                            detail: { kind: 'manga_history', mode: 'merge', fast: chapterChanged }
                        }));
                    }
                }
            } catch(e) {}
        },

        buildReadUrl(chap) {
            if (!chap) return null;
            let url = '/manga/' + this.mangaId + '/chapter/' + chap.id + '?ch=' + encodeURIComponent(chap.chapter || '0') + '&source=' + encodeURIComponent(chap.provider || 'MangaDex');
            if (chap.readPath) {
                try {
                    url += '&p=' + encodeURIComponent(btoa(chap.readPath));
                } catch(e) {}
            }
            return url;
        },

        showToast(msg) {
            // Disabled: toast notifications removed per user request
        },

        toggleHandMode() {
            this.handMode = (this.handMode === 'right') ? 'left' : 'right';
            localStorage.setItem('reader_hand_mode', this.handMode);
        },

        toggleMode() {
            this.setMode(this.mode === 'paged' ? 'webtoon' : 'paged');
        },

        setMode(newMode) {
            this.mode = newMode;
            localStorage.setItem('reader_mode', newMode);
            if (newMode === 'webtoon' && this.currentPage > 1) {
                this.pinWebtoonToPage(this.currentPage);
            } else if (newMode === 'paged') {
                this.restoringPage = null;
                window.scrollTo({ top: 0, behavior: 'instant' });
                this.preloadUpcomingPages();
            }
        },

        get filteredChapters() {
            let list = Array.isArray(this.chapters) ? this.chapters : [];
            const q = this.chapterQuery.trim().toLowerCase();
            if (q !== '') {
                list = list.filter(c => String(c.chapter || '').toLowerCase().includes(q)
                    || String(c.title || '').toLowerCase().includes(q));
            }
            return this.chapterSortAsc ? [...list].reverse() : list;
        },

        handleKeydown(e) {
            const tag = (e.target && e.target.tagName) ? e.target.tagName.toLowerCase() : '';
            if (tag === 'input' || tag === 'textarea' || tag === 'select' || (e.target && e.target.isContentEditable)) {
                if (e.key === 'Escape') {
                    e.target.blur();
                }
                return;
            }
            if (e.key === 'Escape') {
                if (this.showComments) {
                    this.showComments = false;
                } else if (this.showChapterList) {
                    this.showChapterList = false;
                } else if (this.showMenu) {
                    this.showMenu = false;
                }
                return;
            }
            if (this.showChapterList || this.showComments) return;
            if (e.key === 'ArrowRight' && this.mode === 'paged') {
                e.preventDefault();
                this.nextPage();
            } else if (e.key === 'ArrowLeft' && this.mode === 'paged') {
                e.preventDefault();
                this.prevPage();
            } else if (e.key === ']') {
                this.goToNextChapter();
            } else if (e.key === '[') {
                this.goToPrevChapter();
            } else if (e.key === 'm' || e.key === 'M') {
                this.toggleMode();
            } else if (e.key === 'c' || e.key === 'C') {
                this.showChapterList = !this.showChapterList;
            } else if (e.key === 'f' || e.key === 'F') {
                this.toggleFullscreen();
            }
        },

        jumpToPage(page) {
            const target = Math.max(1, Math.min(this.totalPages || 1, parseInt(page, 10) || 1));
            if (target === this.currentPage && this.mode === 'paged') return;
            this.currentPage = target;
            this.saveHistory();
            if (this.mode === 'webtoon') {
                this.restoringPage = null;
                this.scrollToPage(target, false);
                return;
            }
            if (window.scrollY > 0) {
                window.scrollTo({ top: 0, behavior: 'instant' });
            }
            this.preloadUpcomingPages();
        },

        toggleFullscreen() {
            if (!document.fullscreenElement) {
                document.documentElement.requestFullscreen().then(() => {
                    this.isFullscreen = true;
                }).catch(() => {});
            } else {
                document.exitFullscreen().then(() => {
                    this.isFullscreen = false;
                }).catch(() => {});
            }
        },

        scrollToTop() {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        updateProgress() {
            const h = document.documentElement,
                  b = document.body,
                  st = 'scrollTop',
                  sh = 'scrollHeight';
            const top = (h[st] || b[st]) || 0;
            const height = (h[sh] || b[sh]) || 0;
            this.progress = Math.min(100, Math.round((top / (height - h.clientHeight)) * 100)) || 0;

            // Webtoon mode: track current visible panel for precision resume,
            // and handle end-of-chapter auto-advance.
            if (this.mode !== 'webtoon') {
                this.bottomSince = 0;
                return;
            }

            if (this.restoringPage === null) {
                const panels = document.querySelectorAll('[data-page-num]');
                if (panels.length) {
                    const anchorY = window.innerHeight * 0.3;
                    let visiblePage = this.currentPage;
                    for (let i = 0; i < panels.length; i++) {
                        const rect = panels[i].getBoundingClientRect();
                        if (rect.top <= anchorY && rect.bottom > anchorY) {
                            visiblePage = parseInt(panels[i].getAttribute('data-page-num'), 10) || visiblePage;
                            break;
                        }
                        if (rect.top > anchorY) {
                            visiblePage = parseInt(panels[i].getAttribute('data-page-num'), 10) || visiblePage;
                            break;
                        }
                        visiblePage = parseInt(panels[i].getAttribute('data-page-num'), 10) || visiblePage;
                    }
                    if (visiblePage !== this.currentPage) {
                        this.currentPage = visiblePage;
                        this.scheduleSaveHistory();
                    }
                }
            }

            if (this.autoNextDone || this.restoringPage !== null) {
                this.bottomSince = 0;
                return;
            }
            const nearBottom = top + h.clientHeight >= height - 80;
            if (!this.nextChapter) {
                // No neighbour known yet (cold chapter-list cache). Keep the
                // reader from claiming the series ended; load the list and
                // continue once it is known.
                this.bottomSince = 0;
                if (nearBottom && !this.chaptersLoading) {
                    this.autoContinueWhenLoaded = true;
                    this.loadChaptersIfEmpty();
                }
                return;
            }
            if (!nearBottom) {
                this.bottomSince = 0;
                if (this.progress > 5) this.autoNextArmed = true;
                return;
            }
            if (!this.autoNextArmed) return;
            if (!this.bottomSince) {
                this.bottomSince = Date.now();
                return;
            }
            if (Date.now() - this.bottomSince >= 700) {
                this.autoNextDone = true;
                this.goToNextChapter();
            }
        },

        // Background Preload next 2-3 images for zero-delay page turning
        preloadUpcomingPages() {
            if (!this.pages || this.pages.length === 0) return;
            for (let i = 1; i <= 3; i++) {
                const targetIdx = this.currentPage - 1 + i;
                if (this.pages[targetIdx]) {
                    const img = new Image();
                    img.src = this.pages[targetIdx].proxyUrl;
                }
            }
        },

        // Background Prefetch adjacent chapter pages
        async prefetchAdjacentChapters() {
            if (this.nextChapter && !this.prefetchedNextChapter) {
                try {
                    let url = '/manga/' + this.mangaId + '/chapter/' + this.nextChapter.id + '/pages-json?ch=' + encodeURIComponent(this.nextChapter.chapter || '0') + '&source=' + encodeURIComponent(this.nextChapter.provider || 'MangaDex');
                    if (this.nextChapter.readPath) {
                        try {
                            url += '&p=' + encodeURIComponent(btoa(this.nextChapter.readPath));
                        } catch(e) {}
                    }
                    const res = await fetch(url);
                    if (res.ok) {
                        const data = await res.json();
                        if (data && data.pages && data.pages.length > 0) {
                            this.prefetchedNextChapter = data;
                            // Preload first 3 images into cache
                            data.pages.slice(0, 3).forEach(pg => {
                                const img = new Image();
                                img.src = pg.proxyUrl;
                            });
                        }
                    }
                } catch(e) {}
            }
        },

        // ZERO DELAY Chapter Transition (In-place state swap without page reload)
        applyChapterData(data) {
            this.restoringPage = null;
            clearTimeout(this._restoreTimer);
            this.pages = data.pages;
            this.totalPages = data.pages.length;
            this.currentPage = 1;
            this.currentChapter = data.currentChapter;
            this.nextChapter = data.nextChapter;
            this.prevChapter = data.prevChapter;
            this.fillAdjacentFromList();
            if (data.latestChapNum) {
                this.latestChapNum = data.latestChapNum;
            }
            this.prefetchedNextChapter = null;
            this.showChapterList = false;
            this.showComments = false;
            this.chapterLoading = false;
            window.dispatchEvent(new CustomEvent('biblio-episode-changed', {
                detail: { mediaType: 'manga', episodeKey: 'ch-' + (this.currentChapter?.chapter || this.currentChapter?.id || '') }
            }));
            // Re-arm the end-of-chapter trigger for the new chapter.
            this.autoNextArmed = false;
            this.autoNextDone = false;
            this.bottomSince = 0;

            // Push state URL
            const newUrl = this.buildReadUrl(this.currentChapter);
            if (newUrl) {
                window.history.pushState(null, '', newUrl);
            }
            document.title = 'Ch. ' + this.currentChapter.chapter + ' — ' + this.mangaTitle + ' | BiblioManga';

            this.saveHistory();
            window.scrollTo({ top: 0, behavior: 'instant' });

            // Preload next chapter and pages for ongoing zero-delay
            this.preloadUpcomingPages();
            setTimeout(() => {
                this.prefetchAdjacentChapters();
            }, 600);
        },

        async goToNextChapter() {
            if (!this.nextChapter || this.chapterLoading) {
                return;
            }

            // If already prefetched in RAM: INSTANT 0ms ZERO DELAY SWAP!
            if (this.prefetchedNextChapter && this.prefetchedNextChapter.pages && this.prefetchedNextChapter.pages.length > 0) {
                this.applyChapterData(this.prefetchedNextChapter);
                return;
            }

            this.chapterLoading = true;
            // In-place fast fetch
            try {
                let url = '/manga/' + this.mangaId + '/chapter/' + this.nextChapter.id + '/pages-json?ch=' + encodeURIComponent(this.nextChapter.chapter || '0') + '&source=' + encodeURIComponent(this.nextChapter.provider || 'MangaDex');
                if (this.nextChapter.readPath) {
                    try {
                        url += '&p=' + encodeURIComponent(btoa(this.nextChapter.readPath));
                    } catch(e) {}
                }
                const res = await fetch(url);
                if (res.ok) {
                    const data = await res.json();
                    this.applyChapterData(data);
                    return;
                }
            } catch(e) {}

            this.chapterLoading = false;
            window.location.href = this.buildReadUrl(this.nextChapter);
        },

        async goToPrevChapter() {
            if (!this.prevChapter || this.chapterLoading) {
                return;
            }
            this.chapterLoading = true;
            try {
                let url = '/manga/' + this.mangaId + '/chapter/' + this.prevChapter.id + '/pages-json?ch=' + encodeURIComponent(this.prevChapter.chapter || '0') + '&source=' + encodeURIComponent(this.prevChapter.provider || 'MangaDex');
                if (this.prevChapter.readPath) {
                    try {
                        url += '&p=' + encodeURIComponent(btoa(this.prevChapter.readPath));
                    } catch(e) {}
                }
                const res = await fetch(url);
                if (res.ok) {
                    const data = await res.json();
                    this.applyChapterData(data);
                    return;
                }
            } catch(e) {}

            this.chapterLoading = false;
            window.location.href = this.buildReadUrl(this.prevChapter);
        },

        // Jump to any chapter from the in-reader chapter list. Uses the same
        // zero-delay in-place swap as next/prev when the pages endpoint
        // responds, otherwise falls back to a normal navigation.
        async goToChapter(chap) {
            if (!chap || this.chapterLoading) return;
            if (chap.id === this.currentChapter.id) {
                this.showChapterList = false;
                return;
            }
            if (this.nextChapter && chap.id === this.nextChapter.id && this.prefetchedNextChapter) {
                this.applyChapterData(this.prefetchedNextChapter);
                return;
            }
            this.chapterLoading = true;
            try {
                let url = '/manga/' + this.mangaId + '/chapter/' + chap.id + '/pages-json?ch=' + encodeURIComponent(chap.chapter || '0') + '&source=' + encodeURIComponent(chap.provider || 'MangaDex');
                if (chap.readPath) {
                    try {
                        url += '&p=' + encodeURIComponent(btoa(chap.readPath));
                    } catch(e) {}
                }
                const res = await fetch(url);
                if (res.ok) {
                    const data = await res.json();
                    this.applyChapterData(data);
                    return;
                }
            } catch(e) {}
            this.chapterLoading = false;
            window.location.href = this.buildReadUrl(chap);
        },

        nextPage() {
            if (this.showMenu) {
                this.showMenu = false;
            }
            if (this.currentPage < this.totalPages) {
                this.currentPage++;
                this.saveHistory();
                if (window.scrollY > 0) {
                    window.scrollTo({ top: 0, behavior: 'instant' });
                }
                this.preloadUpcomingPages();
            } else if (this.nextChapter) {
                this.goToNextChapter();
            } else if (!this.chapters.length) {
                // Chapter list still unknown (opened from history on a cold
                // cache). Load it, then continue automatically.
                this.autoContinueWhenLoaded = true;
                this.loadChaptersIfEmpty();
            }
        },

        prevPage() {
            if (this.showMenu) {
                this.showMenu = false;
            }
            if (this.currentPage > 1) {
                this.currentPage--;
                this.saveHistory();
                if (window.scrollY > 0) {
                    window.scrollTo({ top: 0, behavior: 'instant' });
                }
            } else if (this.prevChapter) {
                this.goToPrevChapter();
            }
        }
      }"
      @fullscreenchange.window="isFullscreen = !!document.fullscreenElement"
      @scroll.window="updateProgress()"
      @keydown.window="handleKeydown($event)"
      class="min-h-screen bg-[#08090a] selection:bg-[#0f766e] selection:text-white antialiased">

    <!-- Thin Reading Progress Bar at the very top -->
    <div class="fixed top-0 left-0 right-0 z-40 h-1 bg-white/10 pointer-events-none">
        <div class="h-full bg-gradient-to-r from-[#0f766e] to-[#f97316] transition-all duration-150"
             :style="'width: ' + (mode === 'webtoon' ? progress : ((currentPage / totalPages) * 100)) + '%'"></div>
    </div>

    <!-- ==============================================
         OVERLAY CONTROLS (Tap center of screen to toggle)
         ============================================== -->

    <!-- 1. Top Context Header -->
    <header x-show="showMenu"
            x-cloak
            x-transition:enter="transition-[transform,opacity] ease-out duration-200"
            x-transition:enter-start="opacity-0 -translate-y-full"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition-[transform,opacity] ease-in duration-150"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 -translate-y-full"
            @click.stop
            class="fixed inset-x-0 top-0 z-50 border-b border-white/10 bg-[#111419]/95 backdrop-blur-md">
        <div class="mx-auto flex h-14 max-w-5xl items-center justify-between gap-3 px-3 sm:px-5">
            <div class="flex min-w-0 items-center gap-2.5">
                <a href="{{ route('manga.show', $manga['id']) }}"
                   aria-label="Back to manga details"
                   class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-lg text-white/80 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]">
                    <span class="text-lg" data-lucide="arrow-left"></span>
                </a>
                <div class="min-w-0">
                    <h1 class="truncate text-sm font-semibold text-white">{{ $manga['title'] }}</h1>
                    <div class="flex items-center gap-2 font-mono text-[11px] text-white/55 tabular-nums">
                        <span>Ch. <span x-text="currentChapter.chapter"></span></span>
                        <span class="rounded bg-white/10 px-1.5 py-0.25 text-[10px] font-semibold uppercase text-[#2dd4bf]"
                              x-text="(currentChapter.language || 'en').toUpperCase()"></span>
                        <span class="text-white/45">
                            Page <span x-text="currentPage"></span>/<span x-text="totalPages"></span>
                        </span>
                    </div>
                </div>
            </div>

            <div class="flex flex-shrink-0 items-center gap-1.5">
                <button type="button"
                        @click="showChapterList = true"
                        aria-label="Open chapter list"
                        :aria-expanded="showChapterList.toString()"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-white/10 bg-white/5 px-3 text-xs font-semibold text-white/90 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]">
                    <span class="text-base text-[#2dd4bf]" data-lucide="list"></span>
                    <span class="hidden sm:inline">Chapters</span>
                    <span class="font-mono text-[11px] text-white/55 tabular-nums" x-text="chapters.length"></span>
                </button>
                <a href="{{ route('manga.index') }}"
                   aria-label="Back to home catalog"
                   title="Home"
                   class="flex h-9 w-9 items-center justify-center rounded-lg text-white/75 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]">
                    <span class="text-lg" data-lucide="home"></span>
                </a>
            </div>
        </div>
    </header>

    <!-- 2. Right Floating Reading Tools Rail (Tools only, labeled, accessible) -->
    <aside x-show="showMenu"
           x-cloak
           x-transition:enter="transition-[transform,opacity] ease-out duration-200"
           x-transition:enter-start="opacity-0 translate-x-4"
           x-transition:enter-end="opacity-100 translate-x-0"
           x-transition:leave="transition-[transform,opacity] ease-in duration-150"
           x-transition:leave-start="opacity-100 translate-x-0"
           x-transition:leave-end="opacity-0 translate-x-4"
           @click.stop
           aria-label="Reading tools"
           class="fixed right-3 sm:right-5 top-1/2 -translate-y-1/2 z-50 flex flex-col items-stretch gap-1.5 rounded-2xl border border-white/10 bg-[#111419]/95 p-1.5 backdrop-blur-md shadow-2xl">

        <!-- Reading Mode: Paged vs Scroll -->
        <button type="button"
                @click="toggleMode()"
                :aria-label="mode === 'paged' ? 'Reading mode: Paged. Switch to vertical scroll' : 'Reading mode: Scroll. Switch to paged'"
                :aria-pressed="(mode === 'paged').toString()"
                :title="mode === 'paged' ? 'Paged mode (M to switch)' : 'Scroll mode (M to switch)'"
                class="flex w-14 flex-col items-center justify-center gap-1 rounded-xl border px-1.5 py-2 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]"
                :class="mode === 'paged' ? 'border-[#2dd4bf]/30 bg-[#0f766e]/25 text-[#2dd4bf]' : 'border-transparent text-white/75 hover:bg-white/10 hover:text-white'">
            <span class="text-[18px]" :data-lucide="mode === 'paged' ? 'book-open' : 'scroll-text'"></span>
            <span class="text-[10px] font-medium leading-none" x-text="mode === 'paged' ? 'Paged' : 'Scroll'"></span>
        </button>

        <!-- Hand / Tap Direction (Paged mode only) -->
        <button type="button"
                x-show="mode === 'paged'"
                @click="toggleHandMode()"
                :aria-label="handMode === 'left' ? 'Left-hand tap mode: tap left for next page' : 'Right-hand tap mode: tap right for next page'"
                :aria-pressed="(handMode === 'left').toString()"
                :title="handMode === 'left' ? 'Left-hand tap (Left = Next)' : 'Right-hand tap (Right = Next)'"
                class="flex w-14 flex-col items-center justify-center gap-1 rounded-xl border px-1.5 py-2 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]"
                :class="handMode === 'left' ? 'border-amber-400/35 bg-amber-500/15 text-amber-300' : 'border-transparent text-white/75 hover:bg-white/10 hover:text-white'">
            <span class="text-[18px]" data-lucide="hand"></span>
            <span class="font-mono text-[10px] font-medium leading-none" x-text="handMode === 'left' ? 'L-Tap' : 'R-Tap'"></span>
        </button>

        <div class="mx-2 h-px bg-white/10"></div>

        <!-- Fullscreen -->
        <button type="button"
                @click="toggleFullscreen()"
                :aria-label="isFullscreen ? 'Exit fullscreen' : 'Enter fullscreen'"
                :aria-pressed="isFullscreen.toString()"
                title="Fullscreen (F)"
                class="flex w-14 flex-col items-center justify-center gap-1 rounded-xl border px-1.5 py-2 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]"
                :class="isFullscreen ? 'border-[#2dd4bf]/30 bg-[#0f766e]/25 text-[#2dd4bf]' : 'border-transparent text-white/75 hover:bg-white/10 hover:text-white'">
            <span class="text-[18px]" :data-lucide="isFullscreen ? 'minimize' : 'maximize'"></span>
            <span class="text-[10px] font-medium leading-none" x-text="isFullscreen ? 'Exit' : 'Full'"></span>
        </button>
    </aside>

    <!-- 3. Bottom Navigation & Page Scrubber Dock -->
    <nav x-show="showMenu"
         x-cloak
         x-transition:enter="transition-[transform,opacity] ease-out duration-200"
         x-transition:enter-start="opacity-0 translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition-[transform,opacity] ease-in duration-150"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 translate-y-4"
         @click.stop
         aria-label="Chapter and page navigation"
         class="fixed bottom-4 sm:bottom-6 left-1/2 -translate-x-1/2 z-50 w-[calc(100%-1.5rem)] max-w-xl rounded-2xl border border-white/10 bg-[#111419]/95 p-3 backdrop-blur-md shadow-2xl">

        <!-- Row 1: Page Scrubber (Paged) or Scroll Progress (Webtoon) -->
        <div x-show="mode === 'paged' && totalPages > 1" class="mb-2.5 flex items-center gap-2.5 border-b border-white/10 pb-2.5">
            <button type="button"
                    @click="prevPage()"
                    :disabled="currentPage <= 1 && !prevChapter"
                    aria-label="Previous page"
                    class="flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-lg text-white/75 transition-colors hover:bg-white/10 hover:text-white disabled:cursor-not-allowed disabled:opacity-30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]">
                <span class="text-base" data-lucide="chevron-left"></span>
            </button>

            <input type="range"
                   min="1"
                   :max="Math.max(1, totalPages)"
                   :value="currentPage"
                   @input="jumpToPage($event.target.value)"
                   aria-label="Jump to page"
                   class="reader-range h-1.5 flex-1 cursor-pointer rounded-full bg-white/15" />

            <span class="min-w-[60px] text-right font-mono text-xs font-medium text-white/75 tabular-nums">
                <span x-text="currentPage"></span> / <span x-text="totalPages"></span>
            </span>

            <button type="button"
                    @click="nextPage()"
                    :disabled="currentPage >= totalPages && !nextChapter"
                    aria-label="Next page"
                    class="flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-lg text-white/75 transition-colors hover:bg-white/10 hover:text-white disabled:cursor-not-allowed disabled:opacity-30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]">
                <span class="text-base" data-lucide="chevron-right"></span>
            </button>
        </div>

        <div x-show="mode === 'webtoon'" class="mb-2.5 flex items-center gap-3 border-b border-white/10 pb-2.5">
            <span class="font-mono text-xs font-medium text-white/70 tabular-nums whitespace-nowrap">
                <span class="text-white" x-text="currentPage"></span> / <span x-text="totalPages"></span>
            </span>
            <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-white/10">
                <div class="h-full rounded-full bg-[#2dd4bf] transition-[width] duration-150" :style="'width: ' + progress + '%'"></div>
            </div>
            <span class="font-mono text-xs font-medium text-white/70 tabular-nums"><span x-text="progress"></span>%</span>
        </div>

        <!-- Row 2: Prev Chapter | Chapter Picker | Next Chapter -->
        <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2">
            <button type="button"
                    @click="goToPrevChapter()"
                    :disabled="!prevChapter || chapterLoading"
                    :aria-label="prevChapter ? ('Previous chapter: Chapter ' + prevChapter.chapter) : 'No previous chapter'"
                    :title="prevChapter ? ('Previous chapter ([): Ch. ' + prevChapter.chapter) : 'No previous chapter'"
                    class="flex h-10 items-center justify-center gap-1.5 rounded-xl border px-3 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]"
                    :class="prevChapter && !chapterLoading ? 'border-white/10 bg-white/5 text-white/90 hover:bg-white/12 hover:text-white cursor-pointer' : 'border-transparent bg-white/[0.03] text-white/25 cursor-not-allowed'">
                <span class="text-base" data-lucide="chevron-left"></span>
                <span class="truncate">
                    Prev<span x-show="prevChapter" class="hidden sm:inline font-mono text-white/60"> Ch. <span x-text="prevChapter ? prevChapter.chapter : ''"></span></span>
                </span>
            </button>

            <div class="flex items-center gap-1.5">
                <button type="button"
                        @click="showChapterList = true"
                        aria-label="Open chapter list"
                        class="flex h-10 items-center justify-center gap-1.5 rounded-xl border border-white/10 bg-white/[0.06] px-3.5 text-xs font-semibold text-white transition-colors hover:bg-white/12 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]">
                    <span class="font-mono tabular-nums">
                        Ch. <span x-text="currentChapter.chapter"></span>
                        <span class="text-white/40">/ <span x-text="latestChapNum"></span></span>
                    </span>
                    <span class="text-sm text-white/55" data-lucide="chevron-down"></span>
                </button>
                <button type="button"
                        @click="showComments = true; $dispatch('biblio-open-comments')"
                        aria-label="Chapter comments"
                        title="Chapter comments"
                        class="flex h-10 w-10 items-center justify-center rounded-xl border border-white/10 bg-white/[0.06] text-white/85 transition-colors hover:bg-white/12 hover:text-[#2dd4bf] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]">
                    <span class="text-[17px]" data-lucide="message-square"></span>
                </button>
            </div>

            <button type="button"
                    @click="goToNextChapter()"
                    :disabled="!nextChapter || chapterLoading"
                    :aria-label="nextChapter ? ('Next chapter: Chapter ' + nextChapter.chapter) : 'No next chapter'"
                    :title="nextChapter ? ('Next chapter (]): Ch. ' + nextChapter.chapter) : 'No next chapter'"
                    class="flex h-10 items-center justify-center gap-1.5 rounded-xl border px-3 text-xs font-semibold transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]"
                    :class="nextChapter && !chapterLoading ? 'border-[#0f766e] bg-[#0f766e] text-white hover:bg-[#115e59] cursor-pointer' : 'border-transparent bg-white/[0.03] text-white/25 cursor-not-allowed'">
                <span class="truncate">
                    <span x-show="chapterLoading">Loading...</span>
                    <span x-show="!chapterLoading">
                        Next<span x-show="nextChapter" class="hidden sm:inline font-mono text-white/80"> Ch. <span x-text="nextChapter ? nextChapter.chapter : ''"></span></span>
                    </span>
                </span>
                <span x-show="!chapterLoading" class="text-base" data-lucide="chevron-right"></span>
            </button>
        </div>
    </nav>

    <!-- Chapter Transition Loading Indicator (always visible when switching chapters) -->
    <div x-show="chapterLoading"
         x-cloak
         role="status"
         aria-live="polite"
         class="fixed top-6 left-1/2 z-[65] -translate-x-1/2 inline-flex items-center gap-2 rounded-full border border-white/15 bg-[#111419]/95 px-4 py-2 text-xs font-semibold text-white shadow-xl backdrop-blur-md">
        <span class="h-3.5 w-3.5 animate-spin rounded-full border-2 border-[#2dd4bf]/40 border-t-[#2dd4bf]"></span>
        <span>Loading chapter...</span>
    </div>

    <!-- 4b. In-Reader Chapter Comments Drawer (non-intrusive) -->
    <div x-show="showComments" x-cloak role="dialog" aria-modal="true" aria-label="Chapter comments" class="dark fixed inset-0 z-[72]">
        <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="showComments = false"></div>
        <aside class="absolute right-0 top-0 flex h-full w-full max-w-md flex-col border-l border-[#26323e] bg-[#151c23] text-[#edf2f6] shadow-2xl"
               x-transition:enter="transition-transform ease-out duration-200"
               x-transition:enter-start="translate-x-full"
               x-transition:enter-end="translate-x-0"
               x-transition:leave="transition-transform ease-in duration-150"
               x-transition:leave-start="translate-x-0"
               x-transition:leave-end="translate-x-full">
            <div class="flex items-center justify-between gap-2 border-b border-[#26323e] px-4 py-2.5">
                <p class="font-mono text-[11px] font-bold uppercase tracking-wider text-[#7f91a0]">
                    Ch. <span x-text="currentChapter.chapter"></span> Discussion
                </p>
                <button type="button" @click="showComments = false" aria-label="Close comments"
                        class="flex h-8 w-8 items-center justify-center rounded-lg text-white/70 transition-colors hover:bg-white/10 hover:text-white">
                    <span class="text-lg" data-lucide="x"></span>
                </button>
            </div>
            <div class="min-h-0 flex-1">
                <x-comments-section
                    media-type="manga"
                    :media-id="$manga['id']"
                    :media-title="$manga['title']"
                    :episode-key="'ch-' . ($currentChapter['chapter'] ?? $currentChapter['id'] ?? '')"
                    title="Chapter Comments"
                    :compact="true"
                    :defer-load="true"
                />
            </div>
        </aside>
    </div>

    <!-- 4. In-Reader Chapter List Drawer -->
    <div x-show="showChapterList" x-cloak role="dialog" aria-modal="true" aria-label="Chapter list" class="fixed inset-0 z-[70]">
        <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="showChapterList = false"></div>
        <aside class="absolute right-0 top-0 flex h-full w-full max-w-sm flex-col border-l border-white/10 bg-[#111419] shadow-2xl"
               x-transition:enter="transition-transform ease-out duration-200"
               x-transition:enter-start="translate-x-full"
               x-transition:enter-end="translate-x-0"
               x-transition:leave="transition-transform ease-in duration-150"
               x-transition:leave-start="translate-x-0"
               x-transition:leave-end="translate-x-full">
            <div class="flex items-center justify-between gap-3 border-b border-white/10 px-4 py-3">
                <div class="min-w-0">
                    <h2 class="text-sm font-bold text-white">Chapter list</h2>
                    <p class="mt-0.5 font-mono text-[11px] text-white/50 tabular-nums">
                        Ch. <span x-text="currentChapter.chapter"></span>
                        &middot; <span x-text="chapters.length"></span> chapters
                    </p>
                </div>
                <button type="button" @click="showChapterList = false"
                        aria-label="Close chapter list"
                        class="flex h-8 w-8 flex-shrink-0 items-center justify-center rounded-lg text-white/70 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]">
                    <span class="text-lg" data-lucide="x"></span>
                </button>
            </div>
            <div class="flex items-center gap-2 border-b border-white/10 px-3 py-2.5">
                <label class="flex h-9 flex-1 items-center gap-2 rounded-lg border border-white/10 bg-white/5 px-2.5 focus-within:border-[#2dd4bf]">
                    <span class="text-sm text-white/45" data-lucide="search"></span>
                    <span class="sr-only">Filter chapters</span>
                    <input type="search"
                           x-model="chapterQuery"
                           placeholder="Filter chapter..."
                           class="w-full border-0 bg-transparent p-0 text-xs text-white placeholder:text-white/40 focus:outline-none focus:ring-0" />
                </label>
                <button type="button"
                        @click="chapterSortAsc = !chapterSortAsc"
                        aria-label="Toggle chapter sort order"
                        class="inline-flex h-9 items-center gap-1 rounded-lg border border-white/10 bg-white/5 px-2.5 font-mono text-[11px] font-semibold text-white/80 transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]">
                    <span class="text-sm" data-lucide="arrow-up-down"></span>
                    <span x-text="chapterSortAsc ? 'ASC' : 'DESC'"></span>
                </button>
            </div>
            <div id="readerChapterList" class="reader-scroll flex-1 space-y-1.5 overflow-y-auto px-3 py-3"
                 @scroll="if (chapterLimit < filteredChapters.length && $el.scrollTop + $el.clientHeight >= $el.scrollHeight - 200) chapterLimit += 60">
                <template x-for="chap in filteredChapters.slice(0, chapterLimit)" :key="chap.id">
                    <button type="button" @click="goToChapter(chap)"
                            class="flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-left transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]"
                            :class="chap.id === currentChapter.id ? 'bg-[#0f766e] text-white' : 'bg-white/5 text-white/80 hover:bg-white/10 hover:text-white'">
                        <span class="min-w-0">
                            <span class="block font-mono text-xs font-semibold tabular-nums">Chapter <span x-text="chap.chapter"></span></span>
                            <span x-show="chap.title" class="block truncate text-[11px] opacity-65" x-text="chap.title"></span>
                        </span>
                        <span class="flex-shrink-0 font-mono text-[10px] font-medium opacity-65"
                              x-text="chap.id === currentChapter.id ? 'Reading' : (chap.publishAt || '')"></span>
                    </button>
                </template>
                <p x-show="filteredChapters.length === 0" class="py-8 text-center text-xs text-white/45">
                    No matching chapters.
                </p>
                <button type="button" x-show="chapterLimit < filteredChapters.length" @click="chapterLimit += 60"
                        class="mt-2 w-full rounded-xl border border-white/10 bg-white/5 px-3 py-2 text-xs font-semibold text-[#2dd4bf] transition-colors hover:bg-white/10">
                    Show more chapters
                </button>
            </div>
        </aside>
    </div>

    <!-- Reader Canvas -->
    <main class="min-h-screen py-0 px-0">
        
        <!-- ==============================================
             MODE 1: WEBTOON (Continuous Seamless Scroll)
             ============================================== -->
        <div x-show="mode === 'webtoon'"
             @click="showMenu = !showMenu"
             class="mx-auto max-w-4xl cursor-pointer">

            <!-- Manga Panels Stack -->
            <div class="flex flex-col items-center">
                <template x-for="(p, idx) in pages" :key="currentChapter.id + '_' + p.page">
                    <div :id="'manga-page-' + (idx + 1)"
                         :data-page-num="idx + 1"
                         class="relative w-full flex flex-col items-center bg-[#14171c] overflow-hidden min-h-[350px] sm:min-h-[500px]"
                         x-data="{
                            loaded: false,
                            failed: false,
                            showError: false,
                            src: p.proxyUrl,
                            serverFallback: '/manga/proxy/image?url=' + encodeURIComponent(p.directUrl) + '&fallback=1',
                            directSrc: p.directUrl,
                            retriedServer: false,
                            handleError() {
                                if (!this.retriedServer) {
                                    this.retriedServer = true;
                                    this.src = this.serverFallback;
                                } else if (this.src !== this.directSrc) {
                                    this.src = this.directSrc;
                                } else {
                                    this.showError = true;
                                }
                            },
                            retry() {
                                this.loaded = false;
                                this.showError = false;
                                this.retriedServer = false;
                                this.src = this.serverFallback + '&retry=' + Date.now();
                            }
                         }">
                        
                        <!-- Skeleton loading placeholder -->
                        <div x-show="!loaded"
                             class="absolute inset-0 flex flex-col items-center justify-center bg-[#171a1e] text-[#6b766f] space-y-2">
                            <div class="h-8 w-8 animate-spin rounded-full border-2 border-[#0f766e] border-t-transparent"></div>
                            <span class="font-mono text-[11px] font-semibold text-white/40 tracking-wider">Page <span x-text="p.page"></span></span>
                        </div>

                        <!-- Panel Image -->
                        <img :src="src"
                             :alt="'Page ' + p.page"
                             :loading="(idx + 1 >= currentPage - 1 && idx + 1 <= currentPage + 3) ? 'eager' : 'lazy'"
                             referrerpolicy="no-referrer"
                             x-on:load="loaded = true; onWebtoonImageLoad(idx + 1)"
                             x-on:error="handleError()"
                             class="w-full h-auto block select-none pointer-events-none transition-opacity duration-300 shadow-sm"
                             :class="loaded ? 'opacity-100' : 'opacity-0'" />

                        <!-- Error fallback box -->
                        <div x-show="showError && !loaded"
                             class="absolute inset-0 flex flex-col items-center justify-center p-6 bg-[#1a1315] text-center space-y-2">
                            <span class="text-2xl text-amber-500" data-lucide="image-off"></span>
                            <p class="text-xs text-white/80">Page <span x-text="p.page"></span> failed to load.</p>
                            <button type="button" @click.stop="retry()"
                                    class="rounded-full bg-[#0f766e] px-4 py-1.5 text-xs font-bold text-white transition hover:bg-[#115e59]">
                                Retry
                            </button>
                        </div>

                    </div>
                </template>
            </div>

            {{-- End of chapter: explicit next-chapter action in scroll mode --}}
            <div class="w-full px-4 pb-12 pt-6 text-center">
                <button type="button" x-show="nextChapter" @click.stop="goToNextChapter()"
                        class="inline-flex items-center gap-2 rounded-full bg-[#0f766e] px-6 py-3 text-sm font-bold text-white shadow-lg transition hover:bg-[#115e59]">
                    Next Chapter
                    <span class="text-white/70">Ch. <span x-text="nextChapter ? nextChapter.chapter : ''"></span></span>
                    <span class="text-lg" data-lucide="arrow-right"></span>
                </button>
                <p x-show="!nextChapter && chapters.length > 0" class="text-sm font-semibold text-white/50">
                    You have reached the latest chapter.
                </p>
                <p x-show="!nextChapter && chapters.length === 0" class="text-sm font-semibold text-white/50">
                    Loading chapter list…
                </p>
                <p x-show="nextChapter" class="mt-2 text-[11px] font-medium text-white/35">
                    Keep scrolling to continue automatically.
                </p>
            </div>

        </div>

        <!-- ==============================================
             MODE 2: SLIDE / PAGED (Pure Image Focus - Borderless)
             ============================================== -->
        <div x-show="mode === 'paged'" class="relative min-h-screen flex flex-col items-center justify-center w-full select-none">
            
            <!-- Click Areas (Responsive Hand Mode):
                 Default (Right Hand): Left 38% Prev, Mid 24% Menu, Right 38% Next
                 Left Hand Mode: Left 38% Next, Mid 24% Menu, Right 38% Prev -->
            <div class="tap-zone fixed inset-y-0 left-0 w-[38%] z-20 cursor-pointer"
                 @click="handMode === 'left' ? nextPage() : prevPage()"
                 :title="handMode === 'left' ? 'Next Page (Left-Hand Mode)' : 'Previous Page (Click / Left Arrow)'"></div>
            
            <div class="tap-zone fixed inset-y-0 left-[38%] w-[24%] z-20 cursor-pointer"
                 @click="showMenu = !showMenu"
                 title="Toggle Reader Controls (Tap Center)"></div>

            <div class="tap-zone fixed inset-y-0 right-0 w-[38%] z-20 cursor-pointer"
                 @click="handMode === 'left' ? prevPage() : nextPage()"
                 :title="handMode === 'left' ? 'Previous Page (Left-Hand Mode)' : 'Next Page (Click / Right Arrow)'"></div>

            <!-- The Pure Manga Image -->
            <div class="relative w-full flex items-center justify-center min-h-screen">
                <template x-for="(p, idx) in pages" :key="currentChapter.id + '_' + idx">
                    <div x-show="currentPage === (idx + 1)"
                         class="relative flex items-center justify-center max-w-full"
                         x-data="{
                            pLoaded: false,
                            pFailed: false,
                            pShowError: false,
                            pLayout: 'portrait', // 'portrait' | 'spread' | 'tall'
                            pSrc: p.proxyUrl,
                            pServerFallback: '/manga/proxy/image?url=' + encodeURIComponent(p.directUrl) + '&fallback=1',
                            pDirectSrc: p.directUrl,
                            pRetriedServer: false,
                            detectLayout(img) {
                                if (!img || !img.naturalWidth || !img.naturalHeight) return;
                                const ratio = img.naturalWidth / img.naturalHeight;
                                if (ratio < 0.45) {
                                    this.pLayout = 'tall';
                                } else if (ratio > 1.15) {
                                    this.pLayout = 'spread';
                                } else {
                                    this.pLayout = 'portrait';
                                }
                            },
                            init() {
                                this.$nextTick(() => {
                                    if (this.$refs.pageImg && this.$refs.pageImg.complete && this.$refs.pageImg.naturalWidth > 0) {
                                        this.detectLayout(this.$refs.pageImg);
                                        this.pLoaded = true;
                                    }
                                });
                            },
                            handleError() {
                                if (!this.pRetriedServer) {
                                    this.pRetriedServer = true;
                                    this.pSrc = this.pServerFallback;
                                } else if (this.pSrc !== this.pDirectSrc) {
                                    this.pSrc = this.pDirectSrc;
                                } else {
                                    this.pShowError = true;
                                }
                            },
                            retry() {
                                this.pLoaded = false;
                                this.pShowError = false;
                                this.pRetriedServer = false;
                                this.pSrc = this.pServerFallback + '&retry=' + Date.now();
                            }
                         }">
                        
                        <!-- Skeleton loading -->
                        <div x-show="!pLoaded" class="min-h-[70vh] flex flex-col items-center justify-center text-white/40 space-y-3">
                            <div class="h-8 w-8 animate-spin rounded-full border-2 border-[#0f766e] border-t-transparent"></div>
                            <span class="font-mono text-xs font-semibold text-white/50 tracking-wider tabular-nums">Page <span x-text="idx + 1"></span></span>
                        </div>

                        <!-- Pure Image (auto-fits portrait, wide spread, and tall strip) -->
                        <img x-ref="pageImg"
                             :src="pSrc"
                             :alt="'Page ' + (idx + 1)"
                             referrerpolicy="no-referrer"
                             x-on:load="detectLayout($el); pLoaded = true; pShowError = false"
                             x-on:error="handleError()"
                             class="block transition-opacity duration-150 select-none shadow-2xl pointer-events-none"
                             :class="[
                                 pLoaded ? 'opacity-100' : 'opacity-0',
                                 pLayout === 'tall'
                                     ? 'w-full max-w-3xl h-auto'
                                     : (pLayout === 'spread'
                                         ? 'w-full max-w-[96vw] max-h-screen object-contain'
                                         : 'max-h-screen w-auto max-w-full object-contain')
                             ]" />

                        <!-- Error fallback in Slide mode -->
                        <div x-show="pShowError && !pLoaded"
                             class="min-h-[60vh] flex flex-col items-center justify-center p-6 text-center space-y-3 z-30">
                            <span class="text-3xl text-amber-500" data-lucide="image-off"></span>
                            <p class="text-xs text-white/80">Page <span x-text="idx + 1"></span> failed to load.</p>
                            <button type="button" @click.stop="retry()"
                                    class="rounded-full bg-[#0f766e] px-4 py-1.5 text-xs font-bold text-white transition hover:bg-[#115e59]">
                                Retry
                            </button>
                        </div>
                    </div>
                </template>
            </div>

            {{-- End of chapter: tap-friendly next-chapter action on the last page --}}
            <div class="fixed bottom-8 left-1/2 z-30 -translate-x-1/2 text-center" x-show="currentPage >= totalPages && !showMenu" x-cloak>
                <button type="button" x-show="nextChapter" @click.stop="goToNextChapter()"
                        class="inline-flex items-center gap-2 rounded-full bg-[#0f766e] px-5 py-2.5 text-sm font-bold text-white shadow-xl transition hover:bg-[#115e59]">
                    Next Chapter
                    <span class="text-white/70">Ch. <span x-text="nextChapter ? nextChapter.chapter : ''"></span></span>
                    <span class="text-lg" data-lucide="arrow-right"></span>
                </button>
                <p x-show="!nextChapter && chapters.length > 0" class="rounded-full bg-black/70 px-4 py-2 text-xs font-semibold text-white/70">
                    You have reached the latest chapter.
                </p>
                <p x-show="!nextChapter && chapters.length === 0" class="rounded-full bg-black/70 px-4 py-2 text-xs font-semibold text-white/70">
                    Loading chapter list…
                </p>
            </div>
        </div>

    </main>

    <!-- Floating Scroll-To-Top Button (Hanya di mode Webtoon) -->
    <button type="button" @click.stop="scrollToTop()"
            x-show="mode === 'webtoon' && progress > 15 && !showMenu"
            x-transition
            aria-label="Scroll to top"
            class="fixed bottom-6 right-5 z-40 flex h-11 w-11 items-center justify-center rounded-xl border border-white/15 bg-[#111419]/90 text-white shadow-xl backdrop-blur-md transition-colors hover:bg-[#0f766e] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#2dd4bf]"
            title="Scroll to top">
        <span class="text-xl" data-lucide="arrow-up"></span>
    </button>

    @include('partials.animated-favicon')
</body>
</html>
