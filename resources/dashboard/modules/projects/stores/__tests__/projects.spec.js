import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useProjectsStore } from '../projects.js';

function project(overrides = {}) {
    return { id: 1, slug: 'kopplr-werkt', name: 'Kopplr Werkt', status: 'active', ...overrides };
}

// Route fetch by URL + method, like the component specs do.
function mockApi({ list = [], write } = {}) {
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url === '/api/projects') {
            return { ok: true, status: 200, json: async () => ({ data: list }) };
        }
        if (method === 'GET' && url.startsWith('/api/projects/')) {
            const slug = url.split('/').pop();
            const found = list.find((p) => p.slug === slug);
            return { ok: true, status: 200, json: async () => ({ data: found ?? project({ id: 99, slug }) }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        const body = opts.body ? JSON.parse(opts.body) : null;
        if (write) write({ url, method, body });
        // POST returns the created project; PATCH returns the merged project.
        const base = method === 'POST' ? project({ id: 42 }) : list.find((p) => url.endsWith(p.slug)) ?? project();
        return { ok: true, status: method === 'POST' ? 201 : 200, json: async () => ({ data: { ...base, ...body } }) };
    });
}

describe('projects store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads the project list, name-sorted', async () => {
        mockApi({ list: [project({ id: 2, name: 'Zed' }), project({ id: 1, name: 'Alpha' })] });
        const store = useProjectsStore();

        await store.load();

        expect(store.items.map((p) => p.name)).toEqual(['Alpha', 'Zed']);
        expect(store.loaded).toBe(true);
        expect(store.loading).toBe(false);
    });

    it('caches the load — a second call does not refetch, force does', async () => {
        mockApi({ list: [project()] });
        const store = useProjectsStore();

        await store.load();
        await store.load();
        expect(global.fetch).toHaveBeenCalledTimes(1);

        await store.load({ force: true });
        expect(global.fetch).toHaveBeenCalledTimes(2);
    });

    it('de-dupes concurrent loads into a single request', async () => {
        mockApi({ list: [project()] });
        const store = useProjectsStore();

        await Promise.all([store.load(), store.load()]);

        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('sets error on a failed load', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const store = useProjectsStore();

        await store.load();

        expect(store.error).toBe(true);
        expect(store.items).toEqual([]);
    });

    it('create posts and adds the project to the list', async () => {
        let sent = null;
        mockApi({ list: [], write: (w) => { sent = w; } });
        const store = useProjectsStore();

        const created = await store.create({ slug: 'new-one', name: 'New One' });

        expect(sent.method).toBe('POST');
        expect(sent.url).toBe('/api/projects');
        expect(created.slug).toBe('new-one');
        expect(store.items.some((p) => p.slug === 'new-one')).toBe(true);
    });

    it('update patches and replaces the project in place (no duplicate)', async () => {
        mockApi({ list: [project({ id: 1, slug: 'kopplr-werkt', name: 'Old' })] });
        const store = useProjectsStore();
        await store.load();

        const updated = await store.update('kopplr-werkt', { name: 'New Name' });

        expect(updated.name).toBe('New Name');
        expect(store.items).toHaveLength(1);
        expect(store.find('kopplr-werkt').name).toBe('New Name');
    });

    it('replaces the Definition of Done with a PUT and folds the project back in', async () => {
        const writes = [];
        mockApi({ list: [project({ definition_of_done: [] })], write: (w) => writes.push(w) });
        const store = useProjectsStore();
        await store.load();

        await store.saveDefinitionOfDone('kopplr-werkt', ['Tests pass']);

        expect(writes).toEqual([{ url: '/api/projects/kopplr-werkt/definition-of-done', method: 'PUT', body: { items: ['Tests pass'] } }]);
        // The mock echoes the body; what matters is that the response is folded in.
        expect(store.find('kopplr-werkt').items).toEqual(['Tests pass']);
    });

    it('fetchOne folds a single project into the list for deep links', async () => {
        mockApi({ list: [project({ id: 7, slug: 'deep', name: 'Deep' })] });
        const store = useProjectsStore();

        expect(store.find('deep')).toBeNull();
        const one = await store.fetchOne('deep');

        expect(one.slug).toBe('deep');
        expect(store.find('deep').name).toBe('Deep');
    });

    it('applies a row once, by id, and never lets an older version overwrite a newer one', () => {
        const store = useProjectsStore();
        store.apply(project({ name: 'New', updated_at: '2026-10-02T10:00:00.000000Z' }));
        store.apply(project({ name: 'Old', updated_at: '2026-10-01T10:00:00.000000Z' }));

        expect(store.items).toHaveLength(1);
        expect(store.find('kopplr-werkt').name).toBe('New');
    });

    it('takes a pushed project change: fetches the project unless that version is held', async () => {
        mockApi({ list: [project({ name: 'Renamed', updated_at: '2026-10-02T10:00:00.000000Z' })] });
        const store = useProjectsStore();
        store.apply(project({ updated_at: '2026-10-01T10:00:00.000000Z' }));

        await store.take({ type: 'project', id: 1, slug: 'kopplr-werkt', deleted: false, updated_at: '2026-10-02T10:00:00.000000Z' });
        expect(store.find('kopplr-werkt').name).toBe('Renamed');
        expect(global.fetch).toHaveBeenCalledTimes(1);

        await store.take({ type: 'project', id: 1, slug: 'kopplr-werkt', deleted: false, updated_at: '2026-10-02T10:00:00.000000Z' });
        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('fetches a project it does not hold yet (the viewer was just added to it)', async () => {
        mockApi({ list: [project({ id: 5, slug: 'new-one', name: 'New one' })] });
        const store = useProjectsStore();

        await store.take({ type: 'project', id: 5, slug: 'new-one', deleted: false, updated_at: '2026-10-02T10:00:00.000000Z' });

        expect(store.find('new-one').name).toBe('New one');
    });

    it('drops a deleted project from the list without a fetch (the viewer was removed)', async () => {
        mockApi();
        const store = useProjectsStore();
        store.apply(project());

        await store.take({ type: 'project', id: 1, slug: 'kopplr-werkt', deleted: true });

        expect(store.items).toEqual([]);
        expect(global.fetch).not.toHaveBeenCalled();
    });

    it('ignores changes that are not about a project', async () => {
        mockApi();
        const store = useProjectsStore();

        await store.take({ type: 'story', id: 3, slug: '01-a', deleted: false });

        expect(global.fetch).not.toHaveBeenCalled();
    });
});
