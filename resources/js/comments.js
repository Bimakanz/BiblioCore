const MAX_GIF_BYTES = 1572864; // 1.5 MB
const MAX_STATIC_WIDTH = 720;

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

function readFileAsDataUrl(file) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(String(reader.result || ''));
        reader.onerror = () => reject(new Error('Failed to read file.'));
        reader.readAsDataURL(file);
    });
}

function compressStaticImage(file, maxWidth = MAX_STATIC_WIDTH) {
    return new Promise((resolve, reject) => {
        const url = URL.createObjectURL(file);
        const img = new window.Image();
        img.onload = () => {
            try {
                let { width, height } = img;
                if (width > maxWidth) {
                    height = Math.max(16, Math.round((height * maxWidth) / width));
                    width = maxWidth;
                }
                if (height > maxWidth) {
                    width = Math.max(16, Math.round((width * maxWidth) / height));
                    height = maxWidth;
                }

                const canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(img, 0, 0, width, height);

                let dataUrl = canvas.toDataURL('image/webp', 0.82);
                if (!dataUrl.startsWith('data:image/webp')) {
                    dataUrl = canvas.toDataURL('image/jpeg', 0.82);
                }
                if (dataUrl.length > 330000) {
                    dataUrl = canvas.toDataURL('image/jpeg', 0.68);
                }
                URL.revokeObjectURL(url);
                resolve(dataUrl);
            } catch (err) {
                URL.revokeObjectURL(url);
                reject(err);
            }
        };
        img.onerror = () => {
            URL.revokeObjectURL(url);
            reject(new Error('Could not decode image.'));
        };
        img.src = url;
    });
}

export async function prepareCommentMedia(file) {
    if (!file) return { dataUrl: null, isGif: false, error: null };
    const type = (file.type || '').toLowerCase();

    if (type === 'image/gif') {
        if (file.size > MAX_GIF_BYTES) {
            return { dataUrl: null, isGif: true, error: 'GIF is too large (max 1.5 MB).' };
        }
        const dataUrl = await readFileAsDataUrl(file);
        return { dataUrl, isGif: true, error: null };
    }

    if (!['image/jpeg', 'image/png', 'image/webp'].includes(type)) {
        return { dataUrl: null, isGif: false, error: 'Unsupported file. Use JPG, PNG, WebP, or GIF.' };
    }

    const dataUrl = await compressStaticImage(file);
    return { dataUrl, isGif: false, error: null };
}

export function biblioComments(config = {}) {
    return {
        mediaType: config.mediaType || 'anime',
        mediaId: String(config.mediaId || ''),
        mediaTitle: config.mediaTitle ? String(config.mediaTitle) : '',
        episodeKey: config.episodeKey ? String(config.episodeKey) : '',
        sort: 'newest',
        comments: [],
        totalCount: 0,
        page: 1,
        hasMore: false,
        loading: true,
        loadingMore: false,
        error: '',

        // Auth state (shared with biblioShell or hydrated standalone on reader)
        authUser: window.__biblioAuth?.user || readUserHint(),
        authChecked: Boolean(window.__biblioAuth?.checked),
        csrfToken: window.__biblioAuth?.csrfToken || '',

        // Main composer
        body: '',
        isSpoiler: false,
        mediaData: null,
        mediaIsGif: false,
        mediaError: '',
        submitting: false,
        submitError: '',
        honeypot: '',
        cooldownLeft: 0,
        _cooldownTimer: null,

        // Reply composer
        replyToId: null,
        replyToUsername: '',
        replyBody: '',
        replySpoiler: false,
        replyMediaData: null,
        replyMediaIsGif: false,
        replyMediaError: '',
        replySubmitting: false,

        // UI states
        revealedSpoilers: {},
        confirmDeleteId: null,
        lightboxUrl: null,
        _deleteTimer: null,
        _hasLoadedOnce: false,

        init() {
            window.addEventListener('biblio:auth-updated', (ev) => {
                const detail = ev?.detail || {};
                this.authUser = detail.user || null;
                this.authChecked = Boolean(detail.checked ?? true);
                this.csrfToken = detail.csrfToken || this.csrfToken;
                this.syncMyAvatarInList();
            });

            window.addEventListener('biblio-episode-changed', (ev) => {
                const detail = ev?.detail || {};
                if (detail.mediaType && detail.mediaType !== this.mediaType) return;
                const nextEp = detail.episodeKey ? String(detail.episodeKey) : '';
                if (nextEp !== this.episodeKey) {
                    this.episodeKey = nextEp;
                    this.replyToId = null;
                    if (this._hasLoadedOnce) {
                        this.load(1, false);
                    }
                }
            });

            // Only fetch /account/me standalone on pages without biblioShell (e.g. manga reader)
            const hasShell = !!document.body?.getAttribute('x-data')?.includes('biblioShell');
            if (!window.__biblioAuth?.checked && !hasShell) {
                this.hydrateStandaloneAuth();
            }

            if (config.deferLoad) {
                this.loading = false;
                return;
            }

            // Lazy-load comments when scrolled near viewport so video player / stream gets full bandwidth first
            if (typeof window.IntersectionObserver === 'function' && this.$el) {
                this.loading = false;
                const observer = new IntersectionObserver(
                    (entries) => {
                        if (entries.some((e) => e.isIntersecting)) {
                            observer.disconnect();
                            if (!this._hasLoadedOnce) {
                                this._hasLoadedOnce = true;
                                this.load(1, false);
                            }
                        }
                    },
                    { rootMargin: '250px 0px' }
                );
                observer.observe(this.$el);
            } else {
                this._hasLoadedOnce = true;
                this.load(1, false);
            }
        },

        async hydrateStandaloneAuth() {
            try {
                const res = await fetch('/account/me', {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) return;
                const data = await res.json();
                window.__biblioAuth = {
                    user: data.authenticated ? data.user : null,
                    csrfToken: data.csrfToken || '',
                    checked: true,
                };
                this.authUser = window.__biblioAuth.user;
                this.authChecked = true;
                this.csrfToken = window.__biblioAuth.csrfToken;
                window.dispatchEvent(new CustomEvent('biblio:auth-updated', { detail: window.__biblioAuth }));
            } catch {
                // Ignore
            } finally {
                this.authChecked = true;
            }
        },

        syncMyAvatarInList() {
            if (!this.authUser) return;
            const myId = Number(this.authUser.id);
            const nextAvatar = this.authUser.avatarUrl || null;
            for (const c of this.comments) {
                if (c.author && Number(c.author.id) === myId) {
                    c.author.avatarUrl = nextAvatar;
                }
                if (Array.isArray(c.replies)) {
                    for (const r of c.replies) {
                        if (r.author && Number(r.author.id) === myId) {
                            r.author.avatarUrl = nextAvatar;
                        }
                    }
                }
            }
        },

        async load(page = 1, append = false) {
            if (!this.mediaId) return;
            this._hasLoadedOnce = true;
            if (append) {
                this.loadingMore = true;
            } else {
                this.loading = true;
            }
            this.error = '';

            try {
                const params = new URLSearchParams({
                    type: this.mediaType,
                    id: this.mediaId,
                    sort: this.sort,
                    page: String(page),
                });
                if (this.episodeKey) {
                    params.set('ep', this.episodeKey);
                }

                const res = await fetch('/discussion/comments?' + params.toString(), {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) throw new Error('Failed to load comments.');
                const data = await res.json();

                if (append) {
                    this.comments = [...this.comments, ...(data.comments || [])];
                } else {
                    this.comments = data.comments || [];
                }
                this.totalCount = Number(data.totalCount || 0);
                this.page = Number(data.page || page);
                this.hasMore = !!data.hasMore;
                this.refreshIcons();
            } catch {
                this.error = 'Could not load comments right now.';
            } finally {
                this.loading = false;
                this.loadingMore = false;
            }
        },

        setSort(mode) {
            if (this.sort === mode) return;
            this.sort = mode;
            this.load(1, false);
        },

        async onPickMedia(event, isReply = false) {
            const input = event?.target;
            const file = input?.files?.[0];
            if (input) input.value = '';
            if (!file) return;

            if (isReply) {
                this.replyMediaError = '';
            } else {
                this.mediaError = '';
            }

            try {
                const res = await prepareCommentMedia(file);
                if (res.error) {
                    if (isReply) this.replyMediaError = res.error;
                    else this.mediaError = res.error;
                    return;
                }
                if (isReply) {
                    this.replyMediaData = res.dataUrl;
                    this.replyMediaIsGif = res.isGif;
                } else {
                    this.mediaData = res.dataUrl;
                    this.mediaIsGif = res.isGif;
                }
                this.refreshIcons();
            } catch {
                if (isReply) this.replyMediaError = 'Could not process image.';
                else this.mediaError = 'Could not process image.';
            }
        },

        clearMedia(isReply = false) {
            if (isReply) {
                this.replyMediaData = null;
                this.replyMediaIsGif = false;
                this.replyMediaError = '';
            } else {
                this.mediaData = null;
                this.mediaIsGif = false;
                this.mediaError = '';
            }
        },

        startCooldown(seconds) {
            const secs = Math.max(0, Math.ceil(Number(seconds) || 0));
            if (secs <= 0) return;
            this.cooldownLeft = secs;
            clearInterval(this._cooldownTimer);
            this._cooldownTimer = setInterval(() => {
                if (this.cooldownLeft <= 1) {
                    this.cooldownLeft = 0;
                    clearInterval(this._cooldownTimer);
                } else {
                    this.cooldownLeft -= 1;
                }
            }, 1000);
        },

        async submitMain() {
            if (!this.authUser || this.submitting || this.cooldownLeft > 0) return;
            const trimmed = this.body.trim();
            if (!trimmed && !this.mediaData) {
                this.submitError = 'Write something or attach an image/GIF.';
                return;
            }

            this.submitting = true;
            this.submitError = '';

            try {
                const res = await fetch('/discussion/comments', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken || window.__biblioAuth?.csrfToken || '',
                    },
                    body: JSON.stringify({
                        type: this.mediaType,
                        id: this.mediaId,
                        media_title: this.mediaTitle || null,
                        ep: this.episodeKey || null,
                        body: trimmed || null,
                        media: this.mediaData || null,
                        is_spoiler: this.isSpoiler,
                        website: this.honeypot || '',
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    if (res.status === 429 && data.retryAfter) {
                        this.startCooldown(data.retryAfter);
                    }
                    this.submitError = data.error || data.message || 'Failed to post comment.';
                    return;
                }

                if (data.comment) {
                    this.comments.unshift(data.comment);
                    this.totalCount += 1;
                }
                this.body = '';
                this.isSpoiler = false;
                this.clearMedia(false);
                if (data.cooldownSeconds) {
                    this.startCooldown(data.cooldownSeconds);
                }
                this.refreshIcons();
            } catch {
                this.submitError = 'Network error. Please try again.';
            } finally {
                this.submitting = false;
            }
        },

        openReply(comment) {
            if (!this.authUser) return;
            const topId = comment.parentId || comment.id;
            if (this.replyToId === topId) {
                this.replyToId = null;
                return;
            }
            this.replyToId = topId;
            this.replyToUsername = comment.author?.username || 'user';
            this.replyBody = '';
            this.replySpoiler = false;
            this.clearMedia(true);
            this.refreshIcons();
        },

        async submitReply(parentComment) {
            if (!this.authUser || this.replySubmitting || this.cooldownLeft > 0) return;
            const trimmed = this.replyBody.trim();
            if (!trimmed && !this.replyMediaData) {
                this.replyMediaError = 'Write a reply or attach an image/GIF.';
                return;
            }

            this.replySubmitting = true;
            this.replyMediaError = '';

            try {
                const res = await fetch('/discussion/comments', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken || window.__biblioAuth?.csrfToken || '',
                    },
                    body: JSON.stringify({
                        type: this.mediaType,
                        id: this.mediaId,
                        media_title: this.mediaTitle || null,
                        ep: this.episodeKey || null,
                        parent_id: parentComment.id,
                        body: trimmed || null,
                        media: this.replyMediaData || null,
                        is_spoiler: this.replySpoiler,
                        website: this.honeypot || '',
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    if (res.status === 429 && data.retryAfter) {
                        this.startCooldown(data.retryAfter);
                    }
                    this.replyMediaError = data.error || data.message || 'Failed to post reply.';
                    return;
                }

                if (data.comment) {
                    if (!Array.isArray(parentComment.replies)) parentComment.replies = [];
                    parentComment.replies.push(data.comment);
                    this.totalCount += 1;
                }
                this.replyToId = null;
                this.replyBody = '';
                this.replySpoiler = false;
                this.clearMedia(true);
                if (data.cooldownSeconds) {
                    this.startCooldown(data.cooldownSeconds);
                }
                this.refreshIcons();
            } catch {
                this.replyMediaError = 'Network error. Please try again.';
            } finally {
                this.replySubmitting = false;
            }
        },

        async toggleLike(item) {
            if (!this.authUser) {
                window.location.href = '/login';
                return;
            }

            const prevLiked = !!item.likedByMe;
            const prevCount = Number(item.likesCount || 0);
            item.likedByMe = !prevLiked;
            item.likesCount = Math.max(0, prevCount + (item.likedByMe ? 1 : -1));

            try {
                const res = await fetch(`/discussion/comments/${item.id}/like`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken || window.__biblioAuth?.csrfToken || '',
                    },
                });
                if (!res.ok) throw new Error('Like failed');
                const data = await res.json();
                item.likedByMe = !!data.liked;
                item.likesCount = Number(data.likesCount || 0);
            } catch {
                item.likedByMe = prevLiked;
                item.likesCount = prevCount;
            }
        },

        async requestDelete(item, parentComment = null) {
            if (this.confirmDeleteId !== item.id) {
                this.confirmDeleteId = item.id;
                clearTimeout(this._deleteTimer);
                this._deleteTimer = setTimeout(() => {
                    this.confirmDeleteId = null;
                }, 4000);
                return;
            }

            this.confirmDeleteId = null;
            try {
                const res = await fetch(`/discussion/comments/${item.id}`, {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken || window.__biblioAuth?.csrfToken || '',
                    },
                });
                if (!res.ok) return;
                const data = await res.json().catch(() => ({}));
                const removed = Number(data.deletedCount || 1);

                if (parentComment && Array.isArray(parentComment.replies)) {
                    parentComment.replies = parentComment.replies.filter((r) => r.id !== item.id);
                } else {
                    this.comments = this.comments.filter((c) => c.id !== item.id);
                }
                this.totalCount = Math.max(0, this.totalCount - removed);
            } catch {
                // Ignore
            }
        },

        revealSpoiler(id) {
            this.revealedSpoilers = { ...this.revealedSpoilers, [id]: true };
        },

        isRevealed(item) {
            return !item.isSpoiler || !!this.revealedSpoilers[item.id];
        },

        refreshIcons() {
            if (typeof window.renderLucideIcons === 'function') {
                setTimeout(() => window.renderLucideIcons(), 0);
            }
        },
    };
}
