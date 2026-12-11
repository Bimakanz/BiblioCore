<x-auth-shell title="Login — BiblioCore">
    <div class="min-h-screen w-full lg:grid lg:grid-cols-12"
         x-data="{
             showPass: false,
             submitting: false,
             snapshotJson: '',
             init() {
                 const read = (k) => {
                     try {
                         const v = JSON.parse(localStorage.getItem(k) || '[]');
                         return Array.isArray(v) ? v : [];
                     } catch { return []; }
                 };
                 this.snapshotJson = JSON.stringify({
                     animeHistory: read('biblioanime_history'),
                     mangaHistory: read('bibliomanga_history'),
                     animeFavorites: read('biblioanime_favs'),
                     mangaFavorites: read('bibliomanga_favs'),
                 });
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
                    <p class="text-xs font-bold uppercase tracking-[0.14em] text-[#0f766e] dark:text-[#2dd4bf]">Welcome Back</p>
                    <h1 class="text-3xl font-extrabold tracking-tight text-[#172a37] dark:text-[#edf2f6] sm:text-4xl sm:leading-[1.15]">
                        Pick up at the exact second and page.
                    </h1>
                    <p class="max-w-md text-sm leading-relaxed text-[#526059] dark:text-[#b5c3ce]">
                        Sign in with your username and password. Any recent progress in this browser automatically merges with your account so nothing gets overwritten.
                    </p>
                </div>

                <div class="space-y-3 rounded-2xl border border-[#dfd5c2] bg-[#fbf9f4] p-4 text-xs dark:border-[#26323e] dark:bg-[#151c23]">
                    <div class="flex items-center gap-3 font-semibold text-[#37474f] dark:text-[#b5c3ce]">
                        <span class="text-[16px] text-[#0f766e] dark:text-[#2dd4bf]" data-lucide="tv"></span>
                        <span>Anime episodes &amp; playback timestamps</span>
                    </div>
                    <div class="flex items-center gap-3 font-semibold text-[#37474f] dark:text-[#b5c3ce]">
                        <span class="text-[16px] text-[#ea580c] dark:text-[#fb923c]" data-lucide="book-open"></span>
                        <span>Manga chapters &amp; last read page</span>
                    </div>
                    <div class="flex items-center gap-3 font-semibold text-[#37474f] dark:text-[#b5c3ce]">
                        <span class="text-[16px] text-[#0f766e] dark:text-[#2dd4bf]" data-lucide="bookmark"></span>
                        <span>Saved anime &amp; manga favorites</span>
                    </div>
                </div>
            </div>

            <p class="hidden text-xs font-medium text-[#6f7e75] dark:text-[#7f91a0] lg:block">
                Your library stays synced across all your devices.
            </p>
        </aside>

        <!-- Right full-height form panel -->
        <main class="flex items-center justify-center bg-[#fbf9f4] px-6 py-12 dark:bg-[#0f1419] sm:px-10 lg:col-span-7 lg:px-16">
            <div class="w-full max-w-md">
                <div class="mb-8">
                    <h2 class="text-2xl font-extrabold tracking-tight text-[#172a37] dark:text-[#edf2f6]">Sign in</h2>
                    <p class="mt-1.5 text-sm text-[#5f6b63] dark:text-[#7f91a0]">Enter your username and password to continue.</p>
                </div>

                @if (session('status'))
                    <div class="mb-5 rounded-xl border border-[#0f766e]/30 bg-[#0f766e]/10 px-4 py-3 text-xs font-semibold text-[#0f766e] dark:text-[#2dd4bf]">
                        {{ session('status') }}
                    </div>
                @endif

                <form method="POST" action="{{ route('login') }}" @submit="submitting = true" class="space-y-5">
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
                                   placeholder="your_username"
                                   class="block h-12 w-full rounded-xl border border-[#d6cbb4] bg-white pl-8 pr-4 text-sm font-semibold text-[#172a37] placeholder:font-normal placeholder:text-[#98a69d] focus:border-[#0f766e] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/20 dark:border-[#334353] dark:bg-[#1c252e] dark:text-[#edf2f6] dark:placeholder:text-[#7f91a0] dark:focus:border-[#2dd4bf] dark:focus:ring-[#2dd4bf]/20" />
                        </div>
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
                                   autocomplete="current-password"
                                   placeholder="••••••••"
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

                    <!-- Remember Me -->
                    <label for="remember_me" class="inline-flex cursor-pointer items-center gap-2.5 text-xs font-semibold text-[#4c5b54] dark:text-[#b5c3ce]">
                        <input id="remember_me"
                               type="checkbox"
                               name="remember"
                               checked
                               class="h-4 w-4 rounded border-[#d6cbb4] text-[#0f766e] focus:ring-[#0f766e] dark:border-[#334353] dark:bg-[#1c252e]" />
                        <span>Keep me signed in on this device</span>
                    </label>

                    <button type="submit"
                            :disabled="submitting"
                            class="inline-flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-[#0f766e] px-5 text-sm font-bold text-white shadow-sm transition hover:bg-[#115e59] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/30 disabled:opacity-60">
                        <span class="text-[18px]" data-lucide="log-in"></span>
                        <span x-text="submitting ? 'Signing in...' : 'Sign In'">Sign In</span>
                    </button>
                </form>

                <div class="mt-8 flex items-center justify-between border-t border-[#e5dcc9] pt-6 text-xs dark:border-[#26323e]">
                    <span class="text-[#6f7e75] dark:text-[#7f91a0]">Don't have an account?</span>
                    <a href="{{ route('register') }}" class="font-bold text-[#0f766e] transition hover:underline dark:text-[#2dd4bf]">
                        Create one &rarr;
                    </a>
                </div>
            </div>
        </main>
    </div>
</x-auth-shell>
