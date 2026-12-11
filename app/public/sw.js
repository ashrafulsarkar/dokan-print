/*
 * DokanPrint service worker: caches the Photo Engine models and WASM runtime so a phone
 * downloads them once (§3), and OpenCV.js for the shop's NID copies (§7.1). Everything else goes straight to the network.
 */
const CACHE = 'dokanprint-engine-v2';
const CACHED = [/^\/models\//, /^\/mediapipe\//, /^\/vendor\/opencv\//];

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter(
                            (k) =>
                                k.startsWith('dokanprint-engine-') &&
                                k !== CACHE,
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
