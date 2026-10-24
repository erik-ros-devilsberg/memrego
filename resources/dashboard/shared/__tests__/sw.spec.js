import { describe, it, expect, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';

// public/sw.js is a plain worker script, served as is and never bundled, so it
// runs here against a fake worker scope instead of being imported.
const source = readFileSync(resolve(__dirname, '../../../../public/sw.js'), 'utf8');

function fakeCaches(names = []) {
    const stores = new Map(names.map((name) => [name, new Map()]));

    return {
        stores,
        open: vi.fn(async (name) => {
            if (!stores.has(name)) {
                stores.set(name, new Map());
            }
            const store = stores.get(name);
            return {
                addAll: vi.fn(async (urls) => urls.forEach((url) => store.set(url, `cached ${url}`))),
                put: vi.fn(),
            };
        }),
        keys: vi.fn(async () => [...stores.keys()]),
        delete: vi.fn(async (name) => stores.delete(name)),
        match: vi.fn(async (url) => {
            for (const store of stores.values()) {
                if (store.has(url)) {
                    return store.get(url);
                }
            }
            return undefined;
        }),
    };
}

function worker({ caches = fakeCaches(), fetch = vi.fn(async () => 'network'), preload = false } = {}) {
    const listeners = {};
    const self = {
        addEventListener: (type, listener) => { listeners[type] = listener; },
        skipWaiting: vi.fn(async () => {}),
        clients: { claim: vi.fn(async () => {}) },
        registration: { navigationPreload: preload ? { enable: vi.fn(async () => {}) } : undefined },
    };

    new Function('self', 'caches', 'fetch', 'Response', source)(self, caches, fetch, { error: () => 'error' });

    async function dispatch(type, extra = {}) {
        let waited = Promise.resolve();
        let responded;
        const event = {
            ...extra,
            waitUntil: (promise) => { waited = promise; },
            respondWith: (response) => { responded = response; },
        };
        listeners[type](event);
        await waited;
        return { responded: responded === undefined ? undefined : await responded };
    }

    return { self, caches, fetch, dispatch };
}

const navigation = (url = 'http://hub.test/projects') => ({ request: { url, mode: 'navigate', method: 'GET' } });

describe('the service worker', () => {
    it('precaches only the offline page, in a memrego cache', async () => {
        const sw = worker();

        await sw.dispatch('install');

        const names = [...sw.caches.stores.keys()];
        expect(names).toHaveLength(1);
        expect(names[0]).toMatch(/^memrego-/);
        expect([...sw.caches.stores.get(names[0]).keys()]).toEqual(['/offline.html']);
        expect(sw.self.skipWaiting).toHaveBeenCalled();
    });

    it('deletes older memrego caches on activate and leaves everything else alone', async () => {
        const sw = worker({ caches: fakeCaches(['memrego-offline-v0', 'someone-else']) });
        await sw.dispatch('install');
        const current = [...sw.caches.stores.keys()].find((name) => name !== 'memrego-offline-v0' && name !== 'someone-else');

        await sw.dispatch('activate');

        expect([...sw.caches.stores.keys()].sort()).toEqual([current, 'someone-else'].sort());
        expect(sw.self.clients.claim).toHaveBeenCalled();
    });

    it('turns on navigation preload where the browser has it', async () => {
        const sw = worker({ preload: true });

        await sw.dispatch('activate');

        expect(sw.self.registration.navigationPreload.enable).toHaveBeenCalled();
    });

    it.each([
        ['a build asset', { url: 'http://hub.test/build/assets/app-1a2b.js', mode: 'no-cors', method: 'GET' }],
        ['an API call', { url: 'http://hub.test/api/projects', mode: 'cors', method: 'GET' }],
        ['the CSRF cookie', { url: 'http://hub.test/sanctum/csrf-cookie', mode: 'cors', method: 'GET' }],
        ['a write', { url: 'http://hub.test/api/projects/memrego/stories', mode: 'cors', method: 'POST' }],
        ['an image', { url: 'http://hub.test/logo/memrego-logo-256x256.webp', mode: 'no-cors', method: 'GET' }],
    ])('does not answer %s', async (_, request) => {
        const sw = worker();

        const { responded } = await sw.dispatch('fetch', { request });

        expect(responded).toBeUndefined();
        expect(sw.fetch).not.toHaveBeenCalled();
    });

    it('sends a page navigation to the network and caches nothing', async () => {
        const sw = worker();
        await sw.dispatch('install');
        sw.caches.open.mockClear();

        const { responded } = await sw.dispatch('fetch', navigation());

        expect(responded).toBe('network');
        expect(sw.fetch).toHaveBeenCalledWith(navigation().request);
        expect(sw.caches.match).not.toHaveBeenCalled();
        expect(sw.caches.open).not.toHaveBeenCalled();
    });

    it('uses the preloaded navigation response when there is one', async () => {
        const sw = worker();

        const { responded } = await sw.dispatch('fetch', { ...navigation(), preloadResponse: Promise.resolve('preloaded') });

        expect(responded).toBe('preloaded');
        expect(sw.fetch).not.toHaveBeenCalled();
    });

    it('shows the offline page when the network fails', async () => {
        const sw = worker({ fetch: vi.fn(async () => { throw new TypeError('Failed to fetch'); }) });
        await sw.dispatch('install');

        const { responded } = await sw.dispatch('fetch', navigation());

        expect(responded).toBe('cached /offline.html');
    });

    it('shows the offline page when the preloaded navigation fails', async () => {
        const sw = worker();
        await sw.dispatch('install');
        const preloadResponse = Promise.reject(new TypeError('Failed to fetch'));
        preloadResponse.catch(() => {});

        const { responded } = await sw.dispatch('fetch', { ...navigation(), preloadResponse });

        expect(responded).toBe('cached /offline.html');
    });

    it('answers with a network error when the offline page is missing too', async () => {
        const sw = worker({ fetch: vi.fn(async () => { throw new TypeError('Failed to fetch'); }) });

        const { responded } = await sw.dispatch('fetch', navigation());

        expect(responded).toBe('error');
    });
});
