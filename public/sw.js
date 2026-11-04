const CACHE = 'sinag-shell-v2';
const SHELL = [
    '/',
    '/manifest.webmanifest',
    '/brand/logo-mark.svg',
    '/brand/logo-full.svg',
    '/brand/logo-monochrome.svg',
    '/brand/favicon.svg',
    '/brand/icon-192.png',
    '/brand/icon-512.png',
    '/brand/icon-512-maskable.png',
    '/brand/apple-touch-icon.png',
    '/build/manifest.json',
];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then(async (cache) => {
        await cache.addAll(SHELL);
        const manifest = await fetch('/build/manifest.json').then((response) => response.json()).catch(() => ({}));
        const assets = Object.values(manifest).flatMap((entry) => [entry.file, ...(entry.css ?? [])]).filter(Boolean).map((file) => `/${file}`);
        await cache.addAll(assets);
    }));
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((key) => key !== CACHE).map((key) => caches.delete(key)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET') return;
    event.respondWith(fetch(event.request).catch(() => caches.match(event.request)));
});
