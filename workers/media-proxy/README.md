# BiblioCore Media Proxy (Cloudflare Worker)

Proxy ringan berbasis Cloudflare Workers untuk memindahkan traffic media berukuran besar (HLS `.ts` segment, streaming MP4, playlist `.m3u8`, subtitle `.vtt`, dan fallback gambar manga) keluar dari Serverless Function Vercel agar tidak kena limit **Fast Origin Transfer (10 GB/bulan)**.

Semua endpoint diamankan dengan token HMAC-SHA256 (`?t=...`) yang ditandatangani oleh Laravel, sehingga worker ini tidak bisa disalahgunakan sebagai open proxy.

## Cara Deploy (Gratis di Cloudflare Workers)

1. Masuk ke folder worker dan login Cloudflare:
   ```bash
   cd workers/media-proxy
   npm install
   npx wrangler login
   ```

2. Buat secret acak (panjang >= 32 karakter) lalu simpan ke Cloudflare Worker:
   ```bash
   npx wrangler secret put PROXY_SECRET
   ```
   *(Paste secret acak, misalnya hasil `openssl rand -hex 32`)*

3. Deploy worker:
   ```bash
   npm run deploy
   ```
   Catat URL worker yang muncul, misalnya:
   `https://bibliocore-media-proxy.<subdomain-kamu>.workers.dev`

4. Tambahkan 2 Environment Variable ini di **Vercel Dashboard → Project Settings → Environment Variables**:
   - `MEDIA_PROXY_URL` = `https://bibliocore-media-proxy.<subdomain-kamu>.workers.dev`
   - `MEDIA_PROXY_SECRET` = *(sama persis dengan `PROXY_SECRET` yang kamu masukkan di langkah 2)*

5. Redeploy project Vercel kamu. Selesai! Mulai saat itu, semua streaming video & gambar fallback langsung lewat Cloudflare Workers.

## Test Lokal

```bash
npm test
```
