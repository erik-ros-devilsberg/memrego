import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useStoriesStore } from '../stories.js';

function story(overrides = {}) {
    return {
        id: 1,
        slug: '01-first',
        title: 'First story',
        description: 'Body',
        acceptance_criteria: '- works',
        status: 'backlog',
        can: { update: true, delete: true },
        ...overrides,
    };
}

// Route by URL + method: index GET, single GET, POST (echo body), PATCH (merge
// onto the target), DELETE (return the archived story).
function mockApi({ index = [], write } = {}) {
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/stories')) {
            return { ok: true, status: 200, json: async () => ({ data: index, meta: { can_create: true } }) };
        }
        if (method === 'GET') {
            const slug = url.split('/').pop();
            return { ok: true, status: 200, json: async () => ({ data: index.find((s) => s.slug === slug) ?? story({ id: 9, slug }) }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        const body = opts.body ? JSON.parse(opts.body) : null;
        if (write) write({ url, method, body });
        if (method === 'POST') {
            return { ok: true, status: 201, json: async () => ({ data: story({ id: 42, ...body }) }) };
        }
        if (method === 'PATCH') {
            const slug = url.split('/').pop();
            const base = index.find((s) => s.slug === slug) ?? story({ slug });
            return { ok: true, status: 200, json: async () => ({ data: { ...base, ...body } }) };
        }
        // DELETE — soft-archive returns the archived story.
        const slug = url.split('/').pop();
        const base = index.find((s) => s.slug === slug) ?? story({ slug });
        return { ok: true, status: 200, json: async () => ({ data: { ...base, status: 'archived' } }) };
    });
}

describe('stories store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads a project bucket with items and can_create, cached per slug', async () => {
        mockApi({ index: [story()] });
        const store = useStoriesStore();

        await store.load('kopplr-werkt');
        await store.load('kopplr-werkt');

        expect(store.for('kopplr-werkt').items).toHaveLength(1);
        expect(store.for('kopplr-werkt').canCreate).toBe(true);
        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('keeps buckets independent per project slug', async () => {
        mockApi({ index: [story()] });
        const store = useStoriesStore();

        await store.load('one');
        await store.load('two');

        expect(store.for('one')).not.toBe(store.for('two'));
        expect(global.fetch).toHaveBeenCalledTimes(2);
    });

    it('sets error on a failed load', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const store = useStoriesStore();

        await store.load('kopplr-werkt');

        expect(store.for('kopplr-werkt').error).toBe(true);
    });

    it('create posts and appends the new story', async () => {
        mockApi({ index: [story({ id: 1, slug: '01-a', title: 'Existing' })] });
        const store = useStoriesStore();
        await store.load('kopplr-werkt');

        const created = await store.create('kopplr-werkt', { slug: '02-b', title: 'Brand new' });

        expect(created.title).toBe('Brand new');
        expect(store.for('kopplr-werkt').items.map((s) => s.title)).toEqual(['Existing', 'Brand new']);
    });

    it('accept PATCHes the accept action and folds the done story into the cached list', async () => {
        let sent = null;
        mockApi({ index: [story({ id: 1, slug: '01-first', status: 'in_sprint' })] });
        const store = useStoriesStore();
        await store.load('kopplr-werkt');
        global.fetch = vi.fn(async (url, opts = {}) => {
            if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
            sent = { url, method: opts.method };
            return { ok: true, status: 200, json: async () => ({ data: story({ id: 1, slug: '01-first', status: 'done' }) }) };
        });

        const accepted = await store.accept('kopplr-werkt', '01-first');

        expect(sent).toEqual({ url: '/api/projects/kopplr-werkt/stories/01-first/accept', method: 'PATCH' });
        expect(accepted.status).toBe('done');
        expect(store.for('kopplr-werkt').items[0].status).toBe('done');
    });

    it('update patches and replaces the story in place (status change)', async () => {
        let sent = null;
        mockApi({ index: [story({ id: 1, slug: '01-first', status: 'backlog' })], write: (w) => { sent = w; } });
        const store = useStoriesStore();
        await store.load('kopplr-werkt');

        const updated = await store.update('kopplr-werkt', '01-first', { status: 'shaping' });

        expect(sent).toEqual({ url: '/api/projects/kopplr-werkt/stories/01-first', method: 'PATCH', body: { status: 'shaping' } });
        expect(updated.status).toBe('shaping');
        expect(store.for('kopplr-werkt').items).toHaveLength(1);
        expect(store.for('kopplr-werkt').items[0].status).toBe('shaping');
    });

    it('findStory returns a cached story; fetchOne folds in a cold one', async () => {
        mockApi({ index: [story({ id: 1, slug: '01-first' })] });
        const store = useStoriesStore();
        await store.load('kopplr-werkt');

        expect(store.findStory('kopplr-werkt', '01-first').title).toBe('First story');
        expect(store.findStory('kopplr-werkt', 'missing')).toBeNull();

        const one = await store.fetchOne('kopplr-werkt', '09-cold');
        expect(one.slug).toBe('09-cold');
        expect(store.findStory('kopplr-werkt', '09-cold')).not.toBeNull();
    });

    it('remove archives the story and reflects it in the cached list', async () => {
        mockApi({ index: [story({ id: 1, slug: '01-first', status: 'backlog' })] });
        const store = useStoriesStore();
        await store.load('kopplr-werkt');

        const archived = await store.remove('kopplr-werkt', '01-first');

        expect(archived.status).toBe('archived');
        expect(store.for('kopplr-werkt').items[0].status).toBe('archived');
    });

    // A fetch mock for the vote endpoints: PUT /vote echoes the direction back as
    // fresh counts + my_vote; DELETE /vote clears them. Both return the full story
    // so the store's upsert-by-id folds them into the cached list.
    function mockVoteApi({ base }) {
        global.fetch = vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (url.includes('/sanctum/csrf-cookie')) {
                return { ok: true, status: 204, json: async () => null };
            }
            if (method === 'PUT' && url.endsWith('/vote')) {
                const { direction } = JSON.parse(opts.body);
                return { ok: true, status: 200, json: async () => ({ data: { ...base, up_votes: direction === 'up' ? 1 : 0, down_votes: direction === 'down' ? 1 : 0, my_vote: direction } }) };
            }
            if (method === 'DELETE' && url.endsWith('/vote')) {
                return { ok: true, status: 200, json: async () => ({ data: { ...base, up_votes: 0, down_votes: 0, my_vote: null } }) };
            }
            throw new Error(`unexpected ${method} ${url}`);
        });
    }

    it('vote PUTs the direction and folds the fresh tally into the cached list', async () => {
        const base = story({ id: 1, slug: '01-first', up_votes: 0, down_votes: 0, my_vote: null });
        mockVoteApi({ base });
        const store = useStoriesStore();
        store.for('kopplr-werkt').items = [base];

        const updated = await store.vote('kopplr-werkt', '01-first', 'up');

        expect(global.fetch).toHaveBeenCalledWith(
            '/api/projects/kopplr-werkt/stories/01-first/vote',
            expect.objectContaining({ method: 'PUT', body: JSON.stringify({ direction: 'up' }) }),
        );
        expect(updated.up_votes).toBe(1);
        expect(updated.my_vote).toBe('up');
        expect(store.for('kopplr-werkt').items[0].up_votes).toBe(1);
        expect(store.for('kopplr-werkt').items[0].my_vote).toBe('up');
    });

    it('withdrawVote DELETEs and clears the viewer vote in the cached list', async () => {
        const base = story({ id: 1, slug: '01-first', up_votes: 1, down_votes: 0, my_vote: 'up' });
        mockVoteApi({ base });
        const store = useStoriesStore();
        store.for('kopplr-werkt').items = [base];

        const updated = await store.withdrawVote('kopplr-werkt', '01-first');

        expect(global.fetch).toHaveBeenCalledWith(
            '/api/projects/kopplr-werkt/stories/01-first/vote',
            expect.objectContaining({ method: 'DELETE' }),
        );
        expect(updated.my_vote).toBeNull();
        expect(store.for('kopplr-werkt').items[0].up_votes).toBe(0);
        expect(store.for('kopplr-werkt').items[0].my_vote).toBeNull();
    });

    it('loadPage fetches one filtered page into its own state and keeps the full list apart', async () => {
        const calls = [];
        global.fetch = vi.fn(async (url) => {
            calls.push(url);
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    data: [story({ id: 3, slug: '03-third' })],
                    meta: { can_create: true, current_page: 2, last_page: 3, per_page: 1, total: 3 },
                }),
            };
        });
        const store = useStoriesStore();

        await store.loadPage('kw', { status: 'active', q: 'board', page: 2, per_page: 1 });

        expect(calls[0]).toBe('/api/projects/kw/stories?status=active&q=board&page=2&per_page=1');
        const bucket = store.for('kw');
        expect(bucket.page.items.map((s) => s.slug)).toEqual(['03-third']);
        expect(bucket.page.paging).toEqual({ currentPage: 2, lastPage: 3, perPage: 1, total: 3 });
        expect(bucket.page.canCreate).toBe(true);
        expect(bucket.items).toEqual([]);
        expect(bucket.loaded).toBe(false);
    });

    it('drops empty filters from the page query', async () => {
        const calls = [];
        global.fetch = vi.fn(async (url) => {
            calls.push(url);
            return { ok: true, status: 200, json: async () => ({ data: [], meta: { can_create: false } }) };
        });

        await useStoriesStore().loadPage('kw', { status: '', q: '', page: 1 });

        expect(calls[0]).toBe('/api/projects/kw/stories?page=1');
    });

    it('a write folds the fresh story into the loaded page too', async () => {
        mockApi({ index: [story()] });
        const store = useStoriesStore();
        store.for('kw').page.items = [story()];

        await store.update('kw', '01-first', { title: 'Renamed' });

        expect(store.for('kw').page.items[0].title).toBe('Renamed');
    });

    it('plan PUTs the sprint and folds the replanned story in', async () => {
        const calls = [];
        global.fetch = vi.fn(async (url, opts = {}) => {
            if (url.includes('/sanctum/csrf-cookie')) {
                return { ok: true, status: 204, json: async () => null };
            }
            calls.push({ url, method: opts.method, body: JSON.parse(opts.body) });
            return { ok: true, status: 200, json: async () => ({ data: story({ status: 'shaping', sprint: { slug: 'next' } }) }) };
        });
        const store = useStoriesStore();
        store.for('kw').items = [story()];

        const planned = await store.plan('kw', '01-first', 'next');

        expect(calls).toEqual([{ url: '/api/projects/kw/stories/01-first/sprint', method: 'PUT', body: { sprint: 'next' } }]);
        expect(planned.sprint.slug).toBe('next');
        expect(store.for('kw').items[0].status).toBe('shaping');
    });
});
