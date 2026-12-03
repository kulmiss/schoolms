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

// Push notifications (Phase 6): show them, and open the right page when tapped.
self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch {
        data = {};
    }
    const title = typeof data.title === 'string' && data.title !== '' ? data.title : 'SchoolMS';
    event.waitUntil(
        self.registration.showNotification(title, {
            body: typeof data.body === 'string' ? data.body : '',
            icon: '/icons/icon-192.png',
            badge: '/icons/icon-192.png',
            tag: typeof data.tag === 'string' ? data.tag : undefined,
            data: { url: typeof data.url === 'string' && data.url.startsWith('/') ? data.url : '/notifications' },
        }),
    );
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = event.notification.data && event.notification.data.url ? event.notification.data.url : '/notifications';
    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windows) => {
            for (const w of windows) {
                if (new URL(w.url).origin === self.location.origin && 'focus' in w) {
                    w.navigate(url);
                    return w.focus();
                }
            }
            return self.clients.openWindow(url);
        }),
    );
});
