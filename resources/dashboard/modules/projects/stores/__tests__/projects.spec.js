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

        expect(store.projects.map((p) => p.name)).toEqual(['Alpha', 'Zed']);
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
        expect(store.projects).toEqual([]);
    });

    it('create posts and adds the project to the list', async () => {
        let sent = null;
        mockApi({ list: [], write: (w) => { sent = w; } });
        const store = useProjectsStore();

        const created = await store.create({ slug: 'new-one', name: 'New One' });

        expect(sent.method).toBe('POST');
        expect(sent.url).toBe('/api/projects');
        expect(created.slug).toBe('new-one');
        expect(store.projects.some((p) => p.slug === 'new-one')).toBe(true);
    });

    it('update patches and replaces the project in place (no duplicate)', async () => {
        mockApi({ list: [project({ id: 1, slug: 'kopplr-werkt', name: 'Old' })] });
        const store = useProjectsStore();
        await store.load();

        const updated = await store.update('kopplr-werkt', { name: 'New Name' });

        expect(updated.name).toBe('New Name');
        expect(store.projects).toHaveLength(1);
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
});
