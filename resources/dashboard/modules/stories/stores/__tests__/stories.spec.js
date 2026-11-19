import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useStoriesStore } from '../stories.js';
import { useSubmissionsStore } from '../../../requests/stores/submissions.js';
import { useSprintsStore } from '../../../sprints/stores/sprints.js';
import { useWorkPackagesStore } from '../../../sprints/stores/workPackages.js';

function story(overrides = {}) {
    return {
        id: 1, slug: '1-login', title: 'Login', description: null, status: 'backlog', comment_count: 0,
        sprint: null, created_by_name: 'Ann',
        updated_at: '2026-10-01T10:00:00.000000Z', can: { update: true }, ...overrides,
    };
}

function request(overrides = {}) {
    return { id: 7, title: 'Asked', status: 'promoted', user_story_id: 1, created_at: '2026-10-01T10:00:00.000000Z', updated_at: '2026-10-01T10:00:00.000000Z', ...overrides };
}

const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });

// Route fetch by URL + method: the /stories GET answers the list, a GET of one
// story answers `one(slug)`, and every write answers `write({ url, method, body })`.
function mockApi({ index = [], meta = { can_create: true }, one, write } = {}) {
    const sent = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        if (method === 'GET' && url.endsWith('/stories')) return ok({ data: index, meta });
        if (method === 'GET') return ok(one(url.split('/').pop()));
        const body = typeof opts.body === 'string' ? JSON.parse(opts.body) : opts.body ?? null;
        sent.push({ url, method, body });
        return ok(write({ url, method, body }));
    });
    return sent;
}

describe('stories store: loading', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads the project\'s stories once, by slug, with the can meta', async () => {
        mockApi({ index: [story({ id: 2, slug: '2-b' }), story({ id: 1, slug: '1-a' })] });
        const store = useStoriesStore();

        await store.load('p');
        await store.load('p');

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects/p/stories');
        expect(store.items.map((s) => s.slug)).toEqual(['1-a', '2-b']);
        expect(store.canCreate).toBe(true);
        expect(store.loaded).toBe(true);
    });

    it('replaces the stories and the page state when another project is selected', async () => {
        mockApi({ index: [story({ id: 1 })] });
        const store = useStoriesStore();
        await store.load('one');
        store.show('edit');

        mockApi({ index: [story({ id: 5, slug: '5-other' })] });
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
                return ok({ data: [story({ id: 1 })], meta: {} });
            }
            return ok({ data: [story({ id: 5 })], meta: {} });
        });
        const store = useStoriesStore();

        const slow = store.load('one');
        await store.load('two');
        releaseSlow();
        await slow;

        expect(store.items.map((s) => s.id)).toEqual([5]);
    });

    it('sets error on a failed load', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const store = useStoriesStore();

        await store.load('p');

        expect(store.error).toBe(true);
    });

    it('a silent reload takes the server\'s list without flagging loading, and keeps it on failure', async () => {
        mockApi({ index: [story({ id: 1 }), story({ id: 2, slug: '2-b' })] });
        const store = useStoriesStore();
        await store.load('p');

        mockApi({ index: [story({ id: 1, status: 'in_sprint', updated_at: '2026-10-05T10:00:00.000000Z' })] });
        const pending = store.load('p', { silent: true });
        expect(store.loading).toBe(false);
        await pending;
        expect(store.items.map((s) => [s.id, s.status])).toEqual([[1, 'in_sprint']]);

        global.fetch = vi.fn(async () => ({ ok: false, status: 500, json: async () => ({}) }));
        await store.load('p', { silent: true });
        expect(store.items.map((s) => s.id)).toEqual([1]);
        expect(store.error).toBe(false);
    });
});

describe('stories store: one row per story', () => {
    beforeEach(() => setActivePinia(createPinia()));

    it('apply puts a story in or replaces it; remove takes it out', () => {
        const store = useStoriesStore();

        store.apply(story());
        store.apply(story({ title: 'Sign in', updated_at: '2026-10-02T10:00:00.000000Z' }));

        expect(store.items).toHaveLength(1);
        expect(store.find(1).title).toBe('Sign in');
        expect(store.findBySlug('1-login').id).toBe(1);

        store.remove(1);
        expect(store.items).toEqual([]);
        expect(store.findBySlug('1-login')).toBeNull();
    });

    it('never lets an older version overwrite a newer one', () => {
        const store = useStoriesStore();
        store.apply(story({ title: 'New', updated_at: '2026-10-02T10:00:00.000000Z' }));

        store.apply(story({ title: 'Old', updated_at: '2026-10-01T10:00:00.000000Z' }));

        expect(store.find(1).title).toBe('New');
    });
});

describe('stories store: writes apply their response', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    async function loaded(index = [story()]) {
        const store = useStoriesStore();
        mockApi({ index });
        await store.load('p');
        return store;
    }

    it('hands the sprints a plan left or joined to the sprints store', async () => {
        const store = await loaded();
        const sprints = useSprintsStore();
        sprints.project = 'p';
        sprints.apply({ id: 7, slug: 'before', stories: [{ id: 1, outcome: null }], updated_at: '2026-10-01T10:00:00.000000Z' });
        mockApi({
            write: () => ({
                data: story({ status: 'in_sprint', updated_at: '2026-10-02T10:00:00.000000Z' }),
                requests: [],
                sprints: [
                    { id: 7, slug: 'before', stories: [], updated_at: '2026-10-02T10:00:00.000000Z' },
                    { id: 8, slug: 'now', stories: [{ id: 1, outcome: null }], updated_at: '2026-10-02T10:00:00.000000Z' },
                ],
            }),
        });

        await store.plan('1-login', 'now');

        expect(sprints.findBySlug('before').stories).toEqual([]);
        expect(sprints.findBySlug('now').stories).toEqual([{ id: 1, outcome: null }]);
    });

    it('hands the work packages a rename changed to the work packages store', async () => {
        const store = await loaded();
        const workPackages = useWorkPackagesStore();
        workPackages.project = 'p';
        workPackages.apply({ id: 3, sprint_id: 7, story: { slug: '1-login', title: 'Login' }, updated_at: '2026-10-01T10:00:00.000000Z' });
        mockApi({
            write: () => ({
                data: story({ title: 'Sign in', updated_at: '2026-10-02T10:00:00.000000Z' }),
                requests: [],
                work_packages: [{ id: 3, sprint_id: 7, story: { slug: '1-login', title: 'Sign in' }, updated_at: '2026-10-02T10:00:00.000000Z' }],
            }),
        });

        await store.update('1-login', { title: 'Sign in' });

        expect(workPackages.find(3).story.title).toBe('Sign in');
    });

    it('each write sends its call and applies the story it returns', async () => {
        const store = await loaded();
        let n = 0;
        const sent = mockApi({
            write: () => ({ data: story({ title: `v${++n}`, updated_at: `2026-10-0${n + 1}T10:00:00.000000Z` }), requests: [] }),
        });

        await store.create({ title: 'Login', slug: '1-login' });
        await store.update('1-login', { title: 'v2' });
        await store.accept('1-login', { criteria: [true], definition_of_done: [] });
        await store.archive('1-login');
        await store.plan('1-login', 'week-1');

        expect(sent.map((s) => [s.method, s.url, s.body])).toEqual([
            ['POST', '/api/projects/p/stories', { title: 'Login', slug: '1-login' }],
            ['PATCH', '/api/projects/p/stories/1-login', { title: 'v2' }],
            ['PATCH', '/api/projects/p/stories/1-login/accept', { criteria: [true], definition_of_done: [] }],
            ['DELETE', '/api/projects/p/stories/1-login', null],
            ['PUT', '/api/projects/p/stories/1-login/sprint', { sprint: 'week-1' }],
        ]);
        expect(store.items).toHaveLength(1);
        expect(store.find(1).title).toBe('v5');
    });

    it('accepting applies the requests that followed the story to the requests store', async () => {
        const store = await loaded([story({ status: 'in_sprint' })]);
        const requests = useSubmissionsStore();
        requests.project = 'p';
        requests.apply(request());
        mockApi({
            write: () => ({
                data: story({ status: 'done', updated_at: '2026-10-02T10:00:00.000000Z' }),
                requests: [request({ status: 'done', updated_at: '2026-10-02T10:00:00.000000Z' })],
            }),
        });

        const accepted = await store.accept('1-login');

        expect(accepted.status).toBe('done');
        expect(store.find(1).status).toBe('done');
        expect(requests.find(7).status).toBe('done');
    });

    it('drops a response for a project that is no longer selected', async () => {
        const store = await loaded();
        let release;
        global.fetch = vi.fn(async (url, opts = {}) => {
            if (url.includes('/sanctum/')) return ok(null, 204);
            if ((opts.method ?? 'GET') === 'GET') return ok({ data: [], meta: {} });
            await new Promise((resolve) => { release = resolve; });
            return ok({ data: story({ title: 'Late', updated_at: '2026-10-09T10:00:00.000000Z' }), requests: [] });
        });

        const pending = store.update('1-login', { title: 'Late' });
        await new Promise((resolve) => setTimeout(resolve));
        await store.load('other');
        release();
        await pending;

        expect(store.find(1)).toBeNull();
    });

    it('fetches one story and applies it with its requests', async () => {
        const store = useStoriesStore();
        store.project = 'p';
        const requests = useSubmissionsStore();
        requests.project = 'p';
        mockApi({ one: (slug) => ({ data: story({ slug }), requests: [request()] }) });

        const fetched = await store.fetchOne('1-login');

        expect(global.fetch.mock.calls.at(-1)[0]).toBe('/api/projects/p/stories/1-login');
        expect(fetched.slug).toBe('1-login');
        expect(store.findBySlug('1-login')).not.toBeNull();
        expect(requests.find(7)).not.toBeNull();
    });
});

describe('stories store: notifications', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    // A notification for project `project` that lists one change; `kind` and
    // `action: 'deleted'` read as the change's type and deleted flag.
    const event = ({ project = 'p', kind = 'story', action = 'updated', ...rest } = {}) => [project, {
        type: kind, id: 1, slug: '1-login', deleted: action === 'deleted', updated_at: '2026-10-02T10:00:00.000000Z', ...rest,
    }];

    async function holding(row = story()) {
        const store = useStoriesStore();
        mockApi({ index: [row] });
        await store.load('p');
        return store;
    }

    it('a created or updated story is fetched and applied', async () => {
        const store = await holding();
        mockApi({ one: () => ({ data: story({ title: 'Pushed', updated_at: '2026-10-02T10:00:00.000000Z' }), requests: [] }) });

        await store.take(...event());

        expect(global.fetch.mock.calls.at(-1)[0]).toBe('/api/projects/p/stories/1-login');
        expect(store.find(1).title).toBe('Pushed');
    });

    it('fetches nothing when the store already holds that version', async () => {
        const store = await holding(story({ updated_at: '2026-10-02T10:00:00.000000Z' }));
        global.fetch = vi.fn();

        await store.take(...event());

        expect(global.fetch).not.toHaveBeenCalled();
    });

    it('a deleted story is removed without a fetch', async () => {
        const store = await holding();
        global.fetch = vi.fn();

        await store.take(...event({ action: 'deleted' }));

        expect(global.fetch).not.toHaveBeenCalled();
        expect(store.find(1)).toBeNull();
    });

    it('ignores other kinds, other projects, and keeps the row when the fetch fails', async () => {
        const store = await holding();
        global.fetch = vi.fn();
        await store.take(...event({ kind: 'request' }));
        await store.take(...event({ project: 'other' }));
        expect(global.fetch).not.toHaveBeenCalled();

        global.fetch = vi.fn(async () => ({ ok: false, status: 500, json: async () => ({}) }));
        await store.take(...event());
        expect(store.find(1).title).toBe('Login');
    });
});

describe('stories store: the story pages', () => {
    beforeEach(() => setActivePinia(createPinia()));

    it('opening a story closes the last one\'s dialog and failure', () => {
        const store = useStoriesStore();
        store.show('edit');
        store.fail('Could not restore the story.');

        store.open('2-other');

        expect(store.openSlug).toBe('2-other');
        expect(store.dialog).toBeNull();
        expect(store.failure).toBeNull();
    });

    it('showing a dialog clears the last failure', () => {
        const store = useStoriesStore();
        store.fail('Nope');

        store.show('sprint');

        expect(store.dialog).toBe('sprint');
        expect(store.failure).toBeNull();
    });
});

describe('stories store: hostile slugs', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('cannot send a write to another endpoint through a crafted story slug', async () => {
        const sent = mockApi({ index: [], write: () => ({ data: story() }) });
        const store = useStoriesStore();
        await store.load('alpha');

        await store.archive('../../../users/7?');

        expect(sent[0].url).toBe('/api/projects/alpha/stories/..%2F..%2F..%2Fusers%2F7%3F');
    });
});
