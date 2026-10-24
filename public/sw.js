/*
 * Hand-written, not generated, and deliberately minimal: it exists so the
 * dashboard can be installed and says plainly when there is no connection.
 *
 * It answers page navigations only, always from the network, and falls back to
 * the precached offline page when the network fails (it carries its logo
 * inline, as no other request is answered offline). Everything else (build
 * assets, API, Sanctum, auth, writes) never reaches it, so it caches no app code
 * and nothing signed-in: the shell stays no-store and points at the current
 * hashed build, and a deploy never needs a cache bump.
 *
 * Bump CACHE only when PRECACHE or offline.html changes. addAll is atomic: a
 * missing file here means the worker does not install.
 *
 * Kill switch: if this worker ever misbehaves, ship an sw.js that calls
 * self.registration.unregister() on activate.
 */

const CACHE = 'memrego-offline-v1';
const OFFLINE = '/offline.html';
const PRECACHE = [OFFLINE];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        Promise.all([
            caches.keys().then((keys) =>
                Promise.all(
                    keys
                        // Only our own older caches; anything else on the origin is not ours.
                        .filter((key) => key.startsWith('memrego-') && key !== CACHE)
                        .map((key) => caches.delete(key)),
                ),
            ),
            // Starts the page request while the worker boots, so a navigation
            // does not wait on the worker.
            self.registration.navigationPreload?.enable(),
        ]).then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') {
        return;
    }

    event.respondWith(
        (async () => {
            try {
                return (await event.preloadResponse) || (await fetch(event.request));
            } catch {
                return (await caches.match(OFFLINE)) || Response.error();
            }
        })(),
    );
});
