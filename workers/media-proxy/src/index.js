/**
 * BiblioCore Media Proxy — Cloudflare Worker
 *
 * Offloads bandwidth-heavy media streaming (HLS playlists/segments, MP4 range
 * requests, VTT subtitles, and fallback manga images) from Vercel Serverless
 * Functions so Vercel's 10 GB/month Fast Origin Transfer limit is never hit.
 *
 * Every request is authenticated with a stateless HMAC-SHA256 token signed by
 * Laravel (AnimeProxyService::signPayload), preventing open-proxy abuse.
 */

const USER_AGENT =
  'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

const DEFAULT_TOKEN_TTL = 43200; // 12 hours
const TOKEN_BUCKET_SECONDS = 21600; // 6-hour bucket for stable CDN cache keys

// Hosts that reject Cloudflare Worker egress IPs with 403/429.
// Pointing segments directly to FALLBACK_ORIGIN avoids a wasted 302 round-trip per chunk.
const DIRECT_FALLBACK_SEGMENT_HOSTS = ['nekotube.cc'];

function shouldUseDirectFallback(rawUrl) {
  try {
    const host = new URL(rawUrl).hostname.toLowerCase();
    return DIRECT_FALLBACK_SEGMENT_HOSTS.some((h) => host === h || host.endsWith('.' + h));
  } catch {
    return false;
  }
}

const textEncoder = new TextEncoder();
const textDecoder = new TextDecoder();

function corsHeaders(env) {
  const origin = (env && env.ALLOWED_ORIGIN) ? env.ALLOWED_ORIGIN : '*';
  return {
    'Access-Control-Allow-Origin': origin,
    'Access-Control-Allow-Methods': 'GET, HEAD, OPTIONS',
    'Access-Control-Allow-Headers': 'Range, Accept, Content-Type',
    'Access-Control-Expose-Headers': 'Content-Length, Content-Range, Accept-Ranges, Content-Type',
    'Access-Control-Max-Age': '86400',
  };
}

function jsonResponse(data, status, env) {
  return new Response(JSON.stringify(data), {
    status,
    headers: {
      'Content-Type': 'application/json; charset=utf-8',
      ...corsHeaders(env),
    },
  });
}

function errorResponse(message, status, env, extraHeaders = {}) {
  return new Response(message, {
    status,
    headers: {
      'Content-Type': 'text/plain; charset=utf-8',
      'Cache-Control': 'no-store',
      ...corsHeaders(env),
      ...extraHeaders,
    },
  });
}

function toBase64Url(bytes) {
  let binary = '';
  for (let i = 0; i < bytes.length; i++) {
    binary += String.fromCharCode(bytes[i]);
  }
  return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

function fromBase64Url(str) {
  const padded = str.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - (str.length % 4)) % 4);
  const binary = atob(padded);
  const bytes = new Uint8Array(binary.length);
  for (let i = 0; i < binary.length; i++) {
    bytes[i] = binary.charCodeAt(i);
  }
  return bytes;
}

function toHex(buffer) {
  const bytes = new Uint8Array(buffer);
  let hex = '';
  for (let i = 0; i < bytes.length; i++) {
    hex += bytes[i].toString(16).padStart(2, '0');
  }
  return hex;
}

function constantTimeEqual(a, b) {
  if (typeof a !== 'string' || typeof b !== 'string' || a.length !== b.length) {
    return false;
  }
  let diff = 0;
  for (let i = 0; i < a.length; i++) {
    diff |= a.charCodeAt(i) ^ b.charCodeAt(i);
  }
  return diff === 0;
}

async function importHmacKey(secret) {
  return crypto.subtle.importKey(
    'raw',
    textEncoder.encode(secret),
    { name: 'HMAC', hash: 'SHA-256' },
    false,
    ['sign']
  );
}

export async function signPayload(payload, secret, ttl = DEFAULT_TOKEN_TTL) {
  const data = { ...payload };
  if (data.exp === undefined) {
    const now = Math.floor(Date.now() / 1000);
    // Quantize exp into 6-hour buckets so identical segments share one CDN-cacheable URL
    const bucketed = Math.ceil(now / TOKEN_BUCKET_SECONDS) * TOKEN_BUCKET_SECONDS + Math.max(TOKEN_BUCKET_SECONDS, ttl);
    data.exp = bucketed;
  }
  const b64 = toBase64Url(textEncoder.encode(JSON.stringify(data)));
  const key = await importHmacKey(secret);
  const sigBuf = await crypto.subtle.sign('HMAC', key, textEncoder.encode(b64));
  const sig = toHex(sigBuf).slice(0, 24);
  return `${b64}.${sig}`;
}

export async function verifyPayload(token, secret) {
  if (!token || !secret) return null;
  const dotIdx = token.indexOf('.');
  if (dotIdx <= 0 || dotIdx === token.length - 1) return null;

  const b64 = token.slice(0, dotIdx);
  const sig = token.slice(dotIdx + 1);
  if (sig.length !== 24) return null;

  const key = await importHmacKey(secret);
  const expectedBuf = await crypto.subtle.sign('HMAC', key, textEncoder.encode(b64));
  const expected = toHex(expectedBuf).slice(0, 24);

  if (!constantTimeEqual(expected, sig)) return null;

  try {
    const json = textDecoder.decode(fromBase64Url(b64));
    const data = JSON.parse(json);
    if (!data || typeof data !== 'object') return null;
    if (data.exp !== undefined && Number(data.exp) < Math.floor(Date.now() / 1000)) {
      return null;
    }
    return data;
  } catch {
    return null;
  }
}

export function isSafeUrl(rawUrl) {
  let parsed;
  try {
    parsed = new URL(rawUrl);
  } catch {
    return false;
  }

  if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
    return false;
  }

  const host = parsed.hostname.toLowerCase().replace(/^\[|\]$/g, '');
  if (!host) return false;

  if (
    host === 'localhost' ||
    host.endsWith('.localhost') ||
    host.endsWith('.local') ||
    host.endsWith('.internal')
  ) {
    return false;
  }

  // Block private/loopback/link-local IPv4 ranges
  const ipv4 = host.match(/^(\d{1,3})\.(\d{1,3})\.(\d{1,3})\.(\d{1,3})$/);
  if (ipv4) {
    const [a, b] = [Number(ipv4[1]), Number(ipv4[2])];
    if (
      a === 0 ||
      a === 10 ||
      a === 127 ||
      (a === 100 && b >= 64 && b <= 127) ||
      (a === 169 && b === 254) ||
      (a === 172 && b >= 16 && b <= 31) ||
      (a === 192 && b === 168) ||
      a >= 224
    ) {
      return false;
    }
  }

  // Block IPv6 loopback / private / link-local / IPv4-mapped / multicast
  if (host.includes(':')) {
    if (
      host === '::1' ||
      host === '::' ||
      host.startsWith('::ffff:') ||
      host.startsWith('fc') ||
      host.startsWith('fd') ||
      /^fe[89ab]/.test(host) ||
      host.startsWith('ff')
    ) {
      return false;
    }
  }

  return true;
}

function buildUpstreamHeaders(referer, extra = {}) {
  const headers = new Headers({
    'User-Agent': USER_AGENT,
    Accept: '*/*',
    ...extra,
  });

  if (referer) {
    headers.set('Referer', referer);
    try {
      const refUrl = new URL(referer);
      headers.set('Origin', `${refUrl.protocol}//${refUrl.host}`);
    } catch {
      // Ignore malformed referer
    }
  }

  return headers;
}

function mangaRefererFor(rawUrl) {
  let host = '';
  try {
    host = new URL(rawUrl).hostname.toLowerCase();
  } catch {
    host = rawUrl.toLowerCase();
  }
  if (host.includes('komiku')) return 'https://komiku.org/';
  if (host.includes('mangapill') || host.includes('readdetectiveconan')) return 'https://mangapill.com/';
  if (host.includes('manganato')) return 'https://readmanganato.com/';
  if (host.includes('komikindo')) return 'https://komikindo.tv/';
  if (host.includes('bacakomik')) return 'https://bacakomik.my/';
  if (host.includes('westmanga')) return 'https://westmanga.site/';
  return 'https://mangadex.org/';
}

function resolveRelativeUrl(base, relative) {
  try {
    return new URL(relative, base).toString();
  } catch {
    return relative;
  }
}

async function rewritePlaylist(content, baseUrl, referer, workerOrigin, secret, fallbackOrigin = '') {
  const lines = content.replace(/\r\n|\r/g, '\n').split('\n');
  const rewritten = [];
  const fallbackBase = fallbackOrigin ? fallbackOrigin.replace(/\/+$/, '') : '';
  let nextLineIsVariantPlaylist = false;

  const buildProxyUrl = async (absolute, forceKind = null) => {
    const token = await signPayload({ u: absolute, r: referer ?? null }, secret);
    const isPlaylist = forceKind === 'playlist'
      ? true
      : (forceKind === 'segment' ? false : absolute.includes('.m3u8'));
    if (!isPlaylist && fallbackBase && shouldUseDirectFallback(absolute)) {
      return `${fallbackBase}/anime/proxy/segment?t=${encodeURIComponent(token)}`;
    }
    const path = isPlaylist ? '/playlist' : '/segment';
    return `${workerOrigin}${path}?t=${encodeURIComponent(token)}`;
  };

  for (let line of lines) {
    const trim = line.trim();
    if (!trim) {
      rewritten.push(line);
      continue;
    }

    if (!trim.startsWith('#')) {
      const absolute = resolveRelativeUrl(baseUrl, trim);
      const kind = nextLineIsVariantPlaylist ? 'playlist' : null;
      nextLineIsVariantPlaylist = false;
      rewritten.push(await buildProxyUrl(absolute, kind));
    } else {
      nextLineIsVariantPlaylist = trim.startsWith('#EXT-X-STREAM-INF:');
      if (trim.includes('URI="')) {
        const isKeyOrMap = trim.startsWith('#EXT-X-KEY:') || trim.startsWith('#EXT-X-MAP:');
        const isMediaPlaylist = trim.startsWith('#EXT-X-MEDIA:')
          && (trim.includes('TYPE=AUDIO') || trim.includes('TYPE=SUBTITLES'));
        const forceKind = isKeyOrMap ? 'segment' : (isMediaPlaylist ? 'playlist' : null);

        const matches = [...line.matchAll(/URI="([^"]+)"/g)];
        let updated = line;
        for (const m of matches) {
          const absolute = resolveRelativeUrl(baseUrl, m[1]);
          const proxied = await buildProxyUrl(absolute, forceKind);
          updated = updated.replace(m[0], `URI="${proxied}"`);
        }
        rewritten.push(updated);
      } else {
        rewritten.push(line);
      }
    }
  }

  return rewritten.join('\n');
}

async function handlePlaylist(tokenData, requestUrl, env, fetchImpl) {
  const upstream = await fetchImpl(tokenData.u, {
    headers: buildUpstreamHeaders(tokenData.r),
    redirect: 'follow',
  });

  if (!upstream.ok) {
    return errorResponse('Unable to fetch playlist from source.', 502, env);
  }

  const content = await upstream.text();
  if (!content.includes('#EXTM3U')) {
    return errorResponse('Invalid HLS playlist from source.', 502, env);
  }

  const rewritten = await rewritePlaylist(
    content,
    upstream.url || tokenData.u,
    tokenData.r ?? null,
    requestUrl.origin,
    env.PROXY_SECRET,
    env.FALLBACK_ORIGIN || ''
  );

  return new Response(rewritten, {
    status: 200,
    headers: {
      'Content-Type': 'application/vnd.apple.mpegurl',
      'Cache-Control': 'public, max-age=60, s-maxage=300',
      ...corsHeaders(env),
    },
  });
}

async function handleSegment(tokenData, token, env, fetchImpl) {
  const upstream = await fetchImpl(tokenData.u, {
    headers: buildUpstreamHeaders(tokenData.r),
    redirect: 'follow',
  });

  if (!upstream.ok) {
    if ((upstream.status === 429 || upstream.status === 403) && env && env.FALLBACK_ORIGIN) {
      const fallbackBase = env.FALLBACK_ORIGIN.replace(/\/+$/, '');
      return new Response(null, {
        status: 302,
        headers: {
          Location: `${fallbackBase}/anime/proxy/segment?t=${encodeURIComponent(token)}`,
          'Cache-Control': 'no-store',
          ...corsHeaders(env),
        },
      });
    }

    return errorResponse('Unable to fetch segment from source.', 502, env, {
      'X-Upstream-Status': String(upstream.status),
    });
  }

  const pathname = new URL(tokenData.u).pathname.toLowerCase();
  const contentType = pathname.endsWith('.ts')
    ? 'video/mp2t'
    : upstream.headers.get('Content-Type') || 'application/octet-stream';

  const headers = new Headers({
    'Content-Type': contentType,
    'Cache-Control': 'public, max-age=86400, s-maxage=86400',
    ...corsHeaders(env),
  });

  const contentLength = upstream.headers.get('Content-Length');
  if (contentLength) {
    headers.set('Content-Length', contentLength);
  }

  return new Response(upstream.body, {
    status: 200,
    headers,
  });
}

async function handleFile(tokenData, token, request, env, fetchImpl) {
  const extra = {};
  const range = request.headers.get('Range');
  if (range) {
    extra.Range = range;
  }

  const upstream = await fetchImpl(tokenData.u, {
    method: request.method === 'HEAD' ? 'HEAD' : 'GET',
    headers: buildUpstreamHeaders(tokenData.r, extra),
    redirect: 'follow',
  });

  if (upstream.status >= 400 && upstream.status !== 416) {
    if ((upstream.status === 403 || upstream.status === 429 || upstream.status === 503) && env && env.FALLBACK_ORIGIN) {
      const fallbackBase = env.FALLBACK_ORIGIN.replace(/\/+$/, '');
      return new Response(null, {
        status: 302,
        headers: {
          Location: `${fallbackBase}/anime/proxy/file?t=${encodeURIComponent(token)}`,
          'Cache-Control': 'no-store',
          ...corsHeaders(env),
        },
      });
    }

    return errorResponse('Unable to stream media file from source.', 502, env, {
      'X-Upstream-Status': String(upstream.status),
    });
  }

  const headers = new Headers({
    'Content-Type': upstream.headers.get('Content-Type') || 'video/mp4',
    'Accept-Ranges': upstream.headers.get('Accept-Ranges') || 'bytes',
    'Cache-Control': 'private, max-age=0, no-store',
    ...corsHeaders(env),
  });

  for (const h of ['Content-Length', 'Content-Range']) {
    const val = upstream.headers.get(h);
    if (val) headers.set(h, val);
  }

  return new Response(request.method === 'HEAD' ? null : upstream.body, {
    status: upstream.status,
    headers,
  });
}

async function handleSubtitle(tokenData, env, fetchImpl) {
  const upstream = await fetchImpl(tokenData.u, {
    headers: buildUpstreamHeaders(tokenData.r),
    redirect: 'follow',
  });

  if (!upstream.ok) {
    return errorResponse('Unable to fetch subtitle.', 502, env);
  }

  const raw = await upstream.text();
  if (raw.includes('#xywh=') || raw.includes('thumbnails/sprite')) {
    return new Response('WEBVTT\n\n', {
      status: 200,
      headers: {
        'Content-Type': 'text/vtt; charset=utf-8',
        'Cache-Control': 'public, max-age=3600, s-maxage=86400',
        ...corsHeaders(env),
      },
    });
  }

  // Convert SubRip (.srt) tracks (e.g. OpenSubtitles) into WebVTT on the fly.
  const cleaned = raw.replace(/^\uFEFF/, '').replace(/\r\n?/g, '\n');
  const content = /^\s*WEBVTT\b/i.test(cleaned)
    ? cleaned
    : 'WEBVTT\n\n' + cleaned.replace(/(\d{2}:\d{2}:\d{2}),(\d{3})\s*-->\s*(\d{2}:\d{2}:\d{2}),(\d{3})/g, '$1.$2 --> $3.$4').replace(/^\n+/, '');

  return new Response(content, {
    status: 200,
    headers: {
      'Content-Type': 'text/vtt; charset=utf-8',
      'Cache-Control': 'public, max-age=3600, s-maxage=86400',
      ...corsHeaders(env),
    },
  });
}

async function handleImage(tokenData, env, fetchImpl) {
  const referer = tokenData.r || mangaRefererFor(tokenData.u);
  const upstream = await fetchImpl(tokenData.u, {
    headers: buildUpstreamHeaders(referer, {
      Accept: 'image/avif,image/webp,image/apng,image/svg+xml,image/*,*/*;q=0.8',
    }),
    redirect: 'follow',
  });

  if (!upstream.ok) {
    return errorResponse('Unable to fetch image.', 502, env);
  }

  const contentType = (upstream.headers.get('Content-Type') || 'image/jpeg').toLowerCase();
  if (contentType.includes('text/html') || contentType.includes('application/xhtml')) {
    return errorResponse('Upstream returned non-image content.', 502, env);
  }

  const headers = new Headers({
    'Content-Type': upstream.headers.get('Content-Type') || 'image/jpeg',
    'Cache-Control': 'public, max-age=604800, s-maxage=604800, immutable',
    ...corsHeaders(env),
  });

  const contentLength = upstream.headers.get('Content-Length');
  if (contentLength) {
    headers.set('Content-Length', contentLength);
  }

  return new Response(upstream.body, {
    status: 200,
    headers,
  });
}

export async function handleRequest(request, env, fetchImpl = fetch) {
  if (request.method === 'OPTIONS') {
    return new Response(null, {
      status: 204,
      headers: corsHeaders(env),
    });
  }

  if (request.method !== 'GET' && request.method !== 'HEAD') {
    return errorResponse('Method Not Allowed', 405, env);
  }

  const url = new URL(request.url);
  const path = url.pathname.replace(/\/+$/, '') || '/';

  if (path === '/' || path === '/health') {
    return jsonResponse({ ok: true, service: 'bibliocore-media-proxy' }, 200, env);
  }

  if (!env || !env.PROXY_SECRET) {
    return errorResponse('Worker PROXY_SECRET is not configured.', 500, env);
  }

  const token = url.searchParams.get('t') || '';
  const tokenData = await verifyPayload(token, env.PROXY_SECRET);
  if (!tokenData || typeof tokenData.u !== 'string' || !isSafeUrl(tokenData.u)) {
    return errorResponse('Invalid or expired proxy token.', 403, env);
  }

  switch (path) {
    case '/playlist':
      return handlePlaylist(tokenData, url, env, fetchImpl);
    case '/segment':
      return handleSegment(tokenData, token, env, fetchImpl);
    case '/file':
      return handleFile(tokenData, token, request, env, fetchImpl);
    case '/subtitle':
      return handleSubtitle(tokenData, env, fetchImpl);
    case '/image':
      return handleImage(tokenData, env, fetchImpl);
    default:
      return errorResponse('Not Found', 404, env);
  }
}

export default {
  fetch(request, env) {
    return handleRequest(request, env);
  },
};
