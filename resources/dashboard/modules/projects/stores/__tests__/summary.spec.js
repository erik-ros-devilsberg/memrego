import { describe, it, expect, vi, afterEach } from 'vitest';
import { useSummaryStore } from '../summary.js';

const ok = (data) => ({ ok: true, status: 200, json: async () => ({ data }) });

describe('summary store', () => {
    afterEach(() => vi.restoreAllMocks());

    it('loads a project\'s summary once and keeps it', async () => {
        global.fetch = vi.fn(async () => ok({ backlog: 3 }));
        const store = useSummaryStore();

        await store.load('kw');
        await store.load('kw');

        expect(global.fetch).toHaveBeenCalledTimes(1);
        expect(global.fetch).toHaveBeenCalledWith('/api/projects/kw/summary', expect.anything());
        expect(store.for('kw').data).toEqual({ backlog: 3 });
        expect(store.for('kw').loaded).toBe(true);
    });

    it('keeps each project apart and refetches only when forced', async () => {
        global.fetch = vi.fn(async (url) => ok({ backlog: url.includes('/kw/') ? 1 : 2 }));
        const store = useSummaryStore();

        await store.load('kw');
        await store.load('other');
        await store.load('kw', { force: true });

        expect(global.fetch).toHaveBeenCalledTimes(3);
        expect(store.for('other').data).toEqual({ backlog: 2 });
    });

    it('flags an error and keeps nothing when the summary cannot load', async () => {
        global.fetch = vi.fn(async () => ({ ok: false, status: 500, json: async () => ({}) }));
        const store = useSummaryStore();

        await store.load('kw');

        expect(store.for('kw').error).toBe(true);
        expect(store.for('kw').loaded).toBe(false);
    });
});
