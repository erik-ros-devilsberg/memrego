import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useTokensStore } from '../tokens.js';

function token(overrides = {}) {
    return {
        id: 1,
        name: 'ci-agent',
        description: 'Nightly build.',
        owner: { id: 5, name: 'Ada Dev' },
        created_at: '2026-07-18T00:00:00Z',
        last_used_at: null,
        human_sends_to_review: true,
        can: { revoke: true },
        ...overrides,
    };
}

const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });

// Route by URL + method: the /tokens GET answers the list, PUT returns the linked token,
// DELETE 204s. Every write is recorded in `sent`.
function mockApi({ list = [], canLink = true } = {}) {
    const sent = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        if (method === 'GET') return ok({ data: list, meta: { can_link: canLink } });
        const body = opts.body ? JSON.parse(opts.body) : null;
        sent.push({ url, method, body });
        if (method === 'DELETE') return ok(null, 204);
        if (method === 'PUT') return ok({ data: token({ id: Number(url.split('/').pop()) }) });
        throw new Error(`unexpected ${method} ${url}`);
    });
    return sent;
}

describe('tokens store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads the project\'s tokens once, in create order, with the can_link meta', async () => {
        mockApi({ list: [token({ id: 2, name: 'second' }), token({ id: 1, name: 'first' })], canLink: true });
        const store = useTokensStore();

        await store.load('kopplr-werkt');
        await store.load('kopplr-werkt');

        expect(store.project).toBe('kopplr-werkt');
        expect(store.items.map((t) => t.name)).toEqual(['first', 'second']);
        expect(store.canLink).toBe(true);
        expect(store.loaded).toBe(true);
        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('replaces the tokens when another project is selected', async () => {
        mockApi({ list: [token()] });
        const store = useTokensStore();
        await store.load('one');

        await store.load('two');

        expect(store.project).toBe('two');
        expect(global.fetch).toHaveBeenCalledTimes(2);
        expect(store.items).toHaveLength(1);
    });

    it('sets error on a failed load', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const store = useTokensStore();

        await store.load('kopplr-werkt');

        expect(store.error).toBe(true);
        expect(store.loading).toBe(false);
    });

    it('links a token and applies it', async () => {
        const sent = mockApi({ list: [token({ id: 1 })] });
        const store = useTokensStore();
        await store.load('kopplr-werkt');

        await store.link(7);

        expect(sent).toEqual([{ url: '/api/projects/kopplr-werkt/tokens/7', method: 'PUT', body: null }]);
        expect(store.items.map((t) => t.id)).toEqual([1, 7]);
    });

    it('takes a token off the project, or revokes it as a whole', async () => {
        const sent = mockApi({ list: [token({ id: 1 }), token({ id: 2 })] });
        const store = useTokensStore();
        await store.load('kopplr-werkt');

        await store.unlink(1);
        await store.revoke(2);

        expect(sent).toEqual([
            { url: '/api/projects/kopplr-werkt/tokens/1', method: 'DELETE', body: null },
            { url: '/api/tokens/2', method: 'DELETE', body: null },
        ]);
        expect(store.items).toHaveLength(0);
    });

    it('drops a write\'s response for a project that is no longer selected', async () => {
        mockApi({ list: [] });
        const store = useTokensStore();
        await store.load('one');

        const pending = store.link(7);
        store.$reset();
        store.project = 'two';
        await pending;

        expect(store.items).toHaveLength(0);
    });
});
