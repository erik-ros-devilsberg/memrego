import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useCommentsStore } from '../comments.js';
import { useStoriesStore } from '../../../stories/stores/stories.js';
import { useSubmissionsStore } from '../../../requests/stores/submissions.js';
import { useRoadmapsStore } from '../../../roadmaps/stores/roadmaps.js';

function comment(overrides = {}) {
    return { id: 1, body: 'A thought', author: { id: 7, name: 'Ada' }, edited: false, can: { update: true, delete: true }, ...overrides };
}

function story(overrides = {}) {
    return { id: 4, slug: '01-first', title: 'First', comment_count: 0, updated_at: '2026-10-01T10:00:00.000000Z', ...overrides };
}

const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });

// GET answers the list; POST and PATCH answer the comment with the story;
// DELETE answers the story. Every write is recorded in `sent`.
function mockApi({ list = [], count = 1 } = {}) {
    const sent = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        if (method === 'GET') return ok({ data: list });
        const body = opts.body ? JSON.parse(opts.body) : null;
        sent.push({ url, method, body });
        const touched = story({ comment_count: count, updated_at: '2026-10-02T10:00:00.000000Z' });
        if (method === 'DELETE') return ok({ story: touched });
        const id = method === 'POST' ? 99 : Number(url.split('/').pop());
        return ok({ data: comment({ id, ...body, edited: method === 'PATCH' }), story: touched }, method === 'POST' ? 201 : 200);
    });
    return sent;
}

const base = '/api/projects/p/stories/01-first/comments';

describe('comments store', () => {
    let stories;

    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
        stories = useStoriesStore();
        stories.project = 'p';
        stories.apply(story());
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads the open story\'s comments once, newest first', async () => {
        mockApi({ list: [comment({ id: 2 }), comment({ id: 1 })] });
        const store = useCommentsStore();

        await store.load('p', 'story', '01-first');
        await store.load('p', 'story', '01-first');

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch.mock.calls[0][0]).toBe(base);
        expect(store.items.map((c) => c.id)).toEqual([2, 1]);
        expect(store.loaded).toBe(true);
    });

    it('replaces the comments when another story is opened, and drops a late load', async () => {
        let releaseSlow;
        global.fetch = vi.fn(async (url) => {
            if (url.includes('/01-first/')) {
                await new Promise((resolve) => { releaseSlow = resolve; });
                return ok({ data: [comment({ id: 1 })] });
            }
            return ok({ data: [comment({ id: 5 })] });
        });
        const store = useCommentsStore();

        const slow = store.load('p', 'story', '01-first');
        await store.load('p', 'story', '02-second');
        releaseSlow();
        await slow;

        expect(store.key).toBe('02-second');
        expect(store.items.map((c) => c.id)).toEqual([5]);
    });

    it('a reload fetches again and keeps the comments on failure', async () => {
        mockApi({ list: [comment({ id: 1 })] });
        const store = useCommentsStore();
        await store.load('p', 'story', '01-first');

        mockApi({ list: [comment({ id: 2 }), comment({ id: 1 })] });
        await store.load('p', 'story', '01-first', { reload: true });
        expect(store.items.map((c) => c.id)).toEqual([2, 1]);

        global.fetch = vi.fn(async () => ({ ok: false, status: 500, json: async () => ({}) }));
        await store.load('p', 'story', '01-first', { reload: true });
        expect(store.items.map((c) => c.id)).toEqual([2, 1]);
        expect(store.error).toBe(false);
    });

    it('sets error on a failed first load', async () => {
        global.fetch = vi.fn(async () => ({ ok: false, status: 500, json: async () => ({}) }));
        const store = useCommentsStore();

        await store.load('p', 'story', '01-first');

        expect(store.error).toBe(true);
    });

    it('add, edit and remove send their call and apply the comment and the story they return', async () => {
        mockApi({ list: [comment({ id: 3, body: 'Old' })] });
        const store = useCommentsStore();
        await store.load('p', 'story', '01-first');
        const sent = mockApi({ count: 2 });

        await store.add('Hello');
        expect(store.items.map((c) => c.id)).toEqual([99, 3]);
        expect(stories.find(4).comment_count).toBe(2);

        await store.edit(3, 'New');
        expect(store.items.find((c) => c.id === 3)).toMatchObject({ body: 'New', edited: true });

        await store.remove(99);
        expect(store.items.map((c) => c.id)).toEqual([3]);

        expect(sent.map((s) => [s.method, s.url, s.body])).toEqual([
            ['POST', base, { body: 'Hello' }],
            ['PATCH', `${base}/3`, { body: 'New' }],
            ['DELETE', `${base}/99`, null],
        ]);
    });

    it('write failures throw and keep the comments', async () => {
        mockApi({ list: [comment({ id: 3 })] });
        const store = useCommentsStore();
        await store.load('p', 'story', '01-first');
        global.fetch = vi.fn(async (url) => (url.includes('/sanctum/')
            ? ok(null, 204)
            : { ok: false, status: 422, json: async () => ({ message: 'Too long', errors: { body: ['Too long'] } }) }));

        await expect(store.add('x')).rejects.toBeTruthy();
        await expect(store.remove(3)).rejects.toBeTruthy();
        expect(store.items.map((c) => c.id)).toEqual([3]);
        expect(stories.find(4).comment_count).toBe(0);
    });
});

describe('comments store on a request', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads a request\'s thread and applies the request a write returns', async () => {
        const requests = useSubmissionsStore();
        requests.project = 'p';
        requests.apply({ id: 24, title: 'Render markdown', comment_count: 0, updated_at: '2026-10-01T10:00:00.000000Z' });
        const sent = [];
        global.fetch = vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
            if (method === 'GET') return ok({ data: [] });
            sent.push({ url, method });
            return ok({
                data: comment({ id: 5 }),
                request: { id: 24, title: 'Render markdown', comment_count: 1, updated_at: '2026-10-02T10:00:00.000000Z' },
            }, 201);
        });
        const store = useCommentsStore();

        await store.load('p', 'request', 24);
        await store.add('Hi');

        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects/p/submissions/24/comments');
        expect(sent).toEqual([{ url: '/api/projects/p/submissions/24/comments', method: 'POST' }]);
        expect(requests.find(24).comment_count).toBe(1);
        expect(store.version).toBe('2026-10-02T10:00:00.000000Z');
        expect(store.items.map((c) => c.id)).toEqual([5]);
    });

    it('loads a roadmap\'s or a milestone\'s thread and applies the roadmap a write returns', async () => {
        const roadmaps = useRoadmapsStore();
        roadmaps.project = 'p';
        const milestone = (overrides) => ({ id: 9, title: 'Beta', comment_count: 0, updated_at: '2026-10-01T10:00:00.000000Z', ...overrides });
        roadmaps.apply({ id: 3, name: 'Plan A', comment_count: 0, milestones: [milestone()], updated_at: '2026-10-01T10:00:00.000000Z' });
        const sent = [];
        global.fetch = vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
            if (method === 'GET') return ok({ data: [] });
            sent.push({ url, method });
            const onRoadmap = url.includes('/roadmaps/');
            return ok({
                data: comment({ id: 5 }),
                roadmap: {
                    id: 3, name: 'Plan A', comment_count: onRoadmap ? 1 : 0,
                    milestones: [milestone(onRoadmap ? {} : { comment_count: 1, updated_at: '2026-10-03T10:00:00.000000Z' })],
                    // A milestone comment touches the milestone, not its roadmap.
                    updated_at: '2026-10-02T10:00:00.000000Z',
                },
            }, 201);
        });
        const store = useCommentsStore();

        await store.load('p', 'roadmap', 3);
        await store.add('Hi');
        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects/p/roadmaps/3/comments');
        expect(roadmaps.find(3).comment_count).toBe(1);
        expect(store.version).toBe('2026-10-02T10:00:00.000000Z');

        await store.load('p', 'milestone', 9);
        await store.add('Hi');
        expect(sent.at(-1)).toEqual({ url: '/api/projects/p/milestones/9/comments', method: 'POST' });
        expect(roadmaps.findMilestone(9).comment_count).toBe(1);
        // The thread's owner is the milestone: its version is the milestone's.
        expect(store.version).toBe('2026-10-03T10:00:00.000000Z');
    });
});
