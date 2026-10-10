import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useWorkPackagesStore } from '../workPackages.js';

function workPackage(overrides = {}) {
    return {
        id: 3,
        sprint_id: 1,
        position: 1,
        text: 'Build the form',
        status: 'open',
        story: null,
        assignee: null,
        can: { update: true, delete: false, change_status: true },
        ...overrides,
    };
}

describe('work packages store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads a sprint bucket once, keyed by project and sprint', async () => {
        global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: [workPackage()] }) }));
        const store = useWorkPackagesStore();

        await store.load('kopplr-werkt', 'week-40');
        await store.load('kopplr-werkt', 'week-40');

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects/kopplr-werkt/sprints/week-40/work-packages');
        expect(store.for('kopplr-werkt', 'week-40').items).toHaveLength(1);
        expect(store.for('kopplr-werkt', 'week-41').items).toHaveLength(0);
    });

    it('sets error on a failed load', async () => {
        global.fetch = vi.fn(async () => ({ ok: false, status: 500, json: async () => ({}) }));
        const store = useWorkPackagesStore();

        await store.load('kopplr-werkt', 'week-40');

        expect(store.for('kopplr-werkt', 'week-40').error).toBe(true);
    });

    it('update PATCHes the work package and replaces it in the bucket', async () => {
        global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: [workPackage()] }) }));
        const store = useWorkPackagesStore();
        await store.load('kopplr-werkt', 'week-40');
        const calls = [];
        global.fetch = vi.fn(async (url, opts = {}) => {
            if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
            calls.push({ url, method: opts.method, body: JSON.parse(opts.body) });
            return { ok: true, status: 200, json: async () => ({ data: workPackage({ story: { slug: '41-login', title: 'Login' } }) }) };
        });

        await store.update('kopplr-werkt', 'week-40', 3, { story: '41-login' });

        expect(calls).toEqual([{
            url: '/api/projects/kopplr-werkt/sprints/week-40/work-packages/3',
            method: 'PATCH',
            body: { story: '41-login' },
        }]);
        expect(store.for('kopplr-werkt', 'week-40').items[0].story.slug).toBe('41-login');
    });

    // Load one work package, then answer every write with `respond(url, method, body)`.
    async function loaded(respond) {
        global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: [workPackage()], meta: { can_create: true } }) }));
        const store = useWorkPackagesStore();
        await store.load('kw', 'w40');
        const calls = [];
        global.fetch = vi.fn(async (url, opts = {}) => {
            if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
            const body = opts.body ? JSON.parse(opts.body) : null;
            calls.push({ url, method: opts.method, body });
            return respond(url, opts.method, body);
        });
        return { store, calls, bucket: store.for('kw', 'w40') };
    }

    it('keeps whether the viewer may add work packages', async () => {
        const { bucket } = await loaded(() => null);
        expect(bucket.canCreate).toBe(true);
    });

    it('create POSTs a work package and adds it to the bucket', async () => {
        const { store, calls, bucket } = await loaded(() => ({
            ok: true, status: 201, json: async () => ({ data: workPackage({ id: 9, text: 'New' }) }),
        }));

        await store.create('kw', 'w40', { text: 'New', story: '41-login' });

        expect(calls).toEqual([{ url: '/api/projects/kw/sprints/w40/work-packages', method: 'POST', body: { text: 'New', story: '41-login' } }]);
        expect(bucket.items.map((w) => w.id)).toEqual([3, 9]);
    });

    it('assign PUTs the assignee (null releases) and replaces the work package', async () => {
        const { store, calls, bucket } = await loaded(() => ({
            ok: true, status: 200, json: async () => ({ data: workPackage({ assignee: { id: 5, name: 'Ada' } }) }),
        }));

        await store.assign('kw', 'w40', 3, 5);

        expect(calls).toEqual([{ url: '/api/projects/kw/sprints/w40/work-packages/3/assignee', method: 'PUT', body: { user_id: 5 } }]);
        expect(bucket.items[0].assignee.name).toBe('Ada');
    });

    it('remove DELETEs the work package and drops it from the bucket', async () => {
        const { store, calls, bucket } = await loaded(() => ({ ok: true, status: 204, json: async () => null }));

        await store.remove('kw', 'w40', 3);

        expect(calls).toEqual([{ url: '/api/projects/kw/sprints/w40/work-packages/3', method: 'DELETE', body: null }]);
        expect(bucket.items).toEqual([]);
    });
});

describe('work packages store silent refresh', () => {
    beforeEach(() => setActivePinia(createPinia()));
    afterEach(() => vi.restoreAllMocks());

    it('refetches a loaded sprint without flagging loading', async () => {
        global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: [workPackage()] }) }));
        const store = useWorkPackagesStore();
        await store.load('p', 's');

        global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: [workPackage({ status: 'done' })] }) }));
        const pending = store.load('p', 's', { silent: true });
        expect(store.for('p', 's').loading).toBe(false);
        await pending;

        expect(store.for('p', 's').items[0].status).toBe('done');
    });

    it('keeps the items and shows no error when a silent refresh fails', async () => {
        global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: [workPackage()] }) }));
        const store = useWorkPackagesStore();
        await store.load('p', 's');

        global.fetch = vi.fn(async () => ({ ok: false, status: 500, json: async () => ({}) }));
        await store.load('p', 's', { silent: true });

        expect(store.for('p', 's').items).toHaveLength(1);
        expect(store.for('p', 's').error).toBe(false);
    });
});
