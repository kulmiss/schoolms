/* SchoolMS service worker. ServiceWorkerController fills in the version and the list of built files. */
const VERSION = '__VERSION__';
const ASSETS = __ASSETS__;
const SHELL = '/offline-shell';
const CACHE = `schoolms-${VERSION}`;

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(CACHE)
            .then((cache) => cache.addAll([SHELL, ...ASSETS]))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) => Promise.all(keys.filter((key) => key.startsWith('schoolms-') && key !== CACHE).map((key) => caches.delete(key))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    // School data is never cached here (offline sync for attendance and marks comes with those modules).
    if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/sanctum/') || url.pathname.startsWith('/auth/')) {
        return;
    }

    // Built files have a hash in their name: cache first, they never change.
    if (url.pathname.startsWith('/build/')) {
        event.respondWith(caches.match(request).then((hit) => hit || fetch(request)));
        return;
    }

    // Pages: network first; offline -> the cached app shell.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(SHELL)));
    }
});
