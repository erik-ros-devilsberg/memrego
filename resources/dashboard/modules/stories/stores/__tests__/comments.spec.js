import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useCommentsStore } from '../comments.js';
import { useStoriesStore } from '../stories.js';

function comment(overrides = {}) {
    return {
        id: 1,
        body: 'A thought',
        author: { id: 7, name: 'Ada' },
        edited: false,
        can: { update: true, delete: true },
        ...overrides,
    };
}

// Route by method: GET answers the list; POST/PATCH echo the body onto a comment;
// DELETE 204s. `write` records each write for assertions.
function mockApi({ list = [], write } = {}) {
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        if (method === 'GET') {
            return { ok: true, status: 200, json: async () => ({ data: list }) };
        }
        const body = opts.body ? JSON.parse(opts.body) : null;
        if (write) write({ url, method, body });
        if (method === 'DELETE') {
            return { ok: true, status: 204, json: async () => null };
        }
        const id = method === 'POST' ? 99 : Number(url.split('/').pop());
        return { ok: true, status: method === 'POST' ? 201 : 200, json: async () => ({ data: comment({ id, ...body, edited: method === 'PATCH' }) }) };
    });
}

const base = '/api/projects/kopplr-werkt/stories/01-first/comments';

describe('comments store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads a story bucket once and caches it', async () => {
        mockApi({ list: [comment()] });
        const store = useCommentsStore();

        await store.load('kopplr-werkt', '01-first');
        await store.load('kopplr-werkt', '01-first');

        expect(store.for('kopplr-werkt', '01-first').items).toHaveLength(1);
        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch.mock.calls[0][0]).toBe(base);
    });

    it('keeps buckets independent per story', async () => {
        mockApi({ list: [comment()] });
        const store = useCommentsStore();

        await store.load('kopplr-werkt', '01-first');
        await store.load('kopplr-werkt', '02-second');

        expect(store.for('kopplr-werkt', '01-first')).not.toBe(store.for('kopplr-werkt', '02-second'));
        expect(global.fetch).toHaveBeenCalledTimes(2);
    });

    it('sets error on a failed load', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const store = useCommentsStore();

        await store.load('kopplr-werkt', '01-first');

        expect(store.for('kopplr-werkt', '01-first').error).toBe(true);
    });

    it('add posts, puts the new comment on top, and bumps the story comment_count', async () => {
        let sent = null;
        mockApi({ list: [comment({ id: 1 })], write: (w) => { sent = w; } });
        const stories = useStoriesStore();
        stories.for('kopplr-werkt').items = [{ id: 5, slug: '01-first', comment_count: 1 }];
        const store = useCommentsStore();
        await store.load('kopplr-werkt', '01-first');

        await store.add('kopplr-werkt', '01-first', 'New one');

        expect(sent).toMatchObject({ method: 'POST', url: base, body: { body: 'New one' } });
        expect(store.for('kopplr-werkt', '01-first').items.map((c) => c.id)).toEqual([99, 1]);
        expect(stories.findStory('kopplr-werkt', '01-first').comment_count).toBe(2);
    });

    it('edit patches and replaces the comment in place', async () => {
        let sent = null;
        mockApi({ list: [comment({ id: 3, body: 'Old' })], write: (w) => { sent = w; } });
        const store = useCommentsStore();
        await store.load('kopplr-werkt', '01-first');

        await store.edit('kopplr-werkt', '01-first', 3, 'New');

        expect(sent).toMatchObject({ method: 'PATCH', url: `${base}/3`, body: { body: 'New' } });
        const [only] = store.for('kopplr-werkt', '01-first').items;
        expect(only.body).toBe('New');
        expect(only.edited).toBe(true);
    });

    it('remove deletes, drops the comment, and decrements the story comment_count', async () => {
        let sent = null;
        mockApi({ list: [comment({ id: 3 }), comment({ id: 4 })], write: (w) => { sent = w; } });
        const stories = useStoriesStore();
        stories.for('kopplr-werkt').items = [{ id: 5, slug: '01-first', comment_count: 2 }];
        const store = useCommentsStore();
        await store.load('kopplr-werkt', '01-first');

        await store.remove('kopplr-werkt', '01-first', 3);

        expect(sent).toMatchObject({ method: 'DELETE', url: `${base}/3` });
        expect(store.for('kopplr-werkt', '01-first').items.map((c) => c.id)).toEqual([4]);
        expect(stories.findStory('kopplr-werkt', '01-first').comment_count).toBe(1);
    });

    it('de-dupes concurrent loads into one request', async () => {
        mockApi({ list: [comment()] });
        const store = useCommentsStore();

        await Promise.all([store.load('kopplr-werkt', '01-first'), store.load('kopplr-werkt', '01-first')]);

        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('force reloads a cached bucket', async () => {
        mockApi({ list: [comment()] });
        const store = useCommentsStore();

        await store.load('kopplr-werkt', '01-first');
        await store.load('kopplr-werkt', '01-first', { force: true });

        expect(global.fetch).toHaveBeenCalledTimes(2);
    });

    it('adding works when the story list is not cached (count sync is a no-op)', async () => {
        mockApi();
        const stories = useStoriesStore();
        const store = useCommentsStore();

        await store.add('kopplr-werkt', '01-first', 'Cold deep-link');

        expect(store.for('kopplr-werkt', '01-first').items).toHaveLength(1);
        expect(stories.for('kopplr-werkt').items).toEqual([]);
    });

    it('never drives comment_count below zero', async () => {
        mockApi({ list: [comment({ id: 3 })] });
        const stories = useStoriesStore();
        stories.for('kopplr-werkt').items = [{ id: 5, slug: '01-first', comment_count: 0 }];
        const store = useCommentsStore();
        await store.load('kopplr-werkt', '01-first');

        await store.remove('kopplr-werkt', '01-first', 3);

        expect(stories.findStory('kopplr-werkt', '01-first').comment_count).toBe(0);
    });

    it('a failed delete keeps the comment and the count', async () => {
        mockApi({ list: [comment({ id: 3 })] });
        const stories = useStoriesStore();
        stories.for('kopplr-werkt').items = [{ id: 5, slug: '01-first', comment_count: 1 }];
        const store = useCommentsStore();
        await store.load('kopplr-werkt', '01-first');
        global.fetch = vi.fn(async () => ({ ok: false, status: 403, json: async () => ({}) }));

        await expect(store.remove('kopplr-werkt', '01-first', 3)).rejects.toMatchObject({ status: 403 });

        expect(store.for('kopplr-werkt', '01-first').items).toHaveLength(1);
        expect(stories.findStory('kopplr-werkt', '01-first').comment_count).toBe(1);
    });

    it('write failures throw so the caller can show an inline error', async () => {
        global.fetch = vi.fn(async (url) => (url.includes('csrf')
            ? { ok: true, status: 204, json: async () => null }
            : { ok: false, status: 422, json: async () => ({ errors: { body: ['Too long'] } }) }));
        const store = useCommentsStore();

        await expect(store.add('kopplr-werkt', '01-first', 'x')).rejects.toMatchObject({ status: 422 });
    });
});
