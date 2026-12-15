/**
 * DeepRecall Progressive Web App Service Worker
 * Local-First caching strategy:
 *  - App shell & static assets: Stale-While-Revalidate
 *  - Read-only Vault/Graph GET APIs: Network-First with Offline Cache Fallback
 *  - Navigation: Network-First -> Cached App Shell -> Offline Page
 *  - Mutations (POST/PUT/DELETE) & MCP/AI/Admin endpoints: Always Network-Only
 */

const CACHE_VERSION = 'v1';
const STATIC_CACHE = `deeprecall-static-${CACHE_VERSION}`;
const API_CACHE = `deeprecall-api-${CACHE_VERSION}`;
const CDN_CACHE = `deeprecall-cdn-${CACHE_VERSION}`;

const APP_SHELL_URLS = [
  './',
  './index.php',
  './offline.html',
  './manifest.webmanifest',
  './assets/css/app.css',
  './assets/js/i18n.js',
  './assets/js/editor.js',
  './assets/js/brain-map.js',
  './assets/js/app.js',
  './assets/img/logo.svg',
  './assets/img/logo.jpg',
  './assets/img/icons/icon-192.png',
  './assets/img/icons/icon-512.png',
  './assets/img/icons/apple-touch-icon.png'
];

const CACHEABLE_API_PATTERNS = [
  '/api/notes.php',
  '/api/graph.php',
  '/api/contract.php',
  '/api/tokens.php',
  '/api/verify.php'
];

const NEVER_CACHE_PATTERNS = [
  '/api/mcp.php',
  '/api/admin_cli.php',
  '/api/deepseek.php',
  '/api/gemini_image.php',
  '/api/ingest.php',
  '/api/sync_feed.php'
];

const ALLOWED_CDN_HOSTS = [
  'cdn.tailwindcss.com',
  'cdnjs.cloudflare.com'
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(STATIC_CACHE).then(async (cache) => {
      // Cache each shell file individually so a single missing optional asset never aborts install
      await Promise.allSettled(
        APP_SHELL_URLS.map((url) =>
          cache.add(new Request(url, { cache: 'reload' })).catch(() => null)
        )
      );
    })
  );
});

self.addEventListener('activate', (event) => {
  const activeCaches = new Set([STATIC_CACHE, API_CACHE, CDN_CACHE]);
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(
        keys
          .filter((key) => key.startsWith('deeprecall-') && !activeCaches.has(key))
          .map((key) => caches.delete(key))
      )
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
});

self.addEventListener('fetch', (event) => {
  const { request } = event;

  // Never intercept non-GET requests (note saves, ingest uploads, MCP RPC, CLI commands)
  if (request.method !== 'GET') return;

  const url = new URL(request.url);
  const isSameOrigin = url.origin === self.location.origin;

  // Always bypass live sync/MCP/AI endpoints
  if (isSameOrigin && NEVER_CACHE_PATTERNS.some((p) => url.pathname.endsWith(p))) {
    return;
  }

  // 1. Navigation requests (HTML shell): Network-First, fallback to cached index.php, then offline.html
  if (request.mode === 'navigate' && isSameOrigin) {
    event.respondWith(
      fetch(request)
        .then((response) => {
          if (response && response.ok) {
            const clone = response.clone();
            caches.open(STATIC_CACHE).then((cache) => cache.put('./index.php', clone));
          }
          return response;
        })
        .catch(async () => {
          const cached = await caches.match('./index.php') || await caches.match('./');
          return cached || caches.match('./offline.html');
        })
    );
    return;
  }

  // 2. Read-only API GETs (notes, graph, contract, tokens, verify): Network-First with Offline Fallback
  if (isSameOrigin && CACHEABLE_API_PATTERNS.some((p) => url.pathname.endsWith(p))) {
    event.respondWith(
      fetch(request)
        .then((response) => {
          if (response && response.ok) {
            const clone = response.clone();
            caches.open(API_CACHE).then((cache) => cache.put(request, clone));
          }
          return response;
        })
        .catch(async () => {
          const cached = await caches.match(request);
          if (cached) return cached;
          return new Response(
            JSON.stringify({ ok: false, offline: true, error: 'Offline: önbellekte veri bulunamadı.' }),
            { status: 503, headers: { 'Content-Type': 'application/json; charset=utf-8' } }
          );
        })
    );
    return;
  }

  // 3. Same-origin static assets: Stale-While-Revalidate
  if (isSameOrigin) {
    event.respondWith(
      caches.match(request).then((cached) => {
        const networkFetch = fetch(request)
          .then((response) => {
            if (response && response.ok) {
              const clone = response.clone();
              caches.open(STATIC_CACHE).then((cache) => cache.put(request, clone));
            }
            return response;
          })
          .catch(() => cached);
        return cached || networkFetch;
      })
    );
    return;
  }

  // 4. Allowed CDN scripts (Tailwind, pdf.js): Stale-While-Revalidate
  if (ALLOWED_CDN_HOSTS.includes(url.hostname)) {
    event.respondWith(
      caches.match(request).then((cached) => {
        const networkFetch = fetch(request)
          .then((response) => {
            if (response && (response.ok || response.type === 'opaque')) {
              const clone = response.clone();
              caches.open(CDN_CACHE).then((cache) => cache.put(request, clone));
            }
            return response;
          })
          .catch(() => cached);
        return cached || networkFetch;
      })
    );
  }
});
