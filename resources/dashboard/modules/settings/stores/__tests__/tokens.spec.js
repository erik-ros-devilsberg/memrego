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

// Route by URL + method: the /tokens GET answers the list, POST returns a token
// carrying a one-time plaintext, PATCH returns the token with the body applied,
// DELETE 204s. Every write is recorded in `sent`.
function mockApi({ list = [], canCreate = true } = {}) {
    const sent = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        if (method === 'GET') return ok({ data: list, meta: { can_create: canCreate } });
        const body = opts.body ? JSON.parse(opts.body) : null;
        sent.push({ url, method, body });
        if (method === 'DELETE') return ok(null, 204);
        if (method === 'PATCH') return ok({ data: { ...list.find((t) => url.endsWith(`/${t.id}`)), ...body } });
        return ok({ data: { ...token({ id: 99 }), ...body, plain_text_token: '99|secretplaintext' } }, 201);
    });
    return sent;
}

describe('tokens store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads the project\'s tokens once, in create order, with the can_create meta', async () => {
        mockApi({ list: [token({ id: 2, name: 'second' }), token({ id: 1, name: 'first' })], canCreate: true });
        const store = useTokensStore();

        await store.load('kopplr-werkt');
        await store.load('kopplr-werkt');

        expect(store.project).toBe('kopplr-werkt');
        expect(store.items.map((t) => t.name)).toEqual(['first', 'second']);
        expect(store.canCreate).toBe(true);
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

    it('create applies the metadata and returns the plaintext once, never storing it', async () => {
        const sent = mockApi({ list: [token({ id: 1, name: 'existing' })] });
        const store = useTokensStore();
        await store.load('kopplr-werkt');

        const { token: created, plainText } = await store.create({ name: 'brand-new', description: null });

        expect(sent).toEqual([{ url: '/api/projects/kopplr-werkt/tokens', method: 'POST', body: { name: 'brand-new', description: null } }]);
        expect(plainText).toBe('99|secretplaintext');
        expect(store.items.map((t) => t.name)).toEqual(['existing', 'brand-new']);
        expect(created).not.toHaveProperty('plain_text_token');
        expect(store.items.some((t) => 'plain_text_token' in t)).toBe(false);
    });

    it('update sends the setting and applies the returned token', async () => {
        const sent = mockApi({ list: [token({ id: 1 })] });
        const store = useTokensStore();
        await store.load('kopplr-werkt');

        await store.update(1, { human_sends_to_review: false });

        expect(sent).toEqual([{ url: '/api/projects/kopplr-werkt/tokens/1', method: 'PATCH', body: { human_sends_to_review: false } }]);
        expect(store.find(1).human_sends_to_review).toBe(false);
    });

    it('revoke deletes and removes the token', async () => {
        const sent = mockApi({ list: [token({ id: 1 })] });
        const store = useTokensStore();
        await store.load('kopplr-werkt');

        await store.revoke(1);

        expect(sent).toEqual([{ url: '/api/projects/kopplr-werkt/tokens/1', method: 'DELETE', body: null }]);
        expect(store.items).toHaveLength(0);
    });

    it('drops a write\'s response for a project that is no longer selected', async () => {
        mockApi({ list: [] });
        const store = useTokensStore();
        await store.load('one');

        const pending = store.create({ name: 'late', description: null });
        store.$reset();
        store.project = 'two';
        await pending;

        expect(store.items).toHaveLength(0);
    });
});
