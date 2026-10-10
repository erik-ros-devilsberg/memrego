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
        can: { revoke: true },
        ...overrides,
    };
}

// Route by URL + method: /tokens GET answers the list; POST returns a token
// carrying a one-time plaintext; DELETE 204s.
function mockApi({ list = [], canCreate = true, write } = {}) {
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/tokens')) {
            return { ok: true, status: 200, json: async () => ({ data: list, meta: { can_create: canCreate } }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        const body = opts.body ? JSON.parse(opts.body) : null;
        if (write) write({ url, method, body });
        if (method === 'DELETE') {
            return { ok: true, status: 204, json: async () => null };
        }
        return { ok: true, status: 201, json: async () => ({ data: { ...token({ id: 99 }), ...body, plain_text_token: '99|secretplaintext' } }) };
    });
}

describe('tokens store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads a project bucket with tokens and can_create, cached per slug', async () => {
        mockApi({ list: [token()], canCreate: true });
        const store = useTokensStore();

        await store.load('kopplr-werkt');
        await store.load('kopplr-werkt');

        expect(store.for('kopplr-werkt').tokens).toHaveLength(1);
        expect(store.for('kopplr-werkt').canCreate).toBe(true);
        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('keeps buckets independent per project slug', async () => {
        mockApi({ list: [token()] });
        const store = useTokensStore();

        await store.load('one');
        await store.load('two');

        expect(store.for('one')).not.toBe(store.for('two'));
        expect(global.fetch).toHaveBeenCalledTimes(2);
    });

    it('sets error on a failed load', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const store = useTokensStore();

        await store.load('kopplr-werkt');

        expect(store.for('kopplr-werkt').error).toBe(true);
    });

    it('create appends the metadata and returns the plaintext once, never storing it', async () => {
        let sent = null;
        mockApi({ list: [token({ id: 1, name: 'existing' })], write: (w) => { sent = w; } });
        const store = useTokensStore();
        await store.load('kopplr-werkt');

        const { token: created, plainText } = await store.create('kopplr-werkt', { name: 'brand-new', description: null });

        expect(sent.method).toBe('POST');
        expect(plainText).toBe('99|secretplaintext');
        // The new token is appended (create order preserved).
        expect(store.for('kopplr-werkt').tokens.map((t) => t.name)).toEqual(['existing', 'brand-new']);
        // The plaintext is returned but never kept in store state.
        expect(created).not.toHaveProperty('plain_text_token');
        expect(store.for('kopplr-werkt').tokens.some((t) => 'plain_text_token' in t)).toBe(false);
    });

    it('revoke deletes and drops the token from the list', async () => {
        let sent = null;
        mockApi({ list: [token({ id: 1 })], write: (w) => { sent = w; } });
        const store = useTokensStore();
        await store.load('kopplr-werkt');

        await store.revoke('kopplr-werkt', 1);

        expect(sent.method).toBe('DELETE');
        expect(sent.url).toBe('/api/projects/kopplr-werkt/tokens/1');
        expect(store.for('kopplr-werkt').tokens).toHaveLength(0);
    });
});
