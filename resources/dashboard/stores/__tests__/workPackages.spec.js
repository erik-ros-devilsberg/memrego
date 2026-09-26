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
});
