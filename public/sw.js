/*
 * PresensiQR Service Worker
 * -------------------------
 * Tujuan utama:
 * 1. Memenuhi syarat installability PWA (Chrome/Edge menampilkan tombol "Install").
 * 2. Cache aset statis ber-hash (/build/assets/) dan ikon agar muat ulang lebih cepat.
 *
 * Yang TIDAK di-cache:
 * - Halaman HTML terautentikasi / respons Inertia (mencegah kebocoran data antar sesi).
 * - Endpoint API (/api/*) termasuk data presensi.
 * - Permintaan non-GET (POST/PUT/PATCH/DELETE).
 *
 * Naikkan VERSION jika ingin membersihkan cache aset lama setelah deploy besar.
 */
const VERSION = 'presensiqr-v1';
const ASSET_CACHE = `${VERSION}-assets`;
const OFFLINE_FALLBACK = '/offline.html';

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches
      .open(ASSET_CACHE)
      .then((cache) =>
        cache
          .addAll([
            '/site.webmanifest',
            '/icons/icon-192.png',
            '/icons/icon-512.png',
            '/apple-touch-icon.png',
            OFFLINE_FALLBACK,
          ])
          .catch(() => undefined),
      )
      .then(() => self.skipWaiting()),
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) =>
        Promise.all(
          keys
            .filter((key) => key.startsWith('presensiqr-') && key !== ASSET_CACHE)
            .map((key) => caches.delete(key)),
        ),
      )
      .then(() => self.clients.claim()),
  );
});

function isStaticAsset(pathname) {
  return (
    pathname.startsWith('/build/assets/') ||
    pathname.startsWith('/icons/') ||
    pathname === '/apple-touch-icon.png' ||
    pathname === '/favicon.ico' ||
    pathname === '/favicon-16x16.png' ||
    pathname === '/favicon-32x32.png'
  );
}

self.addEventListener('fetch', (event) => {
  const { request } = event;

  if (request.method !== 'GET') {
    return;
  }

  const url = new URL(request.url);
  if (url.origin !== self.location.origin) {
    return;
  }

  // API dan permintaan Inertia (X-Inertia) selalu langsung ke server.
  if (url.pathname.startsWith('/api/') || request.headers.get('X-Inertia')) {
    return;
  }

  // Aset statis ber-hash & ikon: cache-first.
  if (isStaticAsset(url.pathname)) {
    event.respondWith(
      caches.match(request).then((cached) => {
        if (cached) {
          return cached;
        }

        return fetch(request).then((response) => {
          if (response.ok && response.type === 'basic') {
            const copy = response.clone();
            caches.open(ASSET_CACHE).then((cache) => cache.put(request, copy));
          }
          return response;
        });
      }),
    );
    return;
  }

  // Manifest: network-first agar perubahan cepat terdeteksi, fallback ke cache.
  if (url.pathname === '/site.webmanifest') {
    event.respondWith(
      fetch(request)
        .then((response) => {
          if (response.ok) {
            const copy = response.clone();
            caches.open(ASSET_CACHE).then((cache) => cache.put(request, copy));
          }
          return response;
        })
        .catch(() => caches.match(request).then((cached) => cached || Response.error())),
    );
    return;
  }

  // Navigasi halaman: network-only; tampilkan halaman offline statis bila jaringan putus.
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request).catch(() =>
        caches.match(OFFLINE_FALLBACK).then(
          (cached) =>
            cached ||
            new Response('Anda sedang offline. PresensiQR membutuhkan koneksi ke server madrasah.', {
              status: 503,
              headers: { 'Content-Type': 'text/plain; charset=utf-8' },
            }),
        ),
      ),
    );
  }
});
