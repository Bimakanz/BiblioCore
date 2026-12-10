/**
 * Deno Deploy entry point for BiblioCore Media Proxy.
 *
 * Runs the exact same HMAC-authenticated media proxy handler as the Cloudflare
 * Worker, but on Deno Deploy's global edge IPs so HLS upstreams (e.g. nekotube)
 * that rate-limit Cloudflare IPs can stream directly without falling back to
 * Vercel Fast Origin Transfer.
 *
 * Environment variables in Deno Deploy (Project Settings -> Environment Variables):
 *   PROXY_SECRET    = same value as Vercel's MEDIA_PROXY_SECRET (or APP_KEY)
 *   ALLOWED_ORIGIN  = https://biblio-core.vercel.app (optional, defaults to *)
 *   FALLBACK_ORIGIN = https://biblio-core.vercel.app (optional)
 */
import { handleRequest } from './src/index.js';

Deno.serve((request) => {
  const env = {
    PROXY_SECRET: Deno.env.get('PROXY_SECRET') || '',
    ALLOWED_ORIGIN: Deno.env.get('ALLOWED_ORIGIN') || '*',
    FALLBACK_ORIGIN: Deno.env.get('FALLBACK_ORIGIN') || 'https://biblio-core.vercel.app',
  };

  return handleRequest(request, env);
});
