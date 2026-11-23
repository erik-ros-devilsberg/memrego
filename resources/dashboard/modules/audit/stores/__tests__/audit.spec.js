import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { useAuditStore } from '../audit.js';

const EVENT = (id, at) => ({ id, action: 'token.minted', created_at: at, details: {} });

describe('audit store', () => {
    beforeEach(() => setActivePinia(createPinia()));
    afterEach(() => vi.restoreAllMocks());

    it('loads the events, newest first, fresh each time', async () => {
        global.fetch = vi.fn(async () => ({
            ok: true, status: 200,
            json: async () => ({ data: [EVENT(1, '2026-11-20T10:00:00Z'), EVENT(2, '2026-11-23T10:00:00Z')] }),
        }));
        const store = useAuditStore();

        await store.load();

        expect(global.fetch.mock.calls[0][0]).toBe('/api/audit-events');
        expect(store.items.map((e) => e.id)).toEqual([2, 1]);
        expect(store.loaded).toBe(true);
    });

    it('says so when it cannot load', async () => {
        global.fetch = vi.fn(async () => ({ ok: false, status: 403, json: async () => ({}) }));
        const store = useAuditStore();

        await store.load();

        expect(store.error).toBe(true);
        expect(store.loaded).toBe(false);
    });
});
