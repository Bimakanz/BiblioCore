@php
    $displayUsername = (string) ($user->username ?: $user->name);
    $initials = strtoupper(mb_substr($displayUsername, 0, 2));
@endphp

<x-manga-layout title="Profile Settings — BiblioCore" :hasHero="false">
    <div
        class="mx-auto w-full max-w-2xl space-y-6 py-2 sm:py-4"
        x-data="biblioProfileSettings({
            id: @js($user->id),
            username: @js($displayUsername),
            initials: @js($initials),
            avatarUrl: @js($user->avatarUrl()),
            csrfToken: @js(csrf_token()),
        })"
    >
        {{-- Page header --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-extrabold tracking-tight text-[#172a37] dark:text-[#edf2f6]">
                    Profile Settings
                </h1>
                <p class="mt-1 text-sm text-[#5f6b63] dark:text-[#b5c3ce]">
                    Manage your photo, username, and password.
                </p>
            </div>
            <button
                type="button"
                @click="logout()"
                :disabled="loggingOut"
                class="inline-flex h-10 items-center gap-2 rounded-xl bg-[#ea580c]/10 px-4 text-xs font-bold text-[#c2410c] transition hover:bg-[#ea580c] hover:text-white dark:bg-[#ea580c]/15 dark:text-[#fb923c] dark:hover:bg-[#ea580c] dark:hover:text-white disabled:opacity-50"
            >
                <span class="text-[15px]" data-lucide="log-out"></span>
                <span x-text="loggingOut ? 'Logging out...' : 'Log Out'">Log Out</span>
            </button>
        </div>

        {{-- Profile Picture + Interactive Cropper --}}
        <section class="rounded-2xl border border-[#e0d9c8] bg-[#fbf9f4] p-5 shadow-sm dark:border-[#26323e] dark:bg-[#151c23] sm:p-6">
            <h2 class="text-base font-extrabold text-[#172a37] dark:text-[#edf2f6]">Profile Picture</h2>
            <p class="mt-0.5 text-xs text-[#5f6b63] dark:text-[#7f91a0]">
                Upload a JPG, PNG, WebP (with drag &amp; zoom crop), or an animated GIF (up to 1 MB).
            </p>

            {{-- Normal preview row (when cropper is not active) --}}
            <div x-show="!cropActive" class="mt-5 flex flex-col items-center gap-5 sm:flex-row">
                <div class="grid h-24 w-24 aspect-square shrink-0 place-items-center overflow-hidden rounded-full bg-[#0f766e] text-2xl font-extrabold text-white shadow-sm">
                    <template x-if="avatarUrl">
                        <img :src="avatarUrl" :alt="originalUsername" class="block h-full w-full object-cover" />
                    </template>
                    <template x-if="!avatarUrl">
                        <span x-text="initials"></span>
                    </template>
                </div>

                <div class="flex flex-wrap items-center justify-center gap-2.5 sm:justify-start">
                    <label class="inline-flex h-10 cursor-pointer items-center gap-2 rounded-xl bg-[#0f766e] px-4 text-xs font-bold text-white shadow-sm transition hover:bg-[#115e59]">
                        <span class="text-[15px]" data-lucide="camera"></span>
                        <span x-text="avatarUrl ? 'Change Photo' : 'Upload Photo'">Upload Photo</span>
                        <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" @change="onPickPhoto($event)" />
                    </label>

                    <button
                        type="button"
                        x-show="avatarUrl"
                        x-cloak
                        :disabled="avatarSaving"
                        @click="removePhoto()"
                        class="inline-flex h-10 items-center gap-1.5 rounded-xl border border-[#dcd2bd] bg-white px-3.5 text-xs font-bold text-[#c2410c] transition hover:border-[#ea580c] hover:bg-[#ea580c]/10 dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#fb923c] disabled:opacity-50"
                    >
                        <span class="text-[14px]" data-lucide="trash-2"></span>
                        <span>Remove</span>
                    </button>
                </div>
            </div>

            {{-- Interactive Photo Cropper / Animated GIF Preview --}}
            <div x-show="cropActive" x-cloak class="mt-5 space-y-4">
                <div class="flex flex-col items-center gap-4 sm:flex-row sm:items-start sm:gap-6">
                    {{-- Static image canvas cropper --}}
                    <div x-show="!cropIsGif" class="flex flex-col items-center gap-2">
                        <canvas
                            x-ref="cropCanvas"
                            width="240"
                            height="240"
                            @pointerdown="onCropPointerDown($event)"
                            @pointermove="onCropPointerMove($event)"
                            @pointerup="onCropPointerUp($event)"
                            @pointercancel="onCropPointerUp($event)"
                            @wheel="onCropWheel($event)"
                            class="h-[240px] w-[240px] cursor-grab touch-none select-none rounded-2xl border border-[#dcd2bd] bg-[#0f1419] shadow-md active:cursor-grabbing dark:border-[#334353]"
                        ></canvas>
                        <span class="text-[11px] font-medium text-[#6f7e75] dark:text-[#7f91a0]">
                            Drag to reposition · Scroll or slide to zoom
                        </span>
                    </div>

                    {{-- Live animated circular GIF preview --}}
                    <div x-show="cropIsGif" class="flex flex-col items-center gap-2">
                        <div class="relative grid h-[240px] w-[240px] place-items-center overflow-hidden rounded-2xl border border-[#dcd2bd] bg-[#0f1419] shadow-md dark:border-[#334353]">
                            <div class="h-[216px] w-[216px] aspect-square overflow-hidden rounded-full ring-2 ring-white/80">
                                <img :src="gifPreviewDataUrl" alt="Animated GIF preview" class="block h-full w-full object-cover" />
                            </div>
                            <span class="absolute left-2.5 top-2.5 rounded-md bg-black/75 px-2 py-0.5 font-mono text-[10px] font-bold uppercase tracking-wider text-[#2dd4bf]">GIF</span>
                        </div>
                        <span class="text-[11px] font-medium text-[#6f7e75] dark:text-[#7f91a0]">
                            Animated GIF preview · Automatically centered
                        </span>
                    </div>

                    <div class="w-full flex-1 space-y-4 sm:pt-2">
                        <div x-show="!cropIsGif">
                            <div class="mb-1.5 flex items-center justify-between text-xs font-bold text-[#37474f] dark:text-[#b5c3ce]">
                                <label for="avatarZoomRange">Zoom</label>
                                <span class="font-mono tabular-nums" x-text="Math.round(cropZoom * 100) + '%'">100%</span>
                            </div>
                            <input
                                id="avatarZoomRange"
                                type="range"
                                min="1"
                                max="3"
                                step="0.02"
                                x-model.number="cropZoom"
                                @input="drawCropCanvas()"
                                class="h-2 w-full cursor-pointer appearance-none rounded-full bg-[#e0d9c8] accent-[#0f766e] dark:bg-[#26323e] dark:accent-[#2dd4bf]"
                            />
                        </div>

                        <p x-show="cropIsGif" class="rounded-xl border border-[#e0d9c8] bg-white/80 px-3 py-2.5 text-xs leading-relaxed text-[#4c5b54] dark:border-[#26323e] dark:bg-[#1c252e] dark:text-[#b5c3ce]">
                            Animation frames are preserved intact. Your GIF will play smoothly in the navbar, profile, and comments.
                        </p>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                x-show="!cropIsGif"
                                @click="resetCrop()"
                                class="inline-flex h-9 items-center gap-1.5 rounded-xl border border-[#dcd2bd] bg-white px-3 text-xs font-bold text-[#4c5b54] transition hover:border-[#0f766e] hover:text-[#0f766e] dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#b5c3ce] dark:hover:border-[#2dd4bf] dark:hover:text-[#2dd4bf]"
                            >
                                <span class="text-[14px]" data-lucide="rotate-ccw"></span>
                                <span>Reset</span>
                            </button>

                            <label class="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl border border-[#dcd2bd] bg-white px-3 text-xs font-bold text-[#4c5b54] transition hover:border-[#0f766e] hover:text-[#0f766e] dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#b5c3ce] dark:hover:border-[#2dd4bf] dark:hover:text-[#2dd4bf]">
                                <span class="text-[14px]" data-lucide="upload"></span>
                                <span>Other Image</span>
                                <input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" @change="onPickPhoto($event)" />
                            </label>
                        </div>

                        <div class="flex items-center gap-2 pt-2">
                            <button
                                type="button"
                                :disabled="avatarSaving"
                                @click="saveCroppedPhoto()"
                                class="inline-flex h-10 items-center gap-1.5 rounded-xl bg-[#0f766e] px-5 text-xs font-bold text-white shadow-sm transition hover:bg-[#115e59] disabled:opacity-50"
                            >
                                <span class="text-[15px]" data-lucide="check"></span>
                                <span x-text="avatarSaving ? 'Saving...' : (cropIsGif ? 'Save GIF' : 'Save Photo')">Save Photo</span>
                            </button>
                            <button
                                type="button"
                                :disabled="avatarSaving"
                                @click="cancelCrop()"
                                class="inline-flex h-10 items-center rounded-xl border border-[#dcd2bd] bg-white px-4 text-xs font-bold text-[#37474f] transition hover:border-[#0f766e] dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#b5c3ce]"
                            >
                                Cancel
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <p x-show="avatarError" x-cloak class="mt-3 text-xs font-semibold text-red-500" x-text="avatarError"></p>
            <p x-show="avatarMsg" x-cloak class="mt-3 text-xs font-semibold text-[#0f766e] dark:text-[#2dd4bf]" x-text="avatarMsg"></p>
        </section>

        {{-- Username --}}
        <section class="rounded-2xl border border-[#e0d9c8] bg-[#fbf9f4] p-5 shadow-sm dark:border-[#26323e] dark:bg-[#151c23] sm:p-6">
            <h2 class="text-base font-extrabold text-[#172a37] dark:text-[#edf2f6]">Username</h2>
            <p class="mt-0.5 text-xs text-[#5f6b63] dark:text-[#7f91a0]">
                Shown on your profile and next to your comments. Use 3 to 24 letters, numbers, dashes, or underscores.
            </p>

            <form @submit.prevent="saveUsername()" class="mt-4 space-y-3">
                <div class="flex flex-col gap-3 sm:flex-row">
                    <div class="relative flex-1">
                        <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm font-bold text-[#84948a] dark:text-[#7f91a0]">@</span>
                        <input
                            type="text"
                            x-model="username"
                            minlength="3"
                            maxlength="24"
                            required
                            autocomplete="username"
                            class="h-11 w-full rounded-xl border border-[#dcd2bd] bg-white pl-8 pr-3.5 text-sm font-semibold text-[#172a37] transition focus:border-[#0f766e] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/15 dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#edf2f6] dark:focus:border-[#2dd4bf]"
                        />
                    </div>
                    <button
                        type="submit"
                        :disabled="usernameSaving || !username.trim() || username.trim() === originalUsername"
                        class="inline-flex h-11 shrink-0 items-center justify-center rounded-xl bg-[#0f766e] px-5 text-xs font-bold text-white shadow-sm transition hover:bg-[#115e59] disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <span x-text="usernameSaving ? 'Saving...' : 'Save Username'">Save Username</span>
                    </button>
                </div>

                <p x-show="usernameError" x-cloak class="text-xs font-semibold text-red-500" x-text="usernameError"></p>
                <p x-show="usernameMsg" x-cloak class="text-xs font-semibold text-[#0f766e] dark:text-[#2dd4bf]" x-text="usernameMsg"></p>
            </form>
        </section>

        {{-- Password --}}
        <section class="rounded-2xl border border-[#e0d9c8] bg-[#fbf9f4] p-5 shadow-sm dark:border-[#26323e] dark:bg-[#151c23] sm:p-6">
            <h2 class="text-base font-extrabold text-[#172a37] dark:text-[#edf2f6]">Password</h2>
            <p class="mt-0.5 text-xs text-[#5f6b63] dark:text-[#7f91a0]">
                Enter your current password to set a new one (minimum 6 characters).
            </p>

            <form @submit.prevent="savePassword()" class="mt-4 space-y-3.5">
                <div>
                    <label for="current_password" class="mb-1 block text-xs font-bold text-[#37474f] dark:text-[#b5c3ce]">Current Password</label>
                    <div class="relative">
                        <input
                            id="current_password"
                            :type="showCurrentPw ? 'text' : 'password'"
                            x-model="currentPassword"
                            required
                            autocomplete="current-password"
                            class="h-11 w-full rounded-xl border border-[#dcd2bd] bg-white pl-3.5 pr-10 text-sm font-medium text-[#172a37] transition focus:border-[#0f766e] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/15 dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#edf2f6] dark:focus:border-[#2dd4bf]"
                        />
                        <button type="button" @click="showCurrentPw = !showCurrentPw" aria-label="Toggle password visibility"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-[#7f91a0] hover:text-[#172a37] dark:hover:text-white">
                            <span x-show="!showCurrentPw" class="text-[17px]" data-lucide="eye"></span>
                            <span x-show="showCurrentPw" x-cloak class="text-[17px]" data-lucide="eye-off"></span>
                        </button>
                    </div>
                </div>

                <div class="grid gap-3.5 sm:grid-cols-2">
                    <div>
                        <label for="new_password" class="mb-1 block text-xs font-bold text-[#37474f] dark:text-[#b5c3ce]">New Password</label>
                        <div class="relative">
                            <input
                                id="new_password"
                                :type="showNewPw ? 'text' : 'password'"
                                x-model="newPassword"
                                minlength="6"
                                required
                                autocomplete="new-password"
                                class="h-11 w-full rounded-xl border border-[#dcd2bd] bg-white pl-3.5 pr-10 text-sm font-medium text-[#172a37] transition focus:border-[#0f766e] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/15 dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#edf2f6] dark:focus:border-[#2dd4bf]"
                            />
                            <button type="button" @click="showNewPw = !showNewPw" aria-label="Toggle password visibility"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 text-[#7f91a0] hover:text-[#172a37] dark:hover:text-white">
                                <span x-show="!showNewPw" class="text-[17px]" data-lucide="eye"></span>
                                <span x-show="showNewPw" x-cloak class="text-[17px]" data-lucide="eye-off"></span>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="confirm_password" class="mb-1 block text-xs font-bold text-[#37474f] dark:text-[#b5c3ce]">Confirm New Password</label>
                        <div class="relative">
                            <input
                                id="confirm_password"
                                :type="showConfirmPw ? 'text' : 'password'"
                                x-model="confirmPassword"
                                minlength="6"
                                required
                                autocomplete="new-password"
                                class="h-11 w-full rounded-xl border border-[#dcd2bd] bg-white pl-3.5 pr-10 text-sm font-medium text-[#172a37] transition focus:border-[#0f766e] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/15 dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#edf2f6] dark:focus:border-[#2dd4bf]"
                            />
                            <button type="button" @click="showConfirmPw = !showConfirmPw" aria-label="Toggle password visibility"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 text-[#7f91a0] hover:text-[#172a37] dark:hover:text-white">
                                <span x-show="!showConfirmPw" class="text-[17px]" data-lucide="eye"></span>
                                <span x-show="showConfirmPw" x-cloak class="text-[17px]" data-lucide="eye-off"></span>
                            </button>
                        </div>
                    </div>
                </div>

                <p x-show="passwordError" x-cloak class="text-xs font-semibold text-red-500" x-text="passwordError"></p>
                <p x-show="passwordMsg" x-cloak class="text-xs font-semibold text-[#0f766e] dark:text-[#2dd4bf]" x-text="passwordMsg"></p>

                <div class="pt-1">
                    <button
                        type="submit"
                        :disabled="passwordSaving || !currentPassword || !newPassword || !confirmPassword"
                        class="inline-flex h-10 items-center justify-center rounded-xl bg-[#0f766e] px-5 text-xs font-bold text-white shadow-sm transition hover:bg-[#115e59] disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <span x-text="passwordSaving ? 'Updating...' : 'Update Password'">Update Password</span>
                    </button>
                </div>
            </form>
        </section>
    </div>
</x-manga-layout>
