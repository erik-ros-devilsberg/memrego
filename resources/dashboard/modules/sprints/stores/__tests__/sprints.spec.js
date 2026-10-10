import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useSprintsStore } from '../sprints.js';

// A list (index) sprint: flat fields, no `stories` relation.
function listSprint(overrides = {}) {
    return { id: 1, slug: '01-first', name: 'First', status: 'proposed', stories_count: 3, shaped_by_name: 'Ada', created_at: '2026-05-29T10:00:00Z', ...overrides };
}

// A detail (show) sprint: carries `stories`, no stories_count/shaped_by_name.
function detailSprint(overrides = {}) {
    return { id: 1, slug: '01-first', name: 'First', status: 'proposed', goal: 'g', risks: 'r', acceptance_criteria: [], tasks: [], stories: [{ id: 9, slug: '03-login', title: 'Login', status: 'in_sprint' }], ...overrides };
}

// Route by URL + method: index GET, single GET (show), PATCH (base/approve/cancel).
function mockApi({ index = [], detail, onPatch, onApprove, onCancel } = {}) {
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/sprints')) {
            return { ok: true, status: 200, json: async () => ({ data: index }) };
        }
        if (method === 'GET') {
            return { ok: true, status: 200, json: async () => ({ data: detail ?? detailSprint() }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        if (method === 'PATCH' && url.endsWith('/approve')) return onApprove(url);
        if (method === 'PATCH' && url.endsWith('/cancel')) return onCancel(url);
        if (method === 'PATCH') return onPatch(url, JSON.parse(opts.body));
        throw new Error(`unexpected ${method} ${url}`);
    });
}

describe('sprints store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads the sprint list, cached per slug', async () => {
        mockApi({ index: [listSprint()] });
        const store = useSprintsStore();

        await store.load('kopplr-werkt');
        await store.load('kopplr-werkt');

        expect(store.for('kopplr-werkt').sprints).toHaveLength(1);
        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('keeps buckets independent per project slug', async () => {
        mockApi({ index: [listSprint()] });
        const store = useSprintsStore();

        await store.load('one');
        await store.load('two');

        expect(store.for('one')).not.toBe(store.for('two'));
        expect(global.fetch).toHaveBeenCalledTimes(2);
    });

    it('sets error on a failed load', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const store = useSprintsStore();

        await store.load('kopplr-werkt');

        expect(store.for('kopplr-werkt').error).toBe(true);
    });

    it('fetchOne folds the detail into the list item, keeping list-only fields', async () => {
        mockApi({ index: [listSprint({ stories_count: 3, shaped_by_name: 'Ada' })], detail: detailSprint() });
        const store = useSprintsStore();
        await store.load('kopplr-werkt');

        const one = await store.fetchOne('kopplr-werkt', '01-first');

        // The returned/stored sprint has the detail's stories AND the list's count.
        expect(one.stories).toHaveLength(1);
        expect(one.stories_count).toBe(3);
        const stored = store.for('kopplr-werkt').sprints[0];
        expect(stored.stories_count).toBe(3);
        expect(stored.stories).toHaveLength(1);
    });

    it('update patches and merges, keeping the list-only fields', async () => {
        const onPatch = vi.fn(async (url, body) => ({ ok: true, status: 200, json: async () => ({ data: detailSprint({ name: body.name }) }) }));
        mockApi({ index: [listSprint({ stories_count: 3 })], onPatch });
        const store = useSprintsStore();
        await store.load('kopplr-werkt');

        const updated = await store.update('kopplr-werkt', '01-first', { name: 'Renamed' });

        expect(updated.name).toBe('Renamed');
        expect(store.for('kopplr-werkt').sprints[0].stories_count).toBe(3);
        expect(store.for('kopplr-werkt').sprints[0].name).toBe('Renamed');
    });

    it('transition approves and reflects the new status in the list', async () => {
        const onApprove = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: detailSprint({ status: 'in_progress' }) }) }));
        mockApi({ index: [listSprint({ status: 'proposed', stories_count: 3 })], onApprove });
        const store = useSprintsStore();
        await store.load('kopplr-werkt');

        const approved = await store.transition('kopplr-werkt', '01-first', 'approve');

        // Approving starts the sprint.
        expect(approved.status).toBe('in_progress');
        // The list item's status updates so it moves groups; the count is kept.
        expect(store.for('kopplr-werkt').sprints[0].status).toBe('in_progress');
        expect(store.for('kopplr-werkt').sprints[0].stories_count).toBe(3);
    });

    it('transition sends a body when given one (close)', async () => {
        const calls = [];
        mockApi({ index: [listSprint({ status: 'review' })] });
        const store = useSprintsStore();
        await store.load('kopplr-werkt');
        global.fetch = vi.fn(async (url, opts = {}) => {
            if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
            calls.push({ url, method: opts.method, body: JSON.parse(opts.body) });
            return { ok: true, status: 200, json: async () => ({ data: detailSprint({ status: 'done' }) }) };
        });

        const closed = await store.transition('kopplr-werkt', '01-first', 'close', { unfinished: { '03-a': 'backlog' } });

        expect(calls).toEqual([{
            url: '/api/projects/kopplr-werkt/sprints/01-first/close',
            method: 'PATCH',
            body: { unfinished: { '03-a': 'backlog' } },
        }]);
        expect(closed.status).toBe('done');
        expect(store.for('kopplr-werkt').sprints[0].status).toBe('done');
    });

    it('create POSTs the sprint and adds it to a loaded list', async () => {
        const calls = [];
        global.fetch = vi.fn(async (url, opts = {}) => {
            if (url.includes('/sanctum/csrf-cookie')) {
                return { ok: true, status: 204, json: async () => null };
            }
            if ((opts.method ?? 'GET') === 'GET') {
                return { ok: true, status: 200, json: async () => ({ data: [] }) };
            }
            calls.push({ url, method: opts.method, body: JSON.parse(opts.body) });
            return { ok: true, status: 201, json: async () => ({ data: listSprint({ id: 5, slug: 'new', name: 'New' }) }) };
        });
        const store = useSprintsStore();
        await store.load('kw');

        const created = await store.create('kw', { name: 'New', slug: 'new' });

        expect(calls[0]).toEqual({ url: '/api/projects/kw/sprints', method: 'POST', body: { name: 'New', slug: 'new' } });
        expect(created.slug).toBe('new');
        expect(store.for('kw').sprints.map((s) => s.slug)).toContain('new');
    });
});

describe('sprints store silent refresh', () => {
    beforeEach(() => setActivePinia(createPinia()));
    afterEach(() => vi.restoreAllMocks());

    it('refetches a loaded list without flagging loading', async () => {
        mockApi({ index: [listSprint()] });
        const store = useSprintsStore();
        await store.load('p');

        mockApi({ index: [listSprint({ status: 'in_progress' })] });
        const pending = store.load('p', { silent: true });
        expect(store.for('p').loading).toBe(false);
        await pending;

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(store.for('p').sprints[0].status).toBe('in_progress');
    });

    it('keeps the list and shows no error when a silent refresh fails', async () => {
        mockApi({ index: [listSprint()] });
        const store = useSprintsStore();
        await store.load('p');

        global.fetch = vi.fn(async () => ({ ok: false, status: 500, json: async () => ({}) }));
        await store.load('p', { silent: true });

        expect(store.for('p').sprints).toHaveLength(1);
        expect(store.for('p').error).toBe(false);
    });
});
