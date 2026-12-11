<x-auth-shell title="Register — BiblioCore">
    <div class="min-h-screen w-full lg:grid lg:grid-cols-12"
         x-data="{
             showPass: false,
             showConfirm: false,
             submitting: false,
             animeHistory: [],
             mangaHistory: [],
             animeFavs: [],
             mangaFavs: [],
             snapshotJson: '',
             init() {
                 const read = (k) => {
                     try {
                         const v = JSON.parse(localStorage.getItem(k) || '[]');
                         return Array.isArray(v) ? v : [];
                     } catch { return []; }
                 };
                 this.animeHistory = read('biblioanime_history');
                 this.mangaHistory = read('bibliomanga_history');
                 this.animeFavs = read('biblioanime_favs');
                 this.mangaFavs = read('bibliomanga_favs');
                 this.snapshotJson = JSON.stringify({
                     animeHistory: this.animeHistory,
                     mangaHistory: this.mangaHistory,
                     animeFavorites: this.animeFavs,
                     mangaFavorites: this.mangaFavs,
                 });
             },
             fmtSec(sec) {
                 const s = Math.max(0, Math.floor(Number(sec) || 0));
                 const m = Math.floor(s / 60);
                 const r = s % 60;
                 return m + ':' + String(r).padStart(2, '0');
             },
             get totalLocal() {
                 return this.animeHistory.length + this.mangaHistory.length + this.animeFavs.length + this.mangaFavs.length;
             }
         }">

        <!-- Left full-height editorial panel -->
        <aside class="relative flex flex-col justify-between border-b border-[#e5dcc9] bg-[#f3ecde] px-6 py-8 dark:border-[#26323e] dark:bg-[#0b1014] sm:px-10 lg:col-span-5 lg:border-b-0 lg:border-r lg:px-12 lg:py-10">
            <div class="flex items-center justify-between">
                <a href="{{ route('manga.index') }}" class="select-none text-2xl font-extrabold tracking-tight">
                    <span class="text-[#0f766e] dark:text-[#2dd4bf]">Biblio</span><span class="text-[#172a37] dark:text-white">Core</span><span class="text-[#f97316]">.</span>
                </a>
                <a href="{{ route('manga.index') }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#4c5b54] transition hover:text-[#0f766e] dark:text-[#7f91a0] dark:hover:text-[#2dd4bf]">
                    <span class="text-[16px]" data-lucide="arrow-left"></span>
                    <span>Back</span>
                </a>
            </div>

            <div class="my-10 space-y-6 lg:my-0">
                <div class="space-y-3">
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#0f766e] dark:text-[#2dd4bf]">Account Sync</p>
                    <h1 class="text-3xl font-extrabold tracking-tight text-[#172a37] dark:text-[#edf2f6] sm:text-4xl sm:leading-[1.15]">
                        Keep your watch &amp; reading history anywhere.
                    </h1>
                    <p class="max-w-md text-sm leading-relaxed text-[#526059] dark:text-[#b5c3ce]">
                        Pick a username and password. Every anime episode timestamp, manga chapter, and bookmark stored in this browser moves directly into your new account.
                    </p>
                </div>

                <!-- Live snapshot preview from browser localStorage -->
                <div class="rounded-2xl border border-[#dfd5c2] bg-[#fbf9f4] p-4 dark:border-[#26323e] dark:bg-[#151c23]">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-extrabold text-[#172a37] dark:text-[#edf2f6]">Ready to import from this browser</p>
                        <span class="rounded-full bg-[#0f766e]/10 px-2.5 py-0.5 text-[11px] font-bold tabular-nums text-[#0f766e] dark:bg-[#2dd4bf]/15 dark:text-[#2dd4bf]"
                              x-text="totalLocal > 0 ? (totalLocal + ' items') : 'Fresh start'"></span>
                    </div>

                    <template x-if="totalLocal > 0">
                        <div class="mt-3 space-y-2">
                            <template x-for="item in animeHistory.slice(0, 3)" :key="'a-' + item.id">
                                <div class="flex items-center justify-between gap-3 rounded-xl bg-[#f3ecde]/75 px-3 py-2 text-xs dark:bg-[#1c252e]">
                                    <span class="truncate font-bold text-[#172a37] dark:text-[#edf2f6]" x-text="item.title"></span>
                                    <span class="flex-shrink-0 font-mono text-[11px] font-semibold tabular-nums text-[#0f766e] dark:text-[#2dd4bf]"
                                          x-text="'Ep ' + (item.episodeNumber || 1) + ' · ' + fmtSec(item.positionSec)"></span>
                                </div>
                            </template>
                            <template x-for="item in mangaHistory.slice(0, 3)" :key="'m-' + item.id">
                                <div class="flex items-center justify-between gap-3 rounded-xl bg-[#f3ecde]/75 px-3 py-2 text-xs dark:bg-[#1c252e]">
                                    <span class="truncate font-bold text-[#172a37] dark:text-[#edf2f6]" x-text="item.title"></span>
                                    <span class="flex-shrink-0 font-mono text-[11px] font-semibold tabular-nums text-[#ea580c] dark:text-[#fb923c]"
                                          x-text="'Ch. ' + (item.chapterNumber || '1') + ' · Pg ' + (item.page || 1)"></span>
                                </div>
                            </template>
                            <p class="pt-1 text-[11px] font-medium text-[#6f7e75] dark:text-[#7f91a0]"
                               x-text="animeHistory.length + ' anime · ' + mangaHistory.length + ' manga · ' + (animeFavs.length + mangaFavs.length) + ' favorites'"></p>
                        </div>
                    </template>

                    <template x-if="totalLocal === 0">
                        <p class="mt-2 text-xs leading-relaxed text-[#6f7e75] dark:text-[#7f91a0]">
                            No local history yet. Once you create your account, every episode and chapter you open will sync automatically.
                        </p>
                    </template>
                </div>
            </div>

            <p class="hidden text-xs font-medium text-[#6f7e75] dark:text-[#7f91a0] lg:block">
                No email required. Syncs across desktop and mobile.
            </p>
        </aside>

        <!-- Right full-height form panel -->
        <main class="flex items-center justify-center bg-[#fbf9f4] px-6 py-12 dark:bg-[#0f1419] sm:px-10 lg:col-span-7 lg:px-16">
            <div class="w-full max-w-md">
                <div class="mb-8">
                    <h2 class="text-2xl font-extrabold tracking-tight text-[#172a37] dark:text-[#edf2f6]">Create an account</h2>
                    <p class="mt-1.5 text-sm text-[#5f6b63] dark:text-[#7f91a0]">Choose a username and password to get started.</p>
                </div>

                <form method="POST" action="{{ route('register') }}" @submit="submitting = true" class="space-y-5">
                    @csrf
                    <input type="hidden" name="library_snapshot" :value="snapshotJson">

                    <!-- Username -->
                    <div>
                        <label for="username" class="block text-xs font-bold text-[#37474f] dark:text-[#b5c3ce]">Username</label>
                        <div class="relative mt-1.5">
                            <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-sm font-bold text-[#84948a]">@</span>
                            <input id="username"
                                   type="text"
                                   name="username"
                                   value="{{ old('username') }}"
                                   required
                                   autofocus
                                   autocomplete="username"
                                   minlength="3"
                                   maxlength="24"
                                   placeholder="your_username"
                                   class="block h-12 w-full rounded-xl border border-[#d6cbb4] bg-white pl-8 pr-4 text-sm font-semibold text-[#172a37] placeholder:font-normal placeholder:text-[#98a69d] focus:border-[#0f766e] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/20 dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#edf2f6] dark:placeholder:text-[#7f91a0] dark:focus:border-[#2dd4bf] dark:focus:ring-[#2dd4bf]/20" />
                        </div>
                        <p class="mt-1.5 text-[11px] text-[#6f7e75] dark:text-[#7f91a0]">3–24 characters. Letters, numbers, underscores, and hyphens.</p>
                        @error('username')
                            <p class="mt-1.5 text-xs font-semibold text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Password -->
                    <div>
                        <label for="password" class="block text-xs font-bold text-[#37474f] dark:text-[#b5c3ce]">Password</label>
                        <div class="relative mt-1.5">
                            <input id="password"
                                   :type="showPass ? 'text' : 'password'"
                                   name="password"
                                   required
                                   minlength="6"
                                   autocomplete="new-password"
                                   placeholder="At least 6 characters"
                                   class="block h-12 w-full rounded-xl border border-[#d6cbb4] bg-white pl-4 pr-11 text-sm font-semibold text-[#172a37] placeholder:font-normal placeholder:text-[#98a69d] focus:border-[#0f766e] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/20 dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#edf2f6] dark:placeholder:text-[#7f91a0] dark:focus:border-[#2dd4bf] dark:focus:ring-[#2dd4bf]/20" />
                            <button type="button" @click="showPass = !showPass"
                                    class="absolute inset-y-0 right-3.5 flex items-center text-[#7a8a82] transition hover:text-[#172a37] dark:hover:text-white"
                                    :aria-label="showPass ? 'Hide password' : 'Show password'">
                                <span x-show="!showPass" class="text-[18px]" data-lucide="eye"></span>
                                <span x-show="showPass" x-cloak class="text-[18px]" data-lucide="eye-off"></span>
                            </button>
                        </div>
                        @error('password')
                            <p class="mt-1.5 text-xs font-semibold text-red-600 dark:text-red-400">{{ $message }}</p>
                        @enderror
                    </div>

                    <!-- Confirm Password -->
                    <div>
                        <label for="password_confirmation" class="block text-xs font-bold text-[#37474f] dark:text-[#b5c3ce]">Confirm Password</label>
                        <div class="relative mt-1.5">
                            <input id="password_confirmation"
                                   :type="showConfirm ? 'text' : 'password'"
                                   name="password_confirmation"
                                   required
                                   minlength="6"
                                   autocomplete="new-password"
                                   placeholder="Re-enter your password"
                                   class="block h-12 w-full rounded-xl border border-[#d6cbb4] bg-white pl-4 pr-11 text-sm font-semibold text-[#172a37] placeholder:font-normal placeholder:text-[#98a69d] focus:border-[#0f766e] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/20 dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#edf2f6] dark:placeholder:text-[#7f91a0] dark:focus:border-[#2dd4bf] dark:focus:ring-[#2dd4bf]/20" />
                            <button type="button" @click="showConfirm = !showConfirm"
                                    class="absolute inset-y-0 right-3.5 flex items-center text-[#7a8a82] transition hover:text-[#172a37] dark:hover:text-white"
                                    :aria-label="showConfirm ? 'Hide confirm password' : 'Show confirm password'">
                                <span x-show="!showConfirm" class="text-[18px]" data-lucide="eye"></span>
                                <span x-show="showConfirm" x-cloak class="text-[18px]" data-lucide="eye-off"></span>
                            </button>
                        </div>
                    </div>

                    <button type="submit"
                            :disabled="submitting"
                            class="inline-flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-[#0f766e] px-5 text-sm font-bold text-white shadow-sm transition hover:bg-[#115e59] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/30 disabled:opacity-60">
                        <span class="text-[18px]" data-lucide="user-plus"></span>
                        <span x-text="submitting ? 'Creating account...' : 'Create Account'">Create Account</span>
                    </button>
                </form>

                <div class="mt-8 flex items-center justify-between border-t border-[#e5dcc9] pt-6 text-xs dark:border-[#26323e]">
                    <span class="text-[#6f7e75] dark:text-[#7f91a0]">Already have an account?</span>
                    <a href="{{ route('login') }}" class="font-bold text-[#0f766e] transition hover:underline dark:text-[#2dd4bf]">
                        Sign in &rarr;
                    </a>
                </div>
            </div>
        </main>
    </div>
</x-auth-shell>
