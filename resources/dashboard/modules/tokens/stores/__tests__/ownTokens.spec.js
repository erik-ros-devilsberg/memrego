import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useTokensStore } from '../../../settings/stores/tokens.js';
import { useOwnTokensStore } from '../ownTokens.js';

const alpha = { slug: 'alpha', name: 'Alpha', human_sends_to_review: true };
const beta = { slug: 'beta', name: 'Beta', human_sends_to_review: true };
const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });

// The list on GET; a write echoes its body in the project's row, a DELETE 204s.
function mockApi(list) {
    const sent = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        if (method === 'GET') return ok({ data: list });
        const body = opts.body ? JSON.parse(opts.body) : null;
        sent.push([method, url, body]);
        if (method === 'DELETE') return ok(null, 204);
        if (url.startsWith('/api/tokens/')) return ok({ data: { ...list[0], ...body } });
        return ok({ data: { id: 1, name: 'Laptop', human_sends_to_review: body?.human_sends_to_review ?? true } });
    });
    return sent;
}

describe('own tokens store', () => {
    let store;
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
        store = useOwnTokensStore();
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads the tokens in create order, again on every visit', async () => {
        mockApi([{ id: 2, name: 'b', projects: [] }, { id: 1, name: 'a', projects: [] }]);

        await store.load();
        await store.load();

        expect(store.items.map((t) => t.name)).toEqual(['a', 'b']);
        expect(global.fetch).toHaveBeenCalledTimes(2);
    });

    it('links a project, in name order, and takes it off again', async () => {
        const sent = mockApi([{ id: 1, name: 'Laptop', projects: [beta] }]);
        await store.load();

        await store.link(1, { slug: 'alpha', name: 'Alpha' });
        expect(store.find(1).projects).toEqual([alpha, beta]);

        await store.unlink(1, 'beta');
        expect(store.find(1).projects).toEqual([alpha]);
        expect(sent).toEqual([
            ['PUT', '/api/projects/alpha/tokens/1', null],
            ['DELETE', '/api/projects/beta/tokens/1', null],
        ]);
    });

    it('changes the review setting on one project only', async () => {
        const sent = mockApi([{ id: 1, name: 'Laptop', projects: [alpha, beta] }]);
        await store.load();

        await store.setHumanSendsToReview(1, 'beta', false);

        expect(sent).toEqual([['PATCH', '/api/projects/beta/tokens/1', { human_sends_to_review: false }]]);
        expect(store.find(1).projects.map((p) => p.human_sends_to_review)).toEqual([true, false]);
    });

    it('renames and revokes the token as a whole', async () => {
        const sent = mockApi([{ id: 1, name: 'Laptop', projects: [alpha] }]);
        await store.load();

        await store.rename(1, 'Desktop');
        expect(store.find(1).name).toBe('Desktop');

        await store.revoke(1);
        expect(store.items).toEqual([]);
        expect(sent).toEqual([['PATCH', '/api/tokens/1', { name: 'Desktop' }], ['DELETE', '/api/tokens/1', null]]);
    });

    it('has the project tab load again after a write', async () => {
        mockApi([{ id: 1, name: 'Laptop', projects: [alpha] }]);
        await store.load();
        const projectTokens = useTokensStore();
        await projectTokens.load('alpha');

        await store.unlink(1, 'alpha');

        expect(projectTokens.project).toBeNull();
    });
});
