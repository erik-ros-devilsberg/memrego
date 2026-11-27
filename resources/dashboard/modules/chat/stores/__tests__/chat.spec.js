import { describe, it, expect, beforeEach, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import { setActivePinia, createPinia } from 'pinia';
import { useChatStore } from '../chat.js';

const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });
const message = (overrides = {}) => ({ id: 1, sender: 'human', author: { id: 1, name: 'Ada' }, agent: null, body: 'Hi', created_at: '2026-11-27T10:00:00.000000Z', ...overrides });

// The chat answers `messages`, the unread count `unread`; every call is recorded.
function mockApi({ messages = [], unread = 0 } = {}) {
    const calls = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        calls.push({ url, method, body: opts.body ? JSON.parse(opts.body) : null });
        if (method === 'POST') return ok({ data: message({ id: 99, body: JSON.parse(opts.body).body }) }, 201);
        if (url.endsWith('/chat/unread')) return ok({ data: { unread } });
        return ok({ data: messages });
    });
    return calls;
}

describe('the chat store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });

    it('loads how many messages are new to the viewer, for the header', async () => {
        const calls = mockApi({ unread: 3 });
        const store = useChatStore();

        await store.load('p');

        expect(calls.map((c) => c.url)).toEqual(['/api/projects/p/chat/unread']);
        expect(store.unread).toBe(3);
        expect(store.loaded).toBe(true);
    });

    it('opening reads the whole chat oldest first, and nothing is new any more', async () => {
        mockApi({ unread: 2, messages: [message({ id: 2, body: 'Second' }), message({ id: 1, body: 'First' })] });
        const store = useChatStore();
        await store.load('p');

        await store.open();

        expect(store.timeline.map((m) => m.body)).toEqual(['First', 'Second']);
        expect(store.unread).toBe(0);
    });

    it('sends a message into the open chat', async () => {
        const calls = mockApi();
        const store = useChatStore();
        await store.load('p');
        await store.open();

        await store.send('Story 3 first');

        expect(calls.at(-1)).toEqual({ url: '/api/projects/p/chat', method: 'POST', body: { body: 'Story 3 first' } });
        expect(store.timeline.map((m) => m.body)).toEqual(['Story 3 first']);
    });

    it('takes a pushed change: the open chat reads again, a closed one recounts', async () => {
        const calls = mockApi({ unread: 1 });
        const store = useChatStore();
        await store.load('p');

        await store.take({ project: 'elsewhere' });
        expect(calls).toHaveLength(1);

        await store.take({ project: 'p' });
        expect(calls.at(-1).url).toBe('/api/projects/p/chat/unread');

        await store.open();
        calls.length = 0;
        await store.take({ resync: true });
        await flushPromises();
        expect(calls.map((c) => c.url)).toEqual(['/api/projects/p/chat']);
    });

    it('another project starts afresh', async () => {
        mockApi({ unread: 2, messages: [message()] });
        const store = useChatStore();
        await store.load('p');
        await store.open();

        await store.load('q');

        expect(store.project).toBe('q');
        expect(store.timeline).toEqual([]);
    });
});
