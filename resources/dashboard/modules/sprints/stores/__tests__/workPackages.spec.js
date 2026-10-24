import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useWorkPackagesStore } from '../workPackages.js';
import { useSprintsStore } from '../sprints.js';

function workPackage(overrides = {}) {
    return {
        id: 1, sprint_id: 4, position: 1, text: 'Build it', status: 'open', story: null, assignee: null,
        updated_at: '2026-10-01T10:00:00.000000Z', can: { update: true }, ...overrides,
    };
}

function sprintRow(overrides = {}) {
    return { id: 4, slug: 's', name: 'S', status: 'in_progress', work_packages_count: 1, work_packages_done_count: 0, stories: [], updated_at: '2026-10-05T10:00:00.000000Z', ...overrides };
}

const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });

// Route fetch by URL + method: the work-packages GET answers the list, a GET of
// one answers `one(id)`, and every write answers `write({ url, method, body })`.
function mockApi({ index = [], meta = { can_create: true }, one, write } = {}) {
    const sent = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        if (method === 'GET' && url.endsWith('/work-packages')) return ok({ data: index, meta });
        if (method === 'GET') return ok(one(Number(url.split('/').pop())));
        const body = typeof opts.body === 'string' ? JSON.parse(opts.body) : opts.body ?? null;
        sent.push({ url, method, body });
        return ok(write({ url, method, body }));
    });
    return sent;
}

describe('work packages store: loading', () => {
    beforeEach(() => setActivePinia(createPinia()));
    afterEach(() => vi.restoreAllMocks());

    it('loads a sprint\'s work packages once, with whether the viewer may add one', async () => {
        mockApi({ index: [workPackage({ id: 2, position: 2 }), workPackage({ id: 1, position: 1 })] });
        const store = useWorkPackagesStore();

        await Promise.all([store.load('p', 's'), store.load('p', 's')]);
        await store.load('p', 's');

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects/p/sprints/s/work-packages');
        expect(store.forSprint(4).map((w) => w.id)).toEqual([1, 2]);
        expect(store.loaded('s')).toBe(true);
        expect(store.canCreate.s).toBe(true);
    });

    it('holds each sprint\'s work packages beside the others, and replaces them all for another project', async () => {
        mockApi({ index: [workPackage({ id: 1, sprint_id: 4 })] });
        const store = useWorkPackagesStore();
        await store.load('p', 's');
        mockApi({ index: [workPackage({ id: 2, sprint_id: 5 })] });
        await store.load('p', 't');

        expect(store.forSprint(4).map((w) => w.id)).toEqual([1]);
        expect(store.forSprint(5).map((w) => w.id)).toEqual([2]);

        mockApi({ index: [] });
        const pending = store.load('other', 's');
        expect(store.find(1)).toBeNull();
        expect(store.loaded('t')).toBe(false);
        await pending;
    });

    it('marks a failed load', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const store = useWorkPackagesStore();

        await store.load('p', 's');

        expect(store.loads.s).toBe('failed');
        expect(store.loaded('s')).toBe(false);
    });

    it('apply never lets an older version overwrite a newer one', () => {
        const store = useWorkPackagesStore();

        store.apply(workPackage({ status: 'done', updated_at: '2026-10-05T10:00:00.000000Z' }));
        store.apply(workPackage({ status: 'open' }));

        expect(store.find(1).status).toBe('done');
    });
});

describe('work packages store: writes', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    async function loaded() {
        mockApi({ index: [workPackage()] });
        const store = useWorkPackagesStore();
        await store.load('p', 's');
        const sprints = useSprintsStore();
        sprints.project = 'p';
        sprints.apply(sprintRow({ updated_at: '2026-10-01T10:00:00.000000Z' }));
        return store;
    }

    it('each write sends to its endpoint and applies the work package and its sprint row', async () => {
        const store = await loaded();
        const sent = mockApi({
            write: ({ method }) => (method === 'DELETE'
                ? { sprint: sprintRow({ work_packages_count: 0, updated_at: '2026-10-09T10:00:00.000000Z' }) }
                : { data: workPackage({ id: 1, status: 'done', updated_at: '2026-10-05T10:00:00.000000Z' }), sprint: sprintRow({ work_packages_done_count: 1 }) }),
        });

        await store.create('s', { text: 'More', story: null });
        await store.update('s', 1, { status: 'done' });
        await store.assign('s', 1, 7);
        expect(store.find(1).status).toBe('done');
        expect(useSprintsStore().find(4).work_packages_done_count).toBe(1);

        await store.destroy('s', 1);

        expect(sent.map((s) => `${s.method} ${s.url}`)).toEqual([
            'POST /api/projects/p/sprints/s/work-packages',
            'PATCH /api/projects/p/sprints/s/work-packages/1',
            'PUT /api/projects/p/sprints/s/work-packages/1/assignee',
            'DELETE /api/projects/p/sprints/s/work-packages/1',
        ]);
        expect(sent[2].body).toEqual({ user_id: 7 });
        expect(store.find(1)).toBeNull();
        expect(useSprintsStore().find(4).work_packages_count).toBe(0);
    });

    it('a failed write throws and changes nothing', async () => {
        const store = await loaded();
        global.fetch = vi.fn(async (url) => (url.includes('csrf') ? ok(null, 204) : { ok: false, status: 409, json: async () => ({ message: 'taken' }) }));

        await expect(store.assign('s', 1, 7)).rejects.toMatchObject({ status: 409 });
        expect(store.find(1).assignee).toBeNull();
    });
});

describe('work packages store: notifications', () => {
    beforeEach(() => setActivePinia(createPinia()));
    afterEach(() => vi.restoreAllMocks());

    async function loaded() {
        mockApi({ index: [workPackage()] });
        const store = useWorkPackagesStore();
        await store.load('p', 's');
        useSprintsStore().project = 'p';
        return store;
    }

    const change = (overrides) => ({ type: 'work_package', id: 1, sprint: 's', story: null, deleted: false, updated_at: '2026-10-05T10:00:00.000000Z', ...overrides });

    it('take fetches a changed work package of a held sprint, with its sprint', async () => {
        const store = await loaded();
        mockApi({ one: (id) => ({ data: workPackage({ id, status: 'done', updated_at: '2026-10-05T10:00:00.000000Z' }), sprint: sprintRow() }) });

        await store.take('p', change());

        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects/p/sprints/s/work-packages/1');
        expect(store.find(1).status).toBe('done');
        expect(useSprintsStore().find(4)).not.toBeNull();
    });

    it('take fetches nothing for a version already held, a sprint not held, another type or project', async () => {
        const store = await loaded();
        mockApi({ one: () => { throw new Error('no fetch expected'); } });

        await store.take('p', change({ updated_at: '2026-10-01T10:00:00.000000Z' }));
        await store.take('p', change({ id: 9, sprint: 'not-opened' }));
        await store.take('p', change({ type: 'sprint' }));
        await store.take('other', change());

        expect(global.fetch).not.toHaveBeenCalled();
        expect(store.find(9)).toBeNull();
    });

    it('take removes a deleted work package without a fetch, and a failed fetch keeps the row', async () => {
        const store = await loaded();
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });

        await store.take('p', change({ updated_at: '2026-10-09T10:00:00.000000Z' }));
        expect(store.find(1).status).toBe('open');

        await store.take('p', change({ deleted: true }));
        expect(store.find(1)).toBeNull();
        expect(global.fetch).toHaveBeenCalledTimes(1);
    });
});
