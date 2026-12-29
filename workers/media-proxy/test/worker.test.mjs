import test from 'node:test';
import assert from 'node:assert/strict';
import {
  handleRequest,
  isSafeUrl,
  signPayload,
  verifyPayload,
} from '../src/index.js';

const SECRET = 'test-shared-secret-key-32-chars-minimum';
const ENV = { PROXY_SECRET: SECRET, ALLOWED_ORIGIN: '*' };

test('health endpoint responds with ok', async () => {
  const res = await handleRequest(new Request('https://proxy.example.workers.dev/health'), ENV);
  assert.equal(res.status, 200);
  const body = await res.json();
  assert.equal(body.ok, true);
  assert.equal(res.headers.get('Access-Control-Allow-Origin'), '*');
});

test('OPTIONS preflight returns 204 with CORS headers', async () => {
  const res = await handleRequest(
    new Request('https://proxy.example.workers.dev/segment', { method: 'OPTIONS' }),
    ENV
  );
  assert.equal(res.status, 204);
  assert.match(res.headers.get('Access-Control-Allow-Headers') || '', /Range/);
});

test('signPayload and verifyPayload round-trip and reject tampered/expired tokens', async () => {
  const token = await signPayload({ u: 'https://cdn.example.com/a.ts', r: 'https://ref.example.com/' }, SECRET);
  const parsed = await verifyPayload(token, SECRET);
  assert.equal(parsed.u, 'https://cdn.example.com/a.ts');
  assert.equal(parsed.r, 'https://ref.example.com/');

  // Tampered signature
  const tampered = token.slice(0, -1) + (token.endsWith('a') ? 'b' : 'a');
  assert.equal(await verifyPayload(tampered, SECRET), null);

  // Expired token
  const expired = await signPayload({ u: 'https://cdn.example.com/a.ts', exp: 1000 }, SECRET);
  assert.equal(await verifyPayload(expired, SECRET), null);
});

test('isSafeUrl blocks private and loopback targets', () => {
  assert.equal(isSafeUrl('https://cdn.example.com/video.mp4'), true);
  assert.equal(isSafeUrl('http://127.0.0.1/secret'), false);
  assert.equal(isSafeUrl('http://localhost:8000/admin'), false);
  assert.equal(isSafeUrl('http://169.254.169.254/latest/meta-data'), false);
  assert.equal(isSafeUrl('http://10.0.0.1/internal'), false);
  assert.equal(isSafeUrl('http://192.168.1.5/router'), false);
  assert.equal(isSafeUrl('file:///etc/passwd'), false);
});

test('segment endpoint verifies token and streams video/mp2t with referer', async () => {
  const token = await signPayload(
    { u: 'https://cdn.example.com/seg001.ts', r: 'https://player.example.com/watch' },
    SECRET
  );

  let capturedHeaders;
  const mockFetch = async (url, init) => {
    assert.equal(url, 'https://cdn.example.com/seg001.ts');
    capturedHeaders = init.headers;
    return new Response(new Uint8Array([1, 2, 3, 4]), {
      status: 200,
      headers: { 'Content-Type': 'application/octet-stream', 'Content-Length': '4' },
    });
  };

  const res = await handleRequest(
    new Request(`https://proxy.example.workers.dev/segment?t=${encodeURIComponent(token)}`),
    ENV,
    mockFetch
  );

  assert.equal(res.status, 200);
  assert.equal(res.headers.get('Content-Type'), 'video/mp2t');
  assert.equal(capturedHeaders.get('Referer'), 'https://player.example.com/watch');
  assert.equal(capturedHeaders.get('Origin'), 'https://player.example.com');
  const buf = new Uint8Array(await res.arrayBuffer());
  assert.deepEqual([...buf], [1, 2, 3, 4]);
});

test('file endpoint forwards Range header and preserves 206 Partial Content', async () => {
  const token = await signPayload(
    { u: 'https://cdn.example.com/ep1.mp4', r: 'https://animeheaven.me/' },
    SECRET
  );

  let forwardedRange;
  const mockFetch = async (_url, init) => {
    forwardedRange = init.headers.get('Range');
    return new Response('0123456789', {
      status: 206,
      headers: {
        'Content-Type': 'video/mp4',
        'Content-Length': '10',
        'Content-Range': 'bytes 0-9/1000',
        'Accept-Ranges': 'bytes',
      },
    });
  };

  const res = await handleRequest(
    new Request(`https://proxy.example.workers.dev/file?t=${encodeURIComponent(token)}`, {
      headers: { Range: 'bytes=0-9' },
    }),
    ENV,
    mockFetch
  );

  assert.equal(forwardedRange, 'bytes=0-9');
  assert.equal(res.status, 206);
  assert.equal(res.headers.get('Content-Range'), 'bytes 0-9/1000');
  assert.equal(await res.text(), '0123456789');
});

test('file endpoint redirects to FALLBACK_ORIGIN when upstream blocks Cloudflare egress', async () => {
  const token = await signPayload(
    { u: 'https://pixeldrain.com/api/file/ufLXYVtA', r: null },
    SECRET
  );

  const mockFetch = async () => new Response('Forbidden', { status: 403 });
  const res = await handleRequest(
    new Request(`https://proxy.example.workers.dev/file?t=${encodeURIComponent(token)}`),
    { ...ENV, FALLBACK_ORIGIN: 'https://biblio-core.vercel.app' },
    mockFetch
  );

  assert.equal(res.status, 302);
  assert.equal(
    res.headers.get('Location'),
    `https://biblio-core.vercel.app/anime/proxy/file?t=${encodeURIComponent(token)}`
  );
});

test('playlist endpoint rewrites segments and nested m3u8 to worker URLs', async () => {
  const token = await signPayload(
    { u: 'https://cdn.example.com/hls/master.m3u8', r: 'https://ref.example.com/' },
    SECRET
  );

  const mockFetch = async () =>
    new Response(
      '#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=800000\n720p/index.m3u8\nseg1.ts\n',
      { status: 200 }
    );

  const res = await handleRequest(
    new Request(`https://proxy.example.workers.dev/playlist?t=${encodeURIComponent(token)}`),
    ENV,
    mockFetch
  );

  assert.equal(res.status, 200);
  const text = await res.text();
  assert.match(text, /https:\/\/proxy\.example\.workers\.dev\/playlist\?t=/);
  assert.match(text, /https:\/\/proxy\.example\.workers\.dev\/segment\?t=/);
});

test('image endpoint rejects HTML responses and applies manga referer', async () => {
  const token = await signPayload({ u: 'https://uploads.mangadex.org/data/abc/1.jpg', r: null }, SECRET);

  let seenReferer;
  const mockFetchOk = async (_url, init) => {
    seenReferer = init.headers.get('Referer');
    return new Response(new Uint8Array([0xff, 0xd8, 0xff]), {
      status: 200,
      headers: { 'Content-Type': 'image/jpeg' },
    });
  };

  const okRes = await handleRequest(
    new Request(`https://proxy.example.workers.dev/image?t=${encodeURIComponent(token)}`),
    ENV,
    mockFetchOk
  );
  assert.equal(okRes.status, 200);
  assert.equal(seenReferer, 'https://mangadex.org/');

  const mockFetchHtml = async () =>
    new Response('<html>Blocked</html>', {
      status: 200,
      headers: { 'Content-Type': 'text/html' },
    });
  const badRes = await handleRequest(
    new Request(`https://proxy.example.workers.dev/image?t=${encodeURIComponent(token)}`),
    ENV,
    mockFetchHtml
  );
  assert.equal(badRes.status, 502);
});

test('subtitle endpoint converts SRT to WebVTT automatically', async () => {
  const token = await signPayload(
    { u: 'https://subs5.strem.io/en/download/subencoding-stremio-utf8/src-api/file/123', r: null },
    SECRET
  );

  const mockFetch = async () =>
    new Response('\uFEFF1\r\n00:00:01,876 --> 00:00:05,422\r\nHalo Dunia\r\n', { status: 200 });

  const res = await handleRequest(
    new Request(`https://proxy.example.workers.dev/subtitle?t=${encodeURIComponent(token)}`),
    ENV,
    mockFetch
  );

  assert.equal(res.status, 200);
  assert.match(res.headers.get('content-type') || '', /text\/vtt/i);
  const body = await res.text();
  assert.ok(body.startsWith('WEBVTT\n\n'));
  assert.match(body, /00:00:01\.876 --> 00:00:05\.422/);
});
