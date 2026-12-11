<x-auth-shell title="Masuk — BiblioCore">
    <div class="overflow-hidden rounded-3xl border border-[#dcd2bd] bg-[#fbf9f4] shadow-xl dark:border-[#22303c] dark:bg-[#131c23] lg:grid lg:grid-cols-12"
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

        <!-- Left editorial column -->
        <div class="flex flex-col justify-between border-b border-[#e5dcc9] bg-[#f4ede0]/75 p-6 dark:border-[#202d38] dark:bg-[#0f171d] sm:p-8 lg:col-span-5 lg:border-b-0 lg:border-r">
            <div class="space-y-4">
                <span class="inline-flex items-center gap-1.5 rounded-full border border-[#0f766e]/25 bg-[#0f766e]/10 px-3 py-1 text-[11px] font-bold text-[#0f766e] dark:border-[#2dd4bf]/25 dark:bg-[#2dd4bf]/10 dark:text-[#2dd4bf]">
                    <span class="text-[13px]" data-lucide="shield-check"></span>
                    <span>Akun BiblioCore</span>
                </span>

                <h1 class="text-2xl font-extrabold tracking-tight text-[#172a37] dark:text-white sm:text-[28px] sm:leading-tight">
                    Lanjutkan dari detik &amp; chapter terakhir.
                </h1>

                <p class="text-sm leading-relaxed text-[#526059] dark:text-[#94a7b5]">
                    Masuk pakai username dan password akunmu. Kalau di browser ini sudah ada history, semuanya otomatis digabung dengan data akunmu tanpa ada yang hilang.
                </p>
            </div>

            <div class="mt-6 space-y-2.5 rounded-2xl border border-[#dfd5c2] bg-white/90 p-4 text-xs dark:border-[#23323e] dark:bg-[#152028]">
                <div class="flex items-center gap-2.5 font-semibold text-[#37474f] dark:text-[#cbd5df]">
                    <span class="text-[16px] text-[#0f766e] dark:text-[#2dd4bf]" data-lucide="tv"></span>
                    <span>Episode &amp; detik terakhir anime</span>
                </div>
                <div class="flex items-center gap-2.5 font-semibold text-[#37474f] dark:text-[#cbd5df]">
                    <span class="text-[16px] text-[#ea580c] dark:text-[#fb923c]" data-lucide="book-open"></span>
                    <span>Chapter &amp; halaman terakhir manga</span>
                </div>
                <div class="flex items-center gap-2.5 font-semibold text-[#37474f] dark:text-[#cbd5df]">
                    <span class="text-[16px] text-[#0f766e] dark:text-[#2dd4bf]" data-lucide="bookmark"></span>
                    <span>Daftar favorit anime &amp; manga</span>
                </div>
            </div>
        </div>

        <!-- Right form column -->
        <div class="p-6 sm:p-8 lg:col-span-7 lg:p-10">
            <div class="mb-6">
                <h2 class="text-xl font-extrabold tracking-tight text-[#172a37] dark:text-white">Masuk ke Akun</h2>
                <p class="mt-1 text-sm text-[#5f6b63] dark:text-[#8ea1af]">Masukkan username dan password yang sudah terdaftar.</p>
            </div>

            @if (session('status'))
                <div class="mb-4 rounded-xl border border-[#0f766e]/30 bg-[#0f766e]/10 px-4 py-3 text-xs font-semibold text-[#0f766e] dark:text-[#2dd4bf]">
                    {{ session('status') }}
                </div>
            @endif

            <form method="POST" action="{{ route('login') }}" @submit="submitting = true" class="space-y-5">
                @csrf
                <input type="hidden" name="library_snapshot" :value="snapshotJson">

                <!-- Username -->
                <div>
                    <label for="username" class="block text-xs font-bold text-[#37474f] dark:text-[#cbd5df]">Username</label>
                    <div class="relative mt-1.5">
                        <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-sm font-bold text-[#84948a]">@</span>
                        <input id="username"
                               type="text"
                               name="username"
                               value="{{ old('username') }}"
                               required
                               autofocus
                               autocomplete="username"
                               placeholder="username kamu"
                               class="block h-11 w-full rounded-xl border border-[#d6cbb4] bg-white pl-8 pr-4 text-sm font-semibold text-[#172a37] placeholder:font-normal placeholder:text-[#98a69d] focus:border-[#0f766e] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/20 dark:border-[#2a3b48] dark:bg-[#0f171d] dark:text-white dark:placeholder:text-[#5c7180] dark:focus:border-[#2dd4bf] dark:focus:ring-[#2dd4bf]/20" />
                    </div>
                    @error('username')
                        <p class="mt-1.5 text-xs font-semibold text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Password -->
                <div>
                    <label for="password" class="block text-xs font-bold text-[#37474f] dark:text-[#cbd5df]">Password</label>
                    <div class="relative mt-1.5">
                        <input id="password"
                               :type="showPass ? 'text' : 'password'"
                               name="password"
                               required
                               autocomplete="current-password"
                               placeholder="••••••••"
                               class="block h-11 w-full rounded-xl border border-[#d6cbb4] bg-white pl-4 pr-11 text-sm font-semibold text-[#172a37] placeholder:font-normal placeholder:text-[#98a69d] focus:border-[#0f766e] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/20 dark:border-[#2a3b48] dark:bg-[#0f171d] dark:text-white dark:placeholder:text-[#5c7180] dark:focus:border-[#2dd4bf] dark:focus:ring-[#2dd4bf]/20" />
                        <button type="button" @click="showPass = !showPass"
                                class="absolute inset-y-0 right-3 flex items-center text-[#7a8a82] transition hover:text-[#172a37] dark:hover:text-white"
                                :aria-label="showPass ? 'Sembunyikan password' : 'Lihat password'">
                            <span x-show="!showPass" class="text-[18px]" data-lucide="eye"></span>
                            <span x-show="showPass" x-cloak class="text-[18px]" data-lucide="eye-off"></span>
                        </button>
                    </div>
                    @error('password')
                        <p class="mt-1.5 text-xs font-semibold text-red-600 dark:text-red-400">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Remember Me -->
                <label for="remember_me" class="inline-flex cursor-pointer items-center gap-2.5 text-xs font-semibold text-[#4c5b54] dark:text-[#94a7b5]">
                    <input id="remember_me"
                           type="checkbox"
                           name="remember"
                           checked
                           class="h-4 w-4 rounded border-[#d6cbb4] text-[#0f766e] focus:ring-[#0f766e] dark:border-[#2a3b48] dark:bg-[#0f171d]" />
                    <span>Tetap masuk di perangkat ini</span>
                </label>

                <button type="submit"
                        :disabled="submitting"
                        class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#0f766e] px-5 text-sm font-bold text-white shadow-sm transition hover:bg-[#115e59] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/30 disabled:opacity-60">
                    <span class="text-[17px]" data-lucide="log-in"></span>
                    <span x-text="submitting ? 'Memeriksa...' : 'Masuk'">Masuk</span>
                </button>
            </form>

            <div class="mt-6 flex items-center justify-between border-t border-[#e5dcc9] pt-5 text-xs dark:border-[#22303c]">
                <span class="text-[#6f7e75] dark:text-[#8ea1af]">Belum punya akun?</span>
                <a href="{{ route('register') }}" class="font-bold text-[#0f766e] transition hover:underline dark:text-[#2dd4bf]">
                    Daftar sekarang &rarr;
                </a>
            </div>
        </div>
    </div>
</x-auth-shell>
