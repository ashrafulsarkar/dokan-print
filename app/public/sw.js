/*
 * DokanPrint service worker: caches the Photo Engine models and WASM runtime so a phone
 * downloads them once (§3), and OpenCV.js for the shop's NID copies (§7.1).
 * Phase 5: it also keeps a small offline page, shown when a page cannot load because the
 * phone or shop PC lost its connection. Pages themselves are never cached: orders must be live.
 */
const CACHE = 'dokanprint-engine-v2';
const SHELL = 'dokanprint-shell-v1';
const OFFLINE = '/offline';
const CACHED = [/^\/models\//, /^\/mediapipe\//, /^\/vendor\/(opencv|ort)\//];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(SHELL)
            .then((cache) => cache.addAll([OFFLINE, '/icons/icon-192.png']))
            .catch(() => undefined)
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
                        .filter(
                            (k) =>
                                (k.startsWith('dokanprint-engine-') &&
                                    k !== CACHE) ||
                                (k.startsWith('dokanprint-shell-') &&
                                    k !== SHELL),
                        )
                        .map((k) => caches.delete(k)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);

    if (
        event.request.mode === 'navigate' &&
        url.origin === self.location.origin
    ) {
        event.respondWith(
            fetch(event.request).catch(async () => {
                const page = await caches.match(OFFLINE);

                return page || Response.error();
            }),
        );

        return;
    }

    if (
        event.request.method !== 'GET' ||
        url.origin !== self.location.origin ||
        !CACHED.some((re) => re.test(url.pathname))
    ) {
        return;
    }

    event.respondWith(
        caches.open(CACHE).then(async (cache) => {
            const hit = await cache.match(event.request);
            if (hit) {
                return hit;
            }
            const res = await fetch(event.request);
            if (res.ok) {
                cache.put(event.request, res.clone());
            }
            return res;
        }),
    );
});

// Tapping a new-order notification brings the order board to the front.
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    event.waitUntil(
        self.clients
            .matchAll({ type: 'window', includeUncontrolled: true })
            .then((list) => {
                const open = list.find((c) =>
                    new URL(c.url).pathname.startsWith('/dashboard'),
                );

                return open
                    ? open.focus()
                    : self.clients.openWindow('/dashboard');
            }),
    );
});
