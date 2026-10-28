import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useSprintsStore } from '../sprints.js';
import { useStoriesStore } from '../../../stories/stores/stories.js';
import { useSubmissionsStore } from '../../../requests/stores/submissions.js';

// The sprint row: one shape on every endpoint, its stories by id with their outcome.
function sprint(overrides = {}) {
    return {
        id: 1, slug: '01-first', name: 'First', status: 'proposed', goal: 'g', stories_count: 1,
        shaped_by_name: 'Ada', stories: [{ id: 9, outcome: null }], updated_at: '2026-10-01T10:00:00.000000Z',
        can: { update: true, approve: true, close: false, cancel: true }, ...overrides,
    };
}

function story(overrides = {}) {
    return { id: 9, slug: '09-login', title: 'Login', status: 'shaping', updated_at: '2026-10-01T10:00:00.000000Z', ...overrides };
}

function request(overrides = {}) {
    return { id: 7, title: 'Asked', status: 'promoted', user_story_id: 9, created_at: '2026-10-01T10:00:00.000000Z', updated_at: '2026-10-01T10:00:00.000000Z', ...overrides };
}

const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });

// Route fetch by URL + method: the /sprints GET answers the list, a GET of one
// sprint answers `one(slug)`, and every write answers `write({ url, method, body })`.
function mockApi({ index = [], meta = { can_create: true }, one, write } = {}) {
    const sent = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        if (method === 'GET' && url.endsWith('/sprints')) return ok({ data: index, meta });
        if (method === 'GET') return ok(one(url.split('/').pop()));
        const body = typeof opts.body === 'string' ? JSON.parse(opts.body) : opts.body ?? null;
        sent.push({ url, method, body });
        return ok(write({ url, method, body }));
    });
    return sent;
}

describe('sprints store: loading', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads the project\'s sprints once, by slug, with the can meta', async () => {
        mockApi({ index: [sprint({ id: 2, slug: '02-b' }), sprint({ id: 1, slug: '01-a' })] });
        const store = useSprintsStore();

        await Promise.all([store.load('p'), store.load('p')]);
        await store.load('p');

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects/p/sprints');
        expect(store.items.map((s) => s.slug)).toEqual(['01-a', '02-b']);
        expect(store.canCreate).toBe(true);
        expect(store.loaded).toBe(true);
    });

    it('replaces the sprints and the page state when another project is selected', async () => {
        mockApi({ index: [sprint({ id: 1 })] });
        const store = useSprintsStore();
        await store.load('one');
        store.show('cancel');

        mockApi({ index: [sprint({ id: 5, slug: '05-other' })] });
        const pending = store.load('two');
        expect(store.items).toEqual([]);
        expect(store.dialog).toBeNull();
        await pending;

        expect(store.project).toBe('two');
        expect(store.items.map((s) => s.id)).toEqual([5]);
    });

    it('drops a load for a project that is no longer selected', async () => {
        let releaseSlow;
        global.fetch = vi.fn(async (url) => {
            if (url.includes('/one/')) {
                await new Promise((resolve) => { releaseSlow = resolve; });
                return ok({ data: [sprint({ id: 1 })], meta: {} });
            }
            return ok({ data: [sprint({ id: 5 })], meta: {} });
        });
        const store = useSprintsStore();

        const slow = store.load('one');
        await store.load('two');
        releaseSlow();
        await slow;

        expect(store.items.map((s) => s.id)).toEqual([5]);
    });

    it('sets error on a failed load', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const store = useSprintsStore();

        await store.load('p');

        expect(store.error).toBe(true);
    });

    it('a silent reload takes the server\'s list without flagging loading, and keeps it on failure', async () => {
        mockApi({ index: [sprint({ id: 1 }), sprint({ id: 2, slug: '02-b' })] });
        const store = useSprintsStore();
        await store.load('p');

        mockApi({ index: [sprint({ id: 1, status: 'in_progress', updated_at: '2026-10-05T10:00:00.000000Z' })] });
        const pending = store.load('p', { silent: true });
        expect(store.loading).toBe(false);
        await pending;
        expect(store.items.map((s) => [s.id, s.status])).toEqual([[1, 'in_progress']]);

        global.fetch = vi.fn(async () => ({ ok: false, status: 500, json: async () => ({}) }));
        await store.load('p', { silent: true });
        expect(store.items.map((s) => s.id)).toEqual([1]);
        expect(store.error).toBe(false);
    });
});

describe('sprints store: one row per sprint', () => {
    beforeEach(() => setActivePinia(createPinia()));

    it('apply puts a row in by id, and an older version never overwrites a newer one', () => {
        const store = useSprintsStore();

        store.apply(sprint({ status: 'in_progress', updated_at: '2026-10-05T10:00:00.000000Z' }));
        store.apply(sprint({ status: 'proposed', updated_at: '2026-10-01T10:00:00.000000Z' }));

        expect(store.items).toHaveLength(1);
        expect(store.find(1).status).toBe('in_progress');
        expect(store.findBySlug('01-first').id).toBe(1);
    });

    it('remove takes a row out', () => {
        const store = useSprintsStore();
        store.apply(sprint());

        store.remove(1);

        expect(store.items).toEqual([]);
        expect(store.find(1)).toBeNull();
    });

    it('opening a sprint page closes the last one\'s dialog and failure', () => {
        const store = useSprintsStore();
        store.show('close');
        store.fail('Could not close.');

        store.open();

        expect(store.dialog).toBeNull();
        expect(store.failure).toBeNull();
    });
});

describe('sprints store: the running sprint', () => {
    beforeEach(() => setActivePinia(createPinia()));

    it('is the sprint in progress, else the one in review, the earliest first; null when none', () => {
        const store = useSprintsStore();
        expect(store.running).toBeNull();

        store.apply(sprint({ id: 1, slug: 'a', status: 'done', start_date: '2026-09-01' }));
        store.apply(sprint({ id: 2, slug: 'b', status: 'review', start_date: '2026-09-08' }));
        expect(store.running.slug).toBe('b');

        store.apply(sprint({ id: 3, slug: 'c', status: 'in_progress', start_date: '2026-09-22' }));
        store.apply(sprint({ id: 4, slug: 'd', status: 'in_progress', start_date: '2026-09-15' }));
        expect(store.running.slug).toBe('d');

        store.apply(sprint({ id: 5, slug: 'e', status: 'proposed', start_date: '2026-09-01' }));
        expect(store.running.slug).toBe('d');
    });
});

describe('sprints store: writes', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    async function loaded() {
        mockApi({ index: [sprint()] });
        const store = useSprintsStore();
        await store.load('p');
        useStoriesStore().project = 'p';
        useSubmissionsStore().project = 'p';
        return store;
    }

    it('each write sends to its endpoint and applies the sprint, its stories and their requests', async () => {
        const store = await loaded();
        const moved = { stories: [story({ status: 'in_sprint' })], requests: [request()] };
        const sent = mockApi({
            write: () => ({ data: sprint({ status: 'in_progress', updated_at: '2026-10-05T10:00:00.000000Z' }), ...moved }),
        });

        await store.create({ name: 'Next' });
        await store.update('01-first', { name: 'First' });
        await store.approve('01-first');
        await store.cancel('01-first');
        await store.close('01-first');

        expect(sent.map((s) => `${s.method} ${s.url}`)).toEqual([
            'POST /api/projects/p/sprints',
            'PATCH /api/projects/p/sprints/01-first',
            'PATCH /api/projects/p/sprints/01-first/approve',
            'PATCH /api/projects/p/sprints/01-first/cancel',
            'PATCH /api/projects/p/sprints/01-first/close',
        ]);
        expect(store.find(1).status).toBe('in_progress');
        expect(useStoriesStore().find(9).status).toBe('in_sprint');
        expect(useSubmissionsStore().find(7)).not.toBeNull();
    });

    it('a write returns the applied sprint and throws on failure', async () => {
        const store = await loaded();
        mockApi({ write: () => ({ data: sprint({ name: 'Renamed', updated_at: '2026-10-05T10:00:00.000000Z' }), stories: [], requests: [] }) });

        expect((await store.update('01-first', { name: 'Renamed' })).name).toBe('Renamed');

        global.fetch = vi.fn(async (url) => (url.includes('csrf') ? ok(null, 204) : { ok: false, status: 422, json: async () => ({ errors: { name: ['x'] } }) }));
        await expect(store.update('01-first', { name: '' })).rejects.toMatchObject({ status: 422 });
    });

    it('a response for a project no longer selected is dropped', async () => {
        const store = await loaded();
        let release;
        global.fetch = vi.fn(async (url) => {
            if (url.includes('csrf')) return ok(null, 204);
            if (url.endsWith('/sprints')) return ok({ data: [], meta: {} });
            await new Promise((resolve) => { release = resolve; });
            return ok({ data: sprint({ id: 3, slug: '03-late' }), stories: [story()], requests: [] });
        });

        const pending = store.approve('01-first');
        await vi.waitFor(() => expect(release).toBeTypeOf('function'));
        await store.load('other');
        release();
        await pending;

        expect(store.find(3)).toBeNull();
        expect(useStoriesStore().find(9)).toBeNull();
    });

    it('fetchOne gets one sprint with its stories and requests', async () => {
        const store = await loaded();
        mockApi({ one: () => ({ data: sprint({ id: 4, slug: '04-new' }), stories: [story()], requests: [request()] }) });

        await store.fetchOne('04-new');

        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects/p/sprints/04-new');
        expect(store.findBySlug('04-new').id).toBe(4);
        expect(useStoriesStore().find(9)).not.toBeNull();
        expect(useSubmissionsStore().find(7)).not.toBeNull();
    });
});

describe('sprints store: notifications', () => {
    beforeEach(() => setActivePinia(createPinia()));
    afterEach(() => vi.restoreAllMocks());

    async function loaded() {
        mockApi({ index: [sprint()] });
        const store = useSprintsStore();
        await store.load('p');
        return store;
    }

    it('take fetches a changed sprint unless that version is held', async () => {
        const store = await loaded();
        mockApi({ one: () => ({ data: sprint({ status: 'in_progress', updated_at: '2026-10-05T10:00:00.000000Z' }), stories: [], requests: [] }) });

        await store.take('p', { type: 'sprint', id: 1, slug: '01-first', deleted: false, updated_at: '2026-10-01T10:00:00.000000Z' });
        expect(global.fetch).not.toHaveBeenCalled();

        await store.take('p', { type: 'sprint', id: 1, slug: '01-first', deleted: false, updated_at: '2026-10-05T10:00:00.000000Z' });
        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects/p/sprints/01-first');
        expect(store.find(1).status).toBe('in_progress');
    });

    it('take removes a deleted sprint without a fetch and ignores other types and projects', async () => {
        const store = await loaded();
        mockApi({ one: () => { throw new Error('no fetch expected'); } });

        await store.take('p', { type: 'story', id: 1, slug: '01-first', deleted: true });
        await store.take('other', { type: 'sprint', id: 1, slug: '01-first', deleted: true });
        expect(store.find(1)).not.toBeNull();

        await store.take('p', { type: 'sprint', id: 1, slug: '01-first', deleted: true });
        expect(store.find(1)).toBeNull();
        expect(global.fetch).not.toHaveBeenCalled();
    });

    it('a failed fetch keeps the row', async () => {
        const store = await loaded();
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });

        await store.take('p', { type: 'sprint', id: 1, slug: '01-first', deleted: false, updated_at: '2026-10-09T10:00:00.000000Z' });

        expect(store.find(1).status).toBe('proposed');
    });
});
