import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useSubmissionsStore } from '../submissions.js';

function submission(overrides = {}) {
    return { id: 1, type: 'bug', title: 'Login broken', body: 'Details', status: 'new', can: { update: true }, ...overrides };
}

// Route fetch by URL + method: the /submissions GET answers the list; POST/PATCH
// echo the sent body merged onto a base row.
function mockApi({ index = [], canCreate = true, write } = {}) {
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.split('?')[0].endsWith('/submissions')) {
            return { ok: true, status: 200, json: async () => ({ data: index, meta: { can_create: canCreate } }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        const body = opts.body ? JSON.parse(opts.body) : null;
        if (write) write({ url, method, body });
        if (method === 'POST') {
            return { ok: true, status: 201, json: async () => ({ data: { id: 99, status: 'new', can: { update: true }, ...body } }) };
        }
        // PATCH
        const id = Number(url.split('/').pop());
        return { ok: true, status: 200, json: async () => ({ data: { ...submission({ id }), ...body } }) };
    });
}

describe('submissions store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads a project bucket with items and the can_create meta', async () => {
        mockApi({ index: [submission()], canCreate: true });
        const store = useSubmissionsStore();

        await store.load('kopplr-werkt');
        const bucket = store.for('kopplr-werkt');

        expect(bucket.items).toHaveLength(1);
        expect(bucket.canCreate).toBe(true);
        expect(bucket.loaded).toBe(true);
        expect(bucket.loading).toBe(false);
    });

    it('caches the load per slug — a second call does not refetch, force does', async () => {
        mockApi({ index: [submission()] });
        const store = useSubmissionsStore();

        await store.load('kopplr-werkt');
        await store.load('kopplr-werkt');
        expect(global.fetch).toHaveBeenCalledTimes(1);

        await store.load('kopplr-werkt', { force: true });
        expect(global.fetch).toHaveBeenCalledTimes(2);
    });

    it('loads with filters as a query string, and refetches when the filters change', async () => {
        mockApi({ index: [submission()] });
        const store = useSubmissionsStore();

        await store.load('kopplr-werkt', { filters: { status: 'new', type: '', q: 'dark mode' } });
        await store.load('kopplr-werkt', { filters: { status: 'new', q: 'dark mode' } });
        await store.load('kopplr-werkt');

        const urls = global.fetch.mock.calls.map(([url]) => url);
        // Empty values are dropped, the same filters reuse the cache, no filters refetch.
        expect(urls).toEqual([
            '/api/projects/kopplr-werkt/submissions?status=new&q=dark+mode',
            '/api/projects/kopplr-werkt/submissions',
        ]);
    });

    it('keeps the latest filters when an older load finishes last', async () => {
        // The first (unfiltered) response is slow; the filtered one returns first.
        let releaseSlow;
        global.fetch = vi.fn(async (url) => {
            if (!url.includes('?')) {
                await new Promise((resolve) => { releaseSlow = resolve; });
                return { ok: true, status: 200, json: async () => ({ data: [submission({ id: 1 }), submission({ id: 2 })], meta: {} }) };
            }
            return { ok: true, status: 200, json: async () => ({ data: [submission({ id: 2 })], meta: {} }) };
        });
        const store = useSubmissionsStore();

        const slow = store.load('kopplr-werkt');
        await store.load('kopplr-werkt', { filters: { status: 'new' } });
        releaseSlow();
        await slow;

        expect(store.for('kopplr-werkt').items.map((s) => s.id)).toEqual([2]);
        expect(global.fetch).toHaveBeenCalledTimes(2);
    });

    it('keeps buckets independent per project slug', async () => {
        mockApi({ index: [submission({ id: 1, title: 'A' })] });
        const store = useSubmissionsStore();

        await store.load('one');
        await store.load('two');

        // Two GETs (one per slug); each bucket is its own list.
        expect(global.fetch).toHaveBeenCalledTimes(2);
        expect(store.for('one').items).toHaveLength(1);
        expect(store.for('two').items).toHaveLength(1);
        expect(store.for('one')).not.toBe(store.for('two'));
    });

    it('de-dupes concurrent loads of the same slug', async () => {
        mockApi({ index: [submission()] });
        const store = useSubmissionsStore();

        await Promise.all([store.load('kopplr-werkt'), store.load('kopplr-werkt')]);

        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('sets error on a failed load', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const store = useSubmissionsStore();

        await store.load('kopplr-werkt');

        expect(store.for('kopplr-werkt').error).toBe(true);
    });

    it('create posts and prepends the new submission (newest first)', async () => {
        let sent = null;
        mockApi({ index: [submission({ id: 1, title: 'Existing' })], write: (w) => { sent = w; } });
        const store = useSubmissionsStore();
        await store.load('kopplr-werkt');

        const created = await store.create('kopplr-werkt', { type: 'feature', title: 'Brand new', body: null });

        expect(sent.method).toBe('POST');
        expect(sent.url).toBe('/api/projects/kopplr-werkt/submissions');
        expect(created.title).toBe('Brand new');
        expect(store.for('kopplr-werkt').items.map((s) => s.title)).toEqual(['Brand new', 'Existing']);
    });

    it('update patches and replaces the submission in place', async () => {
        let sent = null;
        mockApi({ index: [submission({ id: 1, title: 'Before' })], write: (w) => { sent = w; } });
        const store = useSubmissionsStore();
        await store.load('kopplr-werkt');

        const updated = await store.update('kopplr-werkt', 1, { title: 'After' });

        expect(sent.method).toBe('PATCH');
        expect(sent.url).toBe('/api/projects/kopplr-werkt/submissions/1');
        expect(updated.title).toBe('After');
        expect(store.for('kopplr-werkt').items).toHaveLength(1);
        expect(store.for('kopplr-werkt').items[0].title).toBe('After');
    });

    it('runs the triage endpoints and replaces the row with the result', async () => {
        const sent = [];
        global.fetch = vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (method === 'GET') {
                return { ok: true, status: 200, json: async () => ({ data: [submission({ id: 7 })], meta: { can_create: true } }) };
            }
            if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
            sent.push({ method, url, body: opts.body ? JSON.parse(opts.body) : null });
            return { ok: true, status: 200, json: async () => ({ data: submission({ id: 7, status: `after-${sent.length}` }) }) };
        });
        const store = useSubmissionsStore();
        await store.load('kopplr-werkt');

        await store.attachStory('kopplr-werkt', 7, 12);
        await store.detachStory('kopplr-werkt', 7);
        await store.decline('kopplr-werkt', 7);
        await store.reopen('kopplr-werkt', 7);

        const base = '/api/projects/kopplr-werkt/submissions/7';
        expect(sent).toEqual([
            { method: 'PUT', url: `${base}/story`, body: { user_story_id: 12 } },
            { method: 'DELETE', url: `${base}/story`, body: null },
            { method: 'POST', url: `${base}/decline`, body: null },
            { method: 'POST', url: `${base}/reopen`, body: null },
        ]);
        expect(store.for('kopplr-werkt').items.map((s) => s.status)).toEqual(['after-4']);
    });

    it('keeps the paging meta of a paged load, and none for an unpaged one', async () => {
        const urls = [];
        global.fetch = vi.fn(async (url) => {
            urls.push(url);
            const paged = url.includes('page=');
            const meta = paged
                ? { can_create: true, current_page: 2, last_page: 5, per_page: 5, total: 23 }
                : { can_create: true };
            return { ok: true, status: 200, json: async () => ({ data: [submission()], meta }) };
        });
        const store = useSubmissionsStore();

        await store.load('kopplr-werkt', { filters: { status: 'active', page: 2, per_page: 5 } });
        expect(urls.pop()).toContain('status=active&page=2&per_page=5');
        expect(store.for('kopplr-werkt').paging).toEqual({ currentPage: 2, lastPage: 5, perPage: 5, total: 23 });

        await store.load('kopplr-werkt');
        expect(store.for('kopplr-werkt').paging).toBeNull();
    });

    it('declines with a reason when one is given', async () => {
        const sent = [];
        global.fetch = vi.fn(async (url, opts = {}) => {
            if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
            sent.push(opts.body ? JSON.parse(opts.body) : null);
            return { ok: true, status: 200, json: async () => ({ data: submission({ id: 7, status: 'declined' }) }) };
        });
        const store = useSubmissionsStore();

        await store.decline('kopplr-werkt', 7, 'Out of scope');
        await store.decline('kopplr-werkt', 7, '');

        expect(sent).toEqual([{ reason: 'Out of scope' }, null]);
    });

    it('fetches one request by id and refreshes it in the list', async () => {
        global.fetch = vi.fn(async (url) => {
            if (url.endsWith('/submissions/7')) {
                return { ok: true, status: 200, json: async () => ({ data: submission({ id: 7, title: 'Fresh' }) }) };
            }
            return { ok: true, status: 200, json: async () => ({ data: [submission({ id: 7 })], meta: { can_create: true } }) };
        });
        const store = useSubmissionsStore();
        await store.load('kopplr-werkt');

        const one = await store.fetchOne('kopplr-werkt', 7);

        expect(one.title).toBe('Fresh');
        expect(store.for('kopplr-werkt').items[0].title).toBe('Fresh');
    });
});

describe('submissions store silent refresh', () => {
    beforeEach(() => setActivePinia(createPinia()));
    afterEach(() => vi.restoreAllMocks());

    it('refetches the same query without flagging loading', async () => {
        mockApi({ index: [submission()] });
        const store = useSubmissionsStore();
        await store.load('p', { filters: { status: 'new', page: 1 } });

        mockApi({ index: [submission({ status: 'declined' })] });
        const pending = store.load('p', { silent: true, filters: { status: 'new', page: 1 } });
        expect(store.for('p').loading).toBe(false);
        await pending;

        expect(global.fetch.mock.calls[0][0]).toContain('status=new');
        expect(store.for('p').items[0].status).toBe('declined');
    });

    it('keeps the items and shows no error when a silent refresh fails', async () => {
        mockApi({ index: [submission()] });
        const store = useSubmissionsStore();
        await store.load('p');

        global.fetch = vi.fn(async () => ({ ok: false, status: 500, json: async () => ({}) }));
        await store.load('p', { silent: true });

        expect(store.for('p').items).toHaveLength(1);
        expect(store.for('p').error).toBe(false);
    });
});

describe('submissions store bulk delete', () => {
    beforeEach(() => { setActivePinia(createPinia()); document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('deletes several requests in one call and drops them from the list', async () => {
        const writes = [];
        mockApi({ index: [submission({ id: 1 }), submission({ id: 2 }), submission({ id: 3 })], write: (w) => writes.push(w) });
        const store = useSubmissionsStore();
        await store.load('p');
        global.fetch = vi.fn(async (url, opts = {}) => {
            if (url.includes('csrf')) return { ok: true, status: 204, json: async () => null };
            writes.push({ url, method: opts.method, body: JSON.parse(opts.body) });
            return { ok: true, status: 204, json: async () => null };
        });

        await store.removeMany('p', [1, 3]);

        expect(writes.at(-1)).toEqual({ url: '/api/projects/p/submissions/delete', method: 'POST', body: { ids: [1, 3] } });
        expect(store.for('p').items.map((s) => s.id)).toEqual([2]);
    });

    it('keeps the can_delete meta', async () => {
        global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: [], meta: { can_create: true, can_delete: true } }) }));
        const store = useSubmissionsStore();
        await store.load('p');
        expect(store.for('p').canDelete).toBe(true);
    });

    it('uploads an image as form data and takes the request the server returns', async () => {
        mockApi({ index: [submission({ id: 4 })] });
        const store = useSubmissionsStore();
        await store.load('p');
        const withImage = submission({ id: 4, images: [{ id: 9, url: '/storage/x?signature=s' }] });
        const sent = [];
        global.fetch = vi.fn(async (url, opts = {}) => {
            if (url.includes('csrf')) return { ok: true, status: 204, json: async () => null };
            sent.push({ url, method: opts.method, body: opts.body });
            return { ok: true, status: 201, json: async () => ({ data: withImage }) };
        });
        const file = new File(['x'], 'shot.png', { type: 'image/png' });

        await store.addImage('p', 4, file);

        expect(sent[0].url).toBe('/api/projects/p/submissions/4/images');
        expect(sent[0].method).toBe('POST');
        expect(sent[0].body.get('image')).toBe(file);
        expect(store.for('p').items[0].images).toHaveLength(1);
    });

    it('removes an image and drops it from the request', async () => {
        mockApi({ index: [submission({ id: 4, images: [{ id: 9 }, { id: 10 }] })] });
        const store = useSubmissionsStore();
        await store.load('p');
        const sent = [];
        global.fetch = vi.fn(async (url, opts = {}) => {
            if (url.includes('csrf')) return { ok: true, status: 204, json: async () => null };
            sent.push({ url, method: opts.method });
            return { ok: true, status: 204, json: async () => null };
        });

        await store.removeImage('p', 4, 9);

        expect(sent).toEqual([{ url: '/api/projects/p/submissions/4/images/9', method: 'DELETE' }]);
        expect(store.for('p').items[0].images.map((i) => i.id)).toEqual([10]);
    });
});
