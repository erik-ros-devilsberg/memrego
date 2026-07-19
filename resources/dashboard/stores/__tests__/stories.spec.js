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
});
