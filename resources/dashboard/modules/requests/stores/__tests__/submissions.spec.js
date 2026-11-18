import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useSubmissionsStore } from '../submissions.js';

function submission(overrides = {}) {
    return {
        id: 1, type: 'bug', title: 'Login broken', body: 'Details', status: 'new', user_story_id: null,
        created_at: '2026-10-01T10:00:00.000000Z', updated_at: '2026-10-01T10:00:00.000000Z', can: { update: true }, ...overrides,
    };
}

const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });

// Route fetch by URL + method: the /submissions GET answers the list, a GET of
// one request answers `one(id)`, and every write answers `write({ url, method, body })`.
function mockApi({ index = [], meta = { can_create: true }, one, write } = {}) {
    const sent = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        if (method === 'GET' && url.endsWith('/submissions')) return ok({ data: index, meta });
        if (method === 'GET') return ok({ data: one(Number(url.split('/').pop())) });
        const body = typeof opts.body === 'string' ? JSON.parse(opts.body) : opts.body ?? null;
        sent.push({ url, method, body });
        return ok(write ? write({ url, method, body }) : null, write ? 200 : 204);
    });
    return sent;
}

describe('submissions store: loading', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads the project\'s requests once, newest first, with the can meta', async () => {
        mockApi({
            index: [submission({ id: 1, created_at: '2026-10-01T10:00:00.000000Z' }), submission({ id: 2, created_at: '2026-10-02T10:00:00.000000Z' })],
            meta: { can_create: true, can_delete: true },
        });
        const store = useSubmissionsStore();

        await store.load('p');
        await store.load('p');

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects/p/submissions');
        expect(store.items.map((s) => s.id)).toEqual([2, 1]);
        expect(store.canCreate).toBe(true);
        expect(store.canDelete).toBe(true);
        expect(store.loaded).toBe(true);
    });

    it('replaces the requests when another project is selected', async () => {
        mockApi({ index: [submission({ id: 1 })] });
        const store = useSubmissionsStore();
        await store.load('one');

        mockApi({ index: [submission({ id: 5 })] });
        const pending = store.load('two');
        expect(store.items).toEqual([]);
        await pending;

        expect(store.project).toBe('two');
        expect(store.items.map((s) => s.id)).toEqual([5]);
    });

    it('holds the open request, and forgets it when another project is selected', async () => {
        mockApi({ index: [submission({ id: 1 })] });
        const store = useSubmissionsStore();
        await store.load('one');

        store.open(1);
        expect(store.openId).toBe(1);

        await store.load('two');
        expect(store.openId).toBeNull();
    });

    it('drops a load for a project that is no longer selected', async () => {
        let releaseSlow;
        global.fetch = vi.fn(async (url) => {
            if (url.includes('/one/')) {
                await new Promise((resolve) => { releaseSlow = resolve; });
                return ok({ data: [submission({ id: 1 })], meta: {} });
            }
            return ok({ data: [submission({ id: 5 })], meta: {} });
        });
        const store = useSubmissionsStore();

        const slow = store.load('one');
        await store.load('two');
        releaseSlow();
        await slow;

        expect(store.items.map((s) => s.id)).toEqual([5]);
    });

    it('sets error on a failed load', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const store = useSubmissionsStore();

        await store.load('p');

        expect(store.error).toBe(true);
    });

    it('a silent reload takes the server\'s list without flagging loading, and keeps it on failure', async () => {
        mockApi({ index: [submission({ id: 1 }), submission({ id: 2 })] });
        const store = useSubmissionsStore();
        await store.load('p');

        mockApi({ index: [submission({ id: 1, status: 'done', updated_at: '2026-10-05T10:00:00.000000Z' })] });
        const pending = store.load('p', { silent: true });
        expect(store.loading).toBe(false);
        await pending;
        expect(store.items.map((s) => [s.id, s.status])).toEqual([[1, 'done']]);

        global.fetch = vi.fn(async () => ({ ok: false, status: 500, json: async () => ({}) }));
        await store.load('p', { silent: true });
        expect(store.items).toHaveLength(1);
        expect(store.error).toBe(false);
    });
});

describe('submissions store: one row per request', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('apply puts a request in or replaces it; remove takes it out', async () => {
        mockApi({ index: [submission({ id: 1 })] });
        const store = useSubmissionsStore();
        await store.load('p');

        store.apply(submission({ id: 2, created_at: '2026-10-03T10:00:00.000000Z' }));
        store.apply(submission({ id: 1, title: 'Edited', updated_at: '2026-10-04T10:00:00.000000Z' }));
        expect(store.items.map((s) => [s.id, s.title])).toEqual([[2, 'Login broken'], [1, 'Edited']]);

        store.remove(2);
        expect(store.items.map((s) => s.id)).toEqual([1]);
        expect(store.find(2)).toBeNull();
    });

    it('never lets an older version overwrite a newer one', async () => {
        mockApi({ index: [submission({ id: 1, title: 'New', updated_at: '2026-10-04T10:00:00.000000Z' })] });
        const store = useSubmissionsStore();
        await store.load('p');

        store.apply(submission({ id: 1, title: 'Old', updated_at: '2026-10-03T10:00:00.000000Z' }));

        expect(store.find(1).title).toBe('New');
    });

    it('takes the same version again (fresh image links)', async () => {
        mockApi({ index: [submission({ id: 1, images: [{ id: 9, url: 'old' }] })] });
        const store = useSubmissionsStore();
        await store.load('p');

        store.apply(submission({ id: 1, images: [{ id: 9, url: 'fresh' }] }));

        expect(store.find(1).images[0].url).toBe('fresh');
    });

    it('derives a story\'s requests and the open (new) requests', async () => {
        mockApi({
            index: [
                submission({ id: 1, user_story_id: 7, status: 'promoted' }),
                submission({ id: 2, user_story_id: 8, status: 'promoted' }),
                submission({ id: 3 }),
            ],
        });
        const store = useSubmissionsStore();
        await store.load('p');

        expect(store.forStory(7).map((s) => s.id)).toEqual([1]);
        expect(store.newRequests.map((s) => s.id)).toEqual([3]);

        store.apply(submission({ id: 3, user_story_id: 7, status: 'promoted', updated_at: '2026-10-02T10:00:00.000000Z' }));
        expect(store.forStory(7).map((s) => s.id).sort()).toEqual([1, 3]);
        expect(store.newRequests).toEqual([]);
    });

    it('counts the dashboard\'s request numbers', async () => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date('2026-10-10T12:00:00Z'));
        mockApi({
            index: [
                submission({ id: 1, type: 'bug', created_at: '2026-10-02T10:00:00.000000Z' }),
                submission({ id: 2, type: 'feature', created_at: '2026-10-01T10:00:00.000000Z' }),
                submission({ id: 3, status: 'promoted' }),
                submission({ id: 4, status: 'done', updated_at: '2026-10-08T10:00:00.000000Z' }),
                submission({ id: 5, status: 'done', updated_at: '2026-09-20T10:00:00.000000Z' }),
                submission({ id: 6, status: 'declined' }),
            ],
        });
        const store = useSubmissionsStore();
        await store.load('p');

        expect(store.numbers).toEqual({
            to_decide: 2, bugs: 1, features: 1, oldest_at: '2026-10-01T10:00:00.000000Z', in_progress: 1, done_this_week: 1,
        });
        vi.useRealTimers();
    });
});

describe('submissions store: writes apply their response', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('create, update and the triage actions send their call and apply the returned request', async () => {
        let version = 0;
        const sent = mockApi({
            index: [submission({ id: 7 })],
            write: ({ method, body }) => {
                version += 1;
                const stamp = `2026-10-0${version + 1}T10:00:00.000000Z`;
                return { data: submission({ id: method === 'POST' && body?.title ? 99 : 7, ...body, status: `after-${version}`, created_at: stamp, updated_at: stamp }) };
            },
        });
        const store = useSubmissionsStore();
        await store.load('p');

        await store.create({ type: 'feature', title: 'Brand new', body: null });
        await store.update(7, { title: 'After' });
        await store.attachStory(7, 12);
        await store.detachStory(7);
        await store.decline(7, 'Out of scope');
        await store.decline(7);
        await store.reopen(7);
        await store.markDone(7);

        const base = '/api/projects/p/submissions';
        expect(sent).toEqual([
            { method: 'POST', url: base, body: { type: 'feature', title: 'Brand new', body: null } },
            { method: 'PATCH', url: `${base}/7`, body: { title: 'After' } },
            { method: 'PUT', url: `${base}/7/story`, body: { user_story_id: 12 } },
            { method: 'DELETE', url: `${base}/7/story`, body: null },
            { method: 'POST', url: `${base}/7/decline`, body: { reason: 'Out of scope' } },
            { method: 'POST', url: `${base}/7/decline`, body: null },
            { method: 'POST', url: `${base}/7/reopen`, body: null },
            { method: 'POST', url: `${base}/7/done`, body: null },
        ]);
        expect(store.find(99).title).toBe('Brand new');
        expect(store.find(7).status).toBe('after-8');
        expect(store.items).toHaveLength(2);
    });

    it('votes and withdraws, applying the request with its new tally', async () => {
        let version = 0;
        const sent = mockApi({
            index: [submission({ id: 7 })],
            write: ({ method }) => {
                version += 1;
                const stamp = `2026-10-0${version + 1}T10:00:00.000000Z`;
                return { data: submission({ id: 7, up_votes: method === 'PUT' ? 1 : 0, my_vote: method === 'PUT' ? 'up' : null, updated_at: stamp }) };
            },
        });
        const store = useSubmissionsStore();
        await store.load('p');

        await store.vote(7, 'up');
        expect(store.find(7).up_votes).toBe(1);
        await store.withdrawVote(7);

        const base = '/api/projects/p/submissions';
        expect(sent).toEqual([
            { method: 'PUT', url: `${base}/7/vote`, body: { direction: 'up' } },
            { method: 'DELETE', url: `${base}/7/vote`, body: null },
        ]);
        expect(store.find(7).my_vote).toBeNull();
    });

    it('adding and removing an image apply the request the server returns', async () => {
        const sent = mockApi({
            index: [submission({ id: 4, images: [{ id: 9 }, { id: 10 }] })],
            write: ({ method }) => ({
                data: submission({
                    id: 4,
                    images: method === 'POST' ? [{ id: 9 }, { id: 10 }, { id: 11 }] : [{ id: 10 }],
                    updated_at: method === 'POST' ? '2026-10-02T10:00:00.000000Z' : '2026-10-03T10:00:00.000000Z',
                }),
            }),
        });
        const store = useSubmissionsStore();
        await store.load('p');
        const file = new File(['x'], 'shot.png', { type: 'image/png' });

        await store.addImage(4, file);
        expect(sent[0].url).toBe('/api/projects/p/submissions/4/images');
        expect(sent[0].body.get('image')).toBe(file);
        expect(store.find(4).images.map((i) => i.id)).toEqual([9, 10, 11]);

        await store.removeImage(4, 9);
        expect(sent[1]).toEqual({ url: '/api/projects/p/submissions/4/images/9', method: 'DELETE', body: null });
        expect(store.find(4).images.map((i) => i.id)).toEqual([10]);
    });

    it('deletes several requests in one call and removes them', async () => {
        const sent = mockApi({ index: [submission({ id: 1 }), submission({ id: 2 }), submission({ id: 3 })] });
        const store = useSubmissionsStore();
        await store.load('p');

        await store.removeMany([1, 3]);

        expect(sent).toEqual([{ url: '/api/projects/p/submissions/delete', method: 'POST', body: { ids: [1, 3] } }]);
        expect(store.items.map((s) => s.id)).toEqual([2]);
    });

    it('moves a request to another project and lets it go', async () => {
        const sent = mockApi({
            index: [submission({ id: 7 }), submission({ id: 8 })],
            write: ({ body }) => ({ data: submission({ id: 7, project_id: 2, ...body }) }),
        });
        const store = useSubmissionsStore();
        await store.load('p');
        store.open(7);

        const moved = await store.move(7, 'other');

        expect(sent).toEqual([{ url: '/api/projects/p/submissions/7/project', method: 'PUT', body: { project: 'other' } }]);
        expect(moved.project_id).toBe(2);
        expect(store.items.map((s) => s.id)).toEqual([8]);
        expect(store.openId).toBeNull();
    });

    it('fetches one request and applies it', async () => {
        mockApi({ index: [submission({ id: 7 })], one: (id) => submission({ id, title: 'Fresh', updated_at: '2026-10-02T10:00:00.000000Z' }) });
        const store = useSubmissionsStore();
        await store.load('p');

        await store.fetchOne(7);

        expect(store.find(7).title).toBe('Fresh');
    });
});

describe('submissions store: the requests page', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('opening another request closes the last one\'s dialog, image and failure', () => {
        const store = useSubmissionsStore();
        store.open(1);
        store.show('decline');
        store.view(2);
        store.fail('Nope');

        store.open(3);

        expect([store.openId, store.dialog, store.viewing, store.failure]).toEqual([3, null, null, null]);
    });

    it('picks requests for bulk delete and deletes them after the confirmation', async () => {
        const sent = mockApi({ index: [submission({ id: 1 }), submission({ id: 2 }), submission({ id: 3 })] });
        const store = useSubmissionsStore();
        await store.load('p');

        store.startSelecting();
        store.choose(1, true);
        store.choose(3, true);
        store.choose(1, false);
        store.choose(2, true);
        store.show('delete');
        await store.deleteChosen();

        expect(sent).toEqual([{ url: '/api/projects/p/submissions/delete', method: 'POST', body: { ids: [3, 2] } }]);
        expect(store.items.map((s) => s.id)).toEqual([1]);
        expect([store.selecting, store.chosen, store.dialog]).toEqual([false, [], null]);
    });

    it('keeps the selection and says so when the delete fails', async () => {
        mockApi({ index: [submission({ id: 1 })] });
        const store = useSubmissionsStore();
        await store.load('p');
        global.fetch = vi.fn(async (url) => (url.includes('csrf')
            ? ok(null, 204)
            : { ok: false, status: 500, json: async () => ({}) }));

        store.startSelecting();
        store.choose(1, true);
        await store.deleteChosen();

        expect(store.selecting).toBe(true);
        expect(store.chosen).toEqual([1]);
        expect(store.failure).toBe('Could not delete the requests. Please try again.');
    });
});

describe('submissions store: notifications', () => {
    beforeEach(() => setActivePinia(createPinia()));
    afterEach(() => vi.restoreAllMocks());

    // A notification for project `project` that lists one change; `kind` and
    // `action: 'deleted'` read as the change's type and deleted flag.
    const event = ({ project = 'p', kind = 'request', action = 'updated', ...rest } = {}) => [project, {
        type: kind, id: 7, deleted: action === 'deleted', updated_at: '2026-10-02T10:00:00.000000Z', ...rest,
    }];

    it('fetches a created or updated request and applies it', async () => {
        mockApi({ index: [submission({ id: 7 })], one: (id) => submission({ id, title: `Fetched ${id}`, updated_at: '2026-10-02T10:00:00.000000Z' }) });
        const store = useSubmissionsStore();
        await store.load('p');

        await store.take(...event());
        await store.take(...event({ action: 'created', id: 8 }));

        expect(global.fetch.mock.calls.slice(1).map(([url]) => url)).toEqual(['/api/projects/p/submissions/7', '/api/projects/p/submissions/8']);
        expect(store.find(7).title).toBe('Fetched 7');
        expect(store.find(8).title).toBe('Fetched 8');
    });

    it('skips the fetch when it already holds that version', async () => {
        mockApi({ index: [submission({ id: 7, updated_at: '2026-10-02T10:00:00.000000Z' })] });
        const store = useSubmissionsStore();
        await store.load('p');

        await store.take(...event());

        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('removes a deleted request without a fetch', async () => {
        mockApi({ index: [submission({ id: 7 })] });
        const store = useSubmissionsStore();
        await store.load('p');

        await store.take(...event({ action: 'deleted' }));

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(store.items).toEqual([]);
    });

    it('ignores notifications of another project or kind', async () => {
        mockApi({ index: [submission({ id: 7 })] });
        const store = useSubmissionsStore();
        await store.load('p');

        await store.take(...event({ project: 'other', action: 'deleted' }));
        await store.take(...event({ kind: 'story', action: 'deleted' }));

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(store.items).toHaveLength(1);
    });

    it('keeps what it holds when the fetch fails', async () => {
        global.fetch = vi.fn(async (url) => (url.endsWith('/submissions')
            ? ok({ data: [submission({ id: 7 })], meta: {} })
            : { ok: false, status: 404, json: async () => ({}) }));
        const store = useSubmissionsStore();
        await store.load('p');

        await store.take(...event());

        expect(store.find(7).title).toBe('Login broken');
    });
});
