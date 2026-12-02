# BiblioCore — Manga & Anime Reading & Streaming Platform

Platform web modern berbasis **Laravel 12 + Blade + Tailwind CSS + Alpine.js + Vite** untuk membaca **Manga / Manhwa / Manhua** dan menonton **Anime** tanpa iklan, dioptimalkan untuk **Vercel Serverless + Edge Caching**.

## Fitur Utama

### Mode Manga (`/` & `/manga/*`)
- **Katalog Multi-Sumber**: Katalog utama via AniList GraphQL dengan fallback MangaDex.
- **Agregasi Chapter Multi-Bahasa (ID & EN)**: Menggabungkan chapter dari MangaDex, Komiku, KomikIndo, WeebCentral, MangaPill, MangaNato, AsuraScans, dan Atsumaru secara asinkron.
- **Manga Reader Cepat**: Mode vertical & single-page, background prefetching chapter berikutnya, dan image proxy anti-blokir ISP yang dilengkapi proteksi SSRF.

### Mode Anime (`/anime` & `/anime/*`)
- **Player HLS & MP4 Langsung**: Streaming langsung melalui stateless HMAC-signed proxy (Playlist, Segment, File Range, dan Subtitle Proxy) yang aman lintas container serverless.
- **Subtitle Modern & Terjemahan Otomatis**:
  - Styling subtitle bergaya anime modern (*Anime Clean*, *Classic Yellow*, *Soft Cinema Box*) + pilihan ukuran (*S / M / L*) dan sinkronisasi offset waktu (`±0.5s` / `±0.1s`).
  - Deteksi bahasa subtitle otomatis dan terjemahan ke Bahasa Indonesia / Inggris (Google Translate + fallback NineRouter AI).
- **Skip Opening / Ending**: Integrasi otomatis dengan AniSkip (berbasis MAL ID).
- **Sub / Dub & Hardsub Fallback**: Dukungan multi-provider (Anikoto, AnimeHeaven, Nimegami, Kuramanime Worker, Samehadaku, Animasu).

### Pengalaman Pengguna & Keamanan
- **Favorites & History (Manga + Anime)**: Tersimpan lokal di browser (`localStorage`), lengkap dengan **Export / Import Backup JSON** dan konfirmasi sebelum hapus.
- **Tema Adaptif**: Pilihan **Light / Dark / System** dengan sinkronisasi `theme-color`.
- **Keamanan**: `SafeUrlGuard` terpusat untuk pencegahan SSRF, validasi allowlist `readPath`, token proxy HMAC ber-TTL, rate limiting (`throttle`), HTTP security headers, dan endpoint `/warm` yang fail-closed di production.

## Tech Stack
- **Backend**: PHP 8.2+, Laravel 12, Redis (production cache) / SQLite
- **Frontend**: Blade, Tailwind CSS 3, Alpine.js 3, Vite 7, hls.js
- **Worker (Opsional)**: Node.js (`workers/kuramanime-worker`)
- **Deployment**: Vercel (`vercel-php@0.7.4`)
- **Testing**: Pest 4 & PHPUnit

## Instalasi Lokal

```bash
git clone <repository-url>
cd BiblioCore

composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate

npm install
npm run build
```

Jalankan server pengembangan:

```bash
composer dev
# atau secara terpisah:
php artisan serve
npm run dev
```

## Environment Variables Penting

| Variable | Keterangan |
| --- | --- |
| `APP_KEY` | Kunci aplikasi Laravel (juga dipakai untuk HMAC token proxy) |
| `CACHE_STORE` | `redis` di production (Vercel), `file`/`database` di lokal |
| `WARM_TOKEN` | Token wajib untuk mengakses `/warm` dan `/warm/diag` di non-local |
| `NINEROUTER_BASE_URL` / `NINEROUTER_API_KEY` | Gateway AI opsional untuk fallback terjemahan subtitle |
| `KURAMANIME_WORKER_URL` | URL worker opsional di `workers/kuramanime-worker` |

## Testing & Build

```bash
php artisan test
npm run build
```
