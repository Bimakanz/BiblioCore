function saveUserHint(user) {
    try {
        if (user) {
            localStorage.setItem('biblio_user_hint', JSON.stringify(user));
        } else {
            localStorage.removeItem('biblio_user_hint');
        }
    } catch {
        // Ignore storage errors
    }
}

export function biblioProfileSettings(initial = {}) {
    const CROP_VIEW_SIZE = 240;
    const OUTPUT_SIZE = 256;
    const MAX_AVATAR_GIF_BYTES = 1048576; // 1 MB

    return {
        userId: initial.id || null,
        username: initial.username || '',
        originalUsername: initial.username || '',
        initials: initial.initials || 'U',
        avatarUrl: initial.avatarUrl || null,
        csrfToken: initial.csrfToken || '',

        // Cropper / GIF preview state
        cropActive: false,
        cropIsGif: false,
        gifPreviewDataUrl: null,
        cropImg: null,
        cropObjectUrl: null,
        cropZoom: 1,
        cropMinScale: 1,
        cropOffsetX: 0,
        cropOffsetY: 0,
        cropDragging: false,
        cropDragStartX: 0,
        cropDragStartY: 0,
        cropStartOffsetX: 0,
        cropStartOffsetY: 0,
        avatarSaving: false,
        avatarMsg: '',
        avatarError: '',

        // Username state
        usernameSaving: false,
        usernameMsg: '',
        usernameError: '',

        // Password state
        currentPassword: '',
        newPassword: '',
        confirmPassword: '',
        showCurrentPw: false,
        showNewPw: false,
        showConfirmPw: false,
        passwordSaving: false,
        passwordMsg: '',
        passwordError: '',

        // Logout state
        loggingOut: false,

        init() {
            window.addEventListener('biblio:auth-updated', (ev) => {
                const detail = ev?.detail || {};
                if (detail.csrfToken) {
                    this.csrfToken = detail.csrfToken;
                }
            });
        },

        broadcastUserUpdate() {
            const payload = {
                id: this.userId,
                username: this.originalUsername,
                initials: this.initials,
                avatarUrl: this.avatarUrl,
            };
            saveUserHint(payload);
            window.__biblioAuth = {
                user: payload,
                csrfToken: this.csrfToken || window.__biblioAuth?.csrfToken || '',
                checked: true,
            };
            window.dispatchEvent(new CustomEvent('biblio:auth-updated', { detail: window.__biblioAuth }));
        },

        onPickPhoto(event) {
            const input = event?.target;
            const file = input?.files?.[0];
            if (input) input.value = '';
            if (!file) return;

            this.avatarError = '';
            this.avatarMsg = '';

            const type = (file.type || '').toLowerCase();
            if (!['image/jpeg', 'image/png', 'image/webp', 'image/gif'].includes(type)) {
                this.avatarError = 'Please choose a JPG, PNG, WebP, or GIF image.';
                return;
            }

            if (this.cropObjectUrl) {
                URL.revokeObjectURL(this.cropObjectUrl);
                this.cropObjectUrl = null;
            }

            // Animated GIF: preserve all frames instead of flattening onto a canvas
            if (type === 'image/gif') {
                if (file.size > MAX_AVATAR_GIF_BYTES) {
                    this.avatarError = 'GIF is too large (max 1 MB). Try a shorter or smaller GIF.';
                    return;
                }
                const reader = new FileReader();
                reader.onload = () => {
                    const dataUrl = String(reader.result || '');
                    if (!dataUrl.startsWith('data:image/gif;base64,')) {
                        this.avatarError = 'Could not read that GIF file.';
                        return;
                    }
                    this.cropImg = null;
                    this.cropIsGif = true;
                    this.gifPreviewDataUrl = dataUrl;
                    this.cropActive = true;
                };
                reader.onerror = () => {
                    this.avatarError = 'Could not read that GIF file.';
                };
                reader.readAsDataURL(file);
                return;
            }

            const url = URL.createObjectURL(file);
            const img = new window.Image();
            img.onload = () => {
                this.cropObjectUrl = url;
                this.cropImg = img;
                this.cropIsGif = false;
                this.gifPreviewDataUrl = null;
                this.cropMinScale = Math.max(CROP_VIEW_SIZE / img.width, CROP_VIEW_SIZE / img.height);
                this.cropZoom = 1;
                this.cropOffsetX = 0;
                this.cropOffsetY = 0;
                this.cropActive = true;
                this.$nextTick(() => this.drawCropCanvas());
            };
            img.onerror = () => {
                URL.revokeObjectURL(url);
                this.avatarError = 'Could not read that image file.';
            };
            img.src = url;
        },

        clampCropOffsets() {
            if (!this.cropImg) return;
            const scale = this.cropMinScale * this.cropZoom;
            const drawW = this.cropImg.width * scale;
            const drawH = this.cropImg.height * scale;
            const maxX = Math.max(0, (drawW - CROP_VIEW_SIZE) / 2);
            const maxY = Math.max(0, (drawH - CROP_VIEW_SIZE) / 2);
            this.cropOffsetX = Math.max(-maxX, Math.min(maxX, this.cropOffsetX));
            this.cropOffsetY = Math.max(-maxY, Math.min(maxY, this.cropOffsetY));
        },

        drawCropCanvas() {
            const canvas = this.$refs.cropCanvas;
            if (!canvas || !this.cropImg) return;

            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            const targetPx = CROP_VIEW_SIZE * dpr;
            if (canvas.width !== targetPx || canvas.height !== targetPx) {
                canvas.width = targetPx;
                canvas.height = targetPx;
            }

            const ctx = canvas.getContext('2d');
            ctx.save();
            ctx.scale(dpr, dpr);
            ctx.clearRect(0, 0, CROP_VIEW_SIZE, CROP_VIEW_SIZE);

            this.clampCropOffsets();

            const scale = this.cropMinScale * this.cropZoom;
            const drawW = this.cropImg.width * scale;
            const drawH = this.cropImg.height * scale;
            const dx = (CROP_VIEW_SIZE - drawW) / 2 + this.cropOffsetX;
            const dy = (CROP_VIEW_SIZE - drawH) / 2 + this.cropOffsetY;

            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = 'high';
            ctx.drawImage(this.cropImg, dx, dy, drawW, drawH);

            // Dim outside the circular crop region
            ctx.fillStyle = 'rgba(11, 16, 20, 0.55)';
            ctx.beginPath();
            ctx.rect(0, 0, CROP_VIEW_SIZE, CROP_VIEW_SIZE);
            ctx.arc(CROP_VIEW_SIZE / 2, CROP_VIEW_SIZE / 2, CROP_VIEW_SIZE / 2 - 2, 0, Math.PI * 2, true);
            ctx.fill('evenodd');

            // Crisp circular guide outline
            ctx.strokeStyle = 'rgba(255, 255, 255, 0.85)';
            ctx.lineWidth = 1.5;
            ctx.beginPath();
            ctx.arc(CROP_VIEW_SIZE / 2, CROP_VIEW_SIZE / 2, CROP_VIEW_SIZE / 2 - 2, 0, Math.PI * 2);
            ctx.stroke();

            ctx.restore();
        },

        onCropPointerDown(event) {
            if (!this.cropImg) return;
            event.preventDefault();
            this.cropDragging = true;
            this.cropDragStartX = event.clientX;
            this.cropDragStartY = event.clientY;
            this.cropStartOffsetX = this.cropOffsetX;
            this.cropStartOffsetY = this.cropOffsetY;
            event.currentTarget?.setPointerCapture?.(event.pointerId);
        },

        onCropPointerMove(event) {
            if (!this.cropDragging || !this.cropImg) return;
            event.preventDefault();
            const dx = event.clientX - this.cropDragStartX;
            const dy = event.clientY - this.cropDragStartY;
            this.cropOffsetX = this.cropStartOffsetX + dx;
            this.cropOffsetY = this.cropStartOffsetY + dy;
            this.drawCropCanvas();
        },

        onCropPointerUp(event) {
            if (!this.cropDragging) return;
            this.cropDragging = false;
            event.currentTarget?.releasePointerCapture?.(event.pointerId);
        },

        onCropWheel(event) {
            if (!this.cropImg) return;
            event.preventDefault();
            const step = event.deltaY < 0 ? 0.12 : -0.12;
            const next = Math.max(1, Math.min(3, Number((this.cropZoom + step).toFixed(2))));
            this.cropZoom = next;
            this.drawCropCanvas();
        },

        resetCrop() {
            this.cropZoom = 1;
            this.cropOffsetX = 0;
            this.cropOffsetY = 0;
            this.drawCropCanvas();
        },

        cancelCrop() {
            this.cropActive = false;
            this.cropIsGif = false;
            this.gifPreviewDataUrl = null;
            this.cropImg = null;
            if (this.cropObjectUrl) {
                URL.revokeObjectURL(this.cropObjectUrl);
                this.cropObjectUrl = null;
            }
        },

        exportCroppedDataUrl() {
            if (!this.cropImg) return null;
            this.clampCropOffsets();

            const out = document.createElement('canvas');
            out.width = OUTPUT_SIZE;
            out.height = OUTPUT_SIZE;
            const ctx = out.getContext('2d');
            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = 'high';

            const ratio = OUTPUT_SIZE / CROP_VIEW_SIZE;
            const scale = this.cropMinScale * this.cropZoom * ratio;
            const drawW = this.cropImg.width * scale;
            const drawH = this.cropImg.height * scale;
            const dx = (OUTPUT_SIZE - drawW) / 2 + this.cropOffsetX * ratio;
            const dy = (OUTPUT_SIZE - drawH) / 2 + this.cropOffsetY * ratio;

            ctx.drawImage(this.cropImg, dx, dy, drawW, drawH);

            let dataUrl = out.toDataURL('image/webp', 0.86);
            if (!dataUrl.startsWith('data:image/webp')) {
                dataUrl = out.toDataURL('image/jpeg', 0.86);
            }
            if (dataUrl.length > 82000) {
                dataUrl = out.toDataURL('image/webp', 0.72);
                if (!dataUrl.startsWith('data:image/webp') || dataUrl.length > 82000) {
                    dataUrl = out.toDataURL('image/jpeg', 0.72);
                }
            }
            return dataUrl;
        },

        async saveCroppedPhoto() {
            if (this.avatarSaving) return;
            if (this.cropIsGif && this.gifPreviewDataUrl) {
                await this.submitAvatar(this.gifPreviewDataUrl);
                return;
            }
            if (!this.cropImg) return;
            const dataUrl = this.exportCroppedDataUrl();
            if (!dataUrl) return;
            await this.submitAvatar(dataUrl);
        },

        async removePhoto() {
            if (this.avatarSaving) return;
            await this.submitAvatar(null);
        },

        async submitAvatar(dataUrl) {
            this.avatarSaving = true;
            this.avatarError = '';
            this.avatarMsg = '';

            try {
                const res = await fetch('/account/avatar', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken || window.__biblioAuth?.csrfToken || '',
                    },
                    body: JSON.stringify({ avatar: dataUrl }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    this.avatarError = data.error || data.message || 'Could not save profile picture.';
                    return;
                }

                this.avatarUrl = data.avatarUrl || null;
                this.cancelCrop();
                this.broadcastUserUpdate();
                this.avatarMsg = dataUrl ? 'Profile picture updated.' : 'Profile picture removed.';
            } catch {
                this.avatarError = 'Network error. Please try again.';
            } finally {
                this.avatarSaving = false;
            }
        },

        async saveUsername() {
            if (this.usernameSaving) return;
            const trimmed = this.username.trim();
            if (!trimmed || trimmed === this.originalUsername) return;

            this.usernameSaving = true;
            this.usernameError = '';
            this.usernameMsg = '';

            try {
                const res = await fetch('/account/username', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken || window.__biblioAuth?.csrfToken || '',
                    },
                    body: JSON.stringify({ username: trimmed }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const firstErr = data?.errors?.username?.[0];
                    this.usernameError = firstErr || data.error || data.message || 'Could not update username.';
                    return;
                }

                if (data.user) {
                    this.username = data.user.username;
                    this.originalUsername = data.user.username;
                    this.initials = data.user.initials;
                    this.broadcastUserUpdate();
                }
                this.usernameMsg = 'Username updated.';
            } catch {
                this.usernameError = 'Network error. Please try again.';
            } finally {
                this.usernameSaving = false;
            }
        },

        async savePassword() {
            if (this.passwordSaving) return;
            this.passwordSaving = true;
            this.passwordError = '';
            this.passwordMsg = '';

            try {
                const res = await fetch('/account/password', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken || window.__biblioAuth?.csrfToken || '',
                    },
                    body: JSON.stringify({
                        current_password: this.currentPassword,
                        password: this.newPassword,
                        password_confirmation: this.confirmPassword,
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    const errs = data?.errors || {};
                    const firstErr = errs.current_password?.[0] || errs.password?.[0];
                    this.passwordError = firstErr || data.error || data.message || 'Could not update password.';
                    return;
                }

                this.currentPassword = '';
                this.newPassword = '';
                this.confirmPassword = '';
                this.passwordMsg = 'Password updated.';
            } catch {
                this.passwordError = 'Network error. Please try again.';
            } finally {
                this.passwordSaving = false;
            }
        },

        async logout() {
            if (this.loggingOut) return;
            this.loggingOut = true;
            try {
                await fetch('/logout', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-CSRF-TOKEN': this.csrfToken || window.__biblioAuth?.csrfToken || '',
                        Accept: 'application/json',
                    },
                });
            } catch {
                // Continue redirect
            }
            saveUserHint(null);
            window.location.href = '/';
        },
    };
}
