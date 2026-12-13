/**
 * Lightweight, zero-bloat hover/touch document prefetch for edge-cached
 * Anime & Manga detail pages.
 *
 * Safeguards:
 * - Respects Save-Data and slow connections (2g / slow-2g).
 * - Only prefetches same-origin detail pages (/anime/{id}, /manga/{id});
 *   never touches /watch, /chapter, /account, or mutating endpoints.
 * - Uses native <link rel="prefetch" as="document"> (lowest browser priority)
 *   so it never competes with active video streams or hero images.
 * - Debounces desktop hover (80ms) and caps total prefetches at 8 per page.
 */
const DETAIL_PATH_RE = /^\/(?:anime|manga)\/(?:al|md|kitsu)_[a-zA-Z0-9_-]+$/;
const MAX_PREFETCH = 8;

export function initSmartPrefetch() {
    if (typeof document === 'undefined' || typeof window === 'undefined') return;

    const conn = navigator.connection || navigator.mozConnection || navigator.webkitConnection;
    if (conn && (conn.saveData || conn.effectiveType === '2g' || conn.effectiveType === 'slow-2g')) {
        return;
    }

    const prefetched = new Set();
    let hoverTimer = null;
    let activeAnchor = null;

    function resolveEligibleUrl(anchor) {
        if (!anchor || anchor.dataset.noPrefetch !== undefined) return null;
        if (anchor.target && anchor.target !== '_self') return null;
        if (anchor.hasAttribute('download')) return null;

        const raw = anchor.getAttribute('href');
        if (!raw || raw.startsWith('#') || raw.startsWith('javascript:')) return null;

        let url;
        try {
            url = new URL(anchor.href, window.location.origin);
        } catch {
            return null;
        }

        if (url.origin !== window.location.origin) return null;
        if (url.pathname === window.location.pathname) return null;
        if (!DETAIL_PATH_RE.test(url.pathname)) return null;

        return url.pathname + url.search;
    }

    function prefetch(href) {
        if (!href || prefetched.has(href) || prefetched.size >= MAX_PREFETCH) return;
        prefetched.add(href);

        const link = document.createElement('link');
        link.rel = 'prefetch';
        link.as = 'document';
        link.href = href;
        document.head.appendChild(link);
    }

    document.addEventListener('mouseover', (e) => {
        if (prefetched.size >= MAX_PREFETCH) return;
        const anchor = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        if (!anchor || anchor === activeAnchor) return;

        const href = resolveEligibleUrl(anchor);
        if (!href) return;

        activeAnchor = anchor;
        clearTimeout(hoverTimer);
        hoverTimer = setTimeout(() => {
            prefetch(href);
        }, 80);
    }, { passive: true });

    document.addEventListener('mouseout', (e) => {
        if (!activeAnchor) return;
        const related = e.relatedTarget;
        if (!related || !activeAnchor.contains(related)) {
            clearTimeout(hoverTimer);
            activeAnchor = null;
        }
    }, { passive: true });

    document.addEventListener('pointerdown', (e) => {
        if (prefetched.size >= MAX_PREFETCH) return;
        if (e.pointerType !== 'touch' && e.pointerType !== 'pen') return;
        const anchor = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        const href = resolveEligibleUrl(anchor);
        if (href) prefetch(href);
    }, { passive: true });
}
