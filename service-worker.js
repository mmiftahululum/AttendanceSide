const CACHE_NAME = 'hackattend-static-v4';

const STATIC_ASSETS = [
    './offline.html',
    './manifest.json',
    './assets/css/app.css',
    './assets/js/app.js',
    './assets/js/components/login-app.js',
    './assets/js/components/dashboard-app.js',
    './assets/js/components/history-app.js',
    './assets/icons/icon-192.svg',
    './assets/icons/icon-192.png',
    './assets/icons/icon-512.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME).then((cache) => cache.addAll(STATIC_ASSETS))
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys().then((keys) =>
            Promise.all(
                keys
                    .filter((key) => key !== CACHE_NAME)
                    .map((key) => caches.delete(key))
            )
        )
    );
    self.clients.claim();
});

function isStaticAssetRequest(url) {
    const scopePath = new URL(self.registration.scope).pathname.replace(/\/+$/, '');
    const relativePath = url.pathname.startsWith(scopePath)
        ? url.pathname.slice(scopePath.length)
        : url.pathname;

    if (relativePath.startsWith('/api/') || relativePath.endsWith('.php')) {
        return false;
    }

    return (
        relativePath.startsWith('/assets/')
        || relativePath === '/manifest.json'
        || relativePath === '/offline.html'
    );
}

self.addEventListener('fetch', (event) => {
    const request = event.request;
    if (request.method !== 'GET') {
        return;
    }

    const url = new URL(request.url);
    if (url.origin !== self.location.origin) {
        return;
    }

    // Jangan pernah cache API atau halaman dinamis PHP yang berisi sesi/data sensitif.
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match('./offline.html'))
        );
        return;
    }

    if (!isStaticAssetRequest(url)) {
        return;
    }

    event.respondWith(
        caches.match(request).then((cached) => {
            if (cached) {
                return cached;
            }
            return fetch(request).then((networkResp) => {
                if (networkResp && networkResp.status === 200 && networkResp.type === 'basic') {
                    const copy = networkResp.clone();
                    caches.open(CACHE_NAME).then((cache) => cache.put(request, copy));
                }
                return networkResp;
            });
        })
    );
});
