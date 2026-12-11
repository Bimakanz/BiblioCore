<x-auth-shell title="Daftar Akun — BiblioCore">
    <div class="overflow-hidden rounded-3xl border border-[#dcd2bd] bg-[#fbf9f4] shadow-xl dark:border-[#22303c] dark:bg-[#131c23] lg:grid lg:grid-cols-12"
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

        <!-- Left editorial column: live browser progress preview -->
        <div class="flex flex-col justify-between border-b border-[#e5dcc9] bg-[#f4ede0]/75 p-6 dark:border-[#202d38] dark:bg-[#0f171d] sm:p-8 lg:col-span-5 lg:border-b-0 lg:border-r">
            <div class="space-y-4">
                <span class="inline-flex items-center gap-1.5 rounded-full border border-[#0f766e]/25 bg-[#0f766e]/10 px-3 py-1 text-[11px] font-bold text-[#0f766e] dark:border-[#2dd4bf]/25 dark:bg-[#2dd4bf]/10 dark:text-[#2dd4bf]">
                    <span class="text-[13px]" data-lucide="cloud"></span>
                    <span>Sinkronisasi Lintas Perangkat</span>
                </span>

                <h1 class="text-2xl font-extrabold tracking-tight text-[#172a37] dark:text-white sm:text-[28px] sm:leading-tight">
                    Bawa riwayat baca &amp; nontonmu ke mana saja.
                </h1>

                <p class="text-sm leading-relaxed text-[#526059] dark:text-[#94a7b5]">
                    Cukup buat username dan password. Semua progres anime (termasuk episode dan detik terakhir), chapter manga, dan favorit di browser ini langsung tersimpan ke akun barumu.
                </p>
            </div>

            <!-- Live snapshot preview from browser localStorage -->
            <div class="mt-6 rounded-2xl border border-[#dfd5c2] bg-white/90 p-4 dark:border-[#23323e] dark:bg-[#152028]">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-xs font-extrabold text-[#172a37] dark:text-white">Data browser siap dipindahkan</p>
                    <span class="rounded-full bg-[#0f766e]/10 px-2 py-0.5 text-[11px] font-bold tabular-nums text-[#0f766e] dark:bg-[#2dd4bf]/15 dark:text-[#2dd4bf]"
                          x-text="totalLocal > 0 ? (totalLocal + ' item') : 'Mulai baru'"></span>
                </div>

                <template x-if="totalLocal > 0">
                    <div class="mt-3 space-y-2">
                        <template x-for="item in animeHistory.slice(0, 2)" :key="'a-' + item.id">
                            <div class="flex items-center justify-between gap-2 rounded-xl bg-[#f6f1e8] px-3 py-2 text-xs dark:bg-[#0e151b]">
                                <span class="truncate font-bold text-[#172a37] dark:text-[#e8eef2]" x-text="item.title"></span>
                                <span class="flex-shrink-0 font-mono text-[11px] font-semibold tabular-nums text-[#0f766e] dark:text-[#2dd4bf]"
                                      x-text="'Ep ' + (item.episodeNumber || 1) + ' · ' + fmtSec(item.positionSec)"></span>
                            </div>
                        </template>
                        <template x-for="item in mangaHistory.slice(0, 2)" :key="'m-' + item.id">
                            <div class="flex items-center justify-between gap-2 rounded-xl bg-[#f6f1e8] px-3 py-2 text-xs dark:bg-[#0e151b]">
                                <span class="truncate font-bold text-[#172a37] dark:text-[#e8eef2]" x-text="item.title"></span>
                                <span class="flex-shrink-0 font-mono text-[11px] font-semibold tabular-nums text-[#ea580c] dark:text-[#fb923c]"
                                      x-text="'Ch. ' + (item.chapterNumber || '1') + ' · Hal ' + (item.page || 1)"></span>
                            </div>
                        </template>
                        <p class="pt-0.5 text-[11px] font-medium text-[#6f7e75] dark:text-[#8ea1af]"
                           x-text="animeHistory.length + ' anime · ' + mangaHistory.length + ' manga · ' + (animeFavs.length + mangaFavs.length) + ' favorit'"></p>
                    </div>
                </template>

                <template x-if="totalLocal === 0">
                    <p class="mt-2 text-xs leading-relaxed text-[#6f7e75] dark:text-[#8ea1af]">
                        Belum ada history di browser ini. Setelah daftar, setiap episode dan chapter yang kamu buka akan tersimpan otomatis.
                    </p>
                </template>
            </div>
        </div>

        <!-- Right form column -->
        <div class="p-6 sm:p-8 lg:col-span-7 lg:p-10">
            <div class="mb-6">
                <h2 class="text-xl font-extrabold tracking-tight text-[#172a37] dark:text-white">Daftar Akun Baru</h2>
                <p class="mt-1 text-sm text-[#5f6b63] dark:text-[#8ea1af]">Tanpa email, selesai dalam hitungan detik.</p>
            </div>

            <form method="POST" action="{{ route('register') }}" @submit="submitting = true" class="space-y-5">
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
                               minlength="3"
                               maxlength="24"
                               placeholder="misal: bima_kun"
                               class="block h-11 w-full rounded-xl border border-[#d6cbb4] bg-white pl-8 pr-4 text-sm font-semibold text-[#172a37] placeholder:font-normal placeholder:text-[#98a69d] focus:border-[#0f766e] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/20 dark:border-[#2a3b48] dark:bg-[#0f171d] dark:text-white dark:placeholder:text-[#5c7180] dark:focus:border-[#2dd4bf] dark:focus:ring-[#2dd4bf]/20" />
                    </div>
                    <p class="mt-1.5 text-[11px] text-[#6f7e75] dark:text-[#8499a8]">3–24 karakter. Boleh huruf, angka, garis bawah (_), atau strip (-).</p>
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
                               minlength="6"
                               autocomplete="new-password"
                               placeholder="Minimal 6 karakter"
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

                <!-- Confirm Password -->
                <div>
                    <label for="password_confirmation" class="block text-xs font-bold text-[#37474f] dark:text-[#cbd5df]">Konfirmasi Password</label>
                    <div class="relative mt-1.5">
                        <input id="password_confirmation"
                               :type="showConfirm ? 'text' : 'password'"
                               name="password_confirmation"
                               required
                               minlength="6"
                               autocomplete="new-password"
                               placeholder="Ulangi password"
                               class="block h-11 w-full rounded-xl border border-[#d6cbb4] bg-white pl-4 pr-11 text-sm font-semibold text-[#172a37] placeholder:font-normal placeholder:text-[#98a69d] focus:border-[#0f766e] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/20 dark:border-[#2a3b48] dark:bg-[#0f171d] dark:text-white dark:placeholder:text-[#5c7180] dark:focus:border-[#2dd4bf] dark:focus:ring-[#2dd4bf]/20" />
                        <button type="button" @click="showConfirm = !showConfirm"
                                class="absolute inset-y-0 right-3 flex items-center text-[#7a8a82] transition hover:text-[#172a37] dark:hover:text-white"
                                :aria-label="showConfirm ? 'Sembunyikan konfirmasi password' : 'Lihat konfirmasi password'">
                            <span x-show="!showConfirm" class="text-[18px]" data-lucide="eye"></span>
                            <span x-show="showConfirm" x-cloak class="text-[18px]" data-lucide="eye-off"></span>
                        </button>
                    </div>
                </div>

                <button type="submit"
                        :disabled="submitting"
                        class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-[#0f766e] px-5 text-sm font-bold text-white shadow-sm transition hover:bg-[#115e59] focus:outline-none focus:ring-2 focus:ring-[#0f766e]/30 disabled:opacity-60">
                    <span class="text-[17px]" data-lucide="user-plus"></span>
                    <span x-text="submitting ? 'Membuat akun...' : 'Buat Akun &amp; Simpan Riwayat'">Buat Akun &amp; Simpan Riwayat</span>
                </button>
            </form>

            <div class="mt-6 flex items-center justify-between border-t border-[#e5dcc9] pt-5 text-xs dark:border-[#22303c]">
                <span class="text-[#6f7e75] dark:text-[#8ea1af]">Sudah punya akun?</span>
                <a href="{{ route('login') }}" class="font-bold text-[#0f766e] transition hover:underline dark:text-[#2dd4bf]">
                    Masuk ke akun &rarr;
                </a>
            </div>
        </div>
    </div>
</x-auth-shell>
