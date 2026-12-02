const NO_COVER_SVG =
    "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 120 160'%3E%3Crect width='120' height='160' fill='%231c2834'/%3E%3Ctext x='60' y='84' text-anchor='middle' fill='%238c9eab' font-family='sans-serif' font-size='12' font-weight='700'%3ENo Cover%3C/text%3E%3C/svg%3E";

export function liveSearch(initialQuery = '', endpoint = '/manga/api/live-search') {
    return {
        noCoverSvg: NO_COVER_SVG,
        query: initialQuery,
        endpoint,
        results: [],
        loading: false,
        open: false,
        searched: false,
        cache: {},
        controller: null,

        countBadge(item) {
            if (item.episodes) return item.episodes + ' EP';
            if (item.airedEpisodes) return item.airedEpisodes + '+ EP';
            if (item.chapters) return item.chapters + ' Ch';
            if (item.volumes) return item.volumes + ' Vol';
            return '';
        },

        async search() {
            const q = this.query.trim();
            if (q.length < 2) {
                if (this.controller) this.controller.abort();
                this.results = [];
                this.open = false;
                this.searched = false;
                this.loading = false;
                return;
            }
            const key = q.toLowerCase();
            if (this.cache[key]) {
                this.results = this.cache[key];
                this.searched = true;
                this.open = true;
                this.loading = false;
                return;
            }
            if (this.controller) this.controller.abort();
            this.controller = new AbortController();
            this.loading = true;
            try {
                const res = await fetch(this.endpoint + '?q=' + encodeURIComponent(q), {
                    signal: this.controller.signal,
                });
                const data = await res.json();
                const list = data.data || [];
                this.cache[key] = list;
                this.results = list;
                this.searched = true;
                this.open = true;
            } catch (e) {
                if (e && e.name === 'AbortError') return;
                this.results = [];
            } finally {
                this.loading = false;
            }
        },
    };
}
