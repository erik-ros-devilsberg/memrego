import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useRoadmapsStore } from '../roadmaps.js';

function milestone(overrides = {}) {
    return {
        id: 11, roadmap_id: 1, position: 1, title: 'Beta', description: null, target_date: null, comment_count: 0,
        updated_at: '2026-10-01T10:00:00.000000Z', ...overrides,
    };
}

function roadmap(overrides = {}) {
    return {
        id: 1, name: 'Plan A', description: null, chosen: false, comment_count: 0, created_by_name: 'Ann',
        milestones: [], updated_at: '2026-10-01T10:00:00.000000Z', can: { update: true, delete: true, choose: true }, ...overrides,
    };
}

const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });

// The /roadmaps GET answers the list, a GET of one roadmap answers `one(id)`,
// and every write answers `write({ url, method, body })`.
function mockApi({ index = [], meta = { can_create: true }, one, write } = {}) {
    const sent = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        if (method === 'GET' && url.endsWith('/roadmaps')) return ok({ data: index, meta });
        if (method === 'GET') return ok(one(Number(url.split('/').pop())));
        const body = typeof opts.body === 'string' ? JSON.parse(opts.body) : opts.body ?? null;
        sent.push({ url, method, body });
        const answer = write({ url, method, body });
        return answer === null ? ok(null, 204) : ok(answer);
    });
    return sent;
}

describe('roadmaps store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads the project\'s roadmaps once, the chosen one first, with the can meta', async () => {
        mockApi({ index: [roadmap({ id: 1 }), roadmap({ id: 2, name: 'Plan B', chosen: true })] });
        const store = useRoadmapsStore();

        await store.load('p');
        await store.load('p');

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects/p/roadmaps');
        expect(store.items.map((r) => r.name)).toEqual(['Plan B', 'Plan A']);
        expect(store.chosen.name).toBe('Plan B');
        expect(store.canCreate).toBe(true);
    });

    it('replaces the rows and the page state when another project is selected', async () => {
        mockApi({ index: [roadmap()] });
        const store = useRoadmapsStore();
        await store.load('p');
        store.open(1);

        mockApi({ index: [] });
        await store.load('q');

        expect(store.items).toEqual([]);
        expect(store.openId).toBe(null);
    });

    it('finds a milestone with its roadmap', async () => {
        mockApi({ index: [roadmap({ milestones: [milestone()] })] });
        const store = useRoadmapsStore();
        await store.load('p');

        expect(store.findMilestone(11).title).toBe('Beta');
        expect(store.findMilestone(99)).toBe(null);
    });

    it('applies a created roadmap and removes a deleted one', async () => {
        const sent = mockApi({ write: ({ method }) => (method === 'POST' ? { data: roadmap({ id: 3, name: 'Plan C' }) } : null) });
        const store = useRoadmapsStore();
        await store.load('p');

        await store.create({ name: 'Plan C' });
        expect(store.find(3).name).toBe('Plan C');

        await store.destroy(3);
        expect(store.find(3)).toBe(null);
        expect(sent.map((s) => `${s.method} ${s.url}`)).toEqual(['POST /api/projects/p/roadmaps', 'DELETE /api/projects/p/roadmaps/3']);
    });

    it('choosing applies the chosen roadmap and the one it unmarked', async () => {
        mockApi({
            index: [roadmap({ id: 1, chosen: true }), roadmap({ id: 2 })],
            write: () => ({ data: roadmap({ id: 2, chosen: true, updated_at: '2026-10-02T10:00:00.000000Z' }), roadmaps: [roadmap({ id: 1, chosen: false, updated_at: '2026-10-02T10:00:00.000000Z' })] }),
        });
        const store = useRoadmapsStore();
        await store.load('p');

        await store.choose(2);

        expect(store.chosen.id).toBe(2);
        expect(store.find(1).chosen).toBe(false);
    });

    it('a milestone write applies the roadmap it answers', async () => {
        const sent = mockApi({
            index: [roadmap()],
            write: () => ({ data: milestone(), roadmap: roadmap({ milestones: [milestone()] }) }),
        });
        const store = useRoadmapsStore();
        await store.load('p');

        await store.addMilestone(1, { title: 'Beta' });
        await store.updateMilestone(11, { title: 'Beta' });

        expect(store.find(1).milestones.map((m) => m.title)).toEqual(['Beta']);
        expect(sent.map((s) => `${s.method} ${s.url}`)).toEqual([
            'POST /api/projects/p/roadmaps/1/milestones',
            'PATCH /api/projects/p/milestones/11',
        ]);
    });

    it('moves a milestone by sending the whole new order', async () => {
        const a = milestone({ id: 11, position: 1 });
        const b = milestone({ id: 12, position: 2 });
        const sent = mockApi({ index: [roadmap({ milestones: [a, b] })], write: () => ({ roadmap: roadmap({ milestones: [b, a] }) }) });
        const store = useRoadmapsStore();
        await store.load('p');

        await store.moveMilestone(12, -1);

        expect(sent[0]).toEqual({ url: '/api/projects/p/roadmaps/1/milestones/order', method: 'PUT', body: { ids: [12, 11] } });
        expect(store.find(1).milestones.map((m) => m.id)).toEqual([12, 11]);
    });

    it('never lets an older version overwrite a newer one', () => {
        const store = useRoadmapsStore();
        store.apply(roadmap({ name: 'New', updated_at: '2026-10-02T10:00:00.000000Z' }));
        store.apply(roadmap({ name: 'Old' }));

        expect(store.find(1).name).toBe('New');
    });

    describe('take (live)', () => {
        it('fetches a changed roadmap unless that version is held, and drops a deleted one', async () => {
            mockApi({ index: [roadmap()], one: (id) => ({ data: roadmap({ id, name: 'Fetched', updated_at: '2026-10-02T10:00:00.000000Z' }) }) });
            const store = useRoadmapsStore();
            await store.load('p');

            await store.take('p', { type: 'roadmap', id: 1, updated_at: '2026-10-01T10:00:00.000000Z' });
            expect(global.fetch).toHaveBeenCalledTimes(1);

            await store.take('p', { type: 'roadmap', id: 1, updated_at: '2026-10-02T10:00:00.000000Z' });
            expect(store.find(1).name).toBe('Fetched');

            await store.take('p', { type: 'roadmap', id: 1, deleted: true });
            expect(store.find(1)).toBe(null);
        });

        it('fetches the roadmap of a changed milestone unless that version is held', async () => {
            mockApi({
                index: [roadmap({ milestones: [milestone()] })],
                one: (id) => ({ data: roadmap({ id, milestones: [milestone({ title: 'Public beta', updated_at: '2026-10-02T10:00:00.000000Z' })] }) }),
            });
            const store = useRoadmapsStore();
            await store.load('p');

            await store.take('p', { type: 'milestone', id: 11, roadmap: 1, updated_at: '2026-10-01T10:00:00.000000Z' });
            expect(global.fetch).toHaveBeenCalledTimes(1);

            await store.take('p', { type: 'milestone', id: 11, roadmap: 1, updated_at: '2026-10-02T10:00:00.000000Z' });
            expect(global.fetch.mock.calls[1][0]).toBe('/api/projects/p/roadmaps/1');
            expect(store.findMilestone(11).title).toBe('Public beta');
        });

        it('ignores another project\'s changes and other types', async () => {
            mockApi({ index: [roadmap()] });
            const store = useRoadmapsStore();
            await store.load('p');

            await store.take('q', { type: 'roadmap', id: 1, deleted: true });
            await store.take('p', { type: 'story', id: 1, deleted: true });

            expect(store.find(1)).not.toBe(null);
        });
    });
});
