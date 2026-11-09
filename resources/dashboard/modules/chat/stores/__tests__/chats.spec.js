import { describe, it, expect, beforeEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useChatsStore } from '../chats.js';

const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });

const message = (overrides = {}) => ({ id: 1, sender: 'agent', body: 'Started', created_at: '2026-11-09T10:00:00.000000Z', read_at: null, ...overrides });

// GET …/chats answers `chats`; GET …/messages answers `messages`; POST answers
// the posted message. Every call is recorded in `calls`.
function mockApi({ chats = [], messages = [] } = {}) {
    const calls = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        const body = opts.body ? JSON.parse(opts.body) : null;
        calls.push({ url, method, body });
        if (method === 'POST') return ok({ data: message({ id: 99, sender: 'human', ...body }) }, 201);
        if (url.endsWith('/messages')) return ok({ data: messages });
        return ok({ data: chats });
    });
    return calls;
}

describe('chats store', () => {
    let store;

    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
        store = useChatsStore();
    });

    it('loads the viewer\'s chats in a project and totals the unread messages', async () => {
        mockApi({ chats: [{ token_id: 3, name: 'builder', unread: 2 }, { token_id: 5, name: 'reviewer', unread: 1 }] });

        await store.load('p');

        expect(store.chats.map((c) => c.name)).toEqual(['builder', 'reviewer']);
        expect(store.unread).toBe(3);
        expect(store.hasAgent).toBe(true);
    });

    it('has no agent without a token for the project', async () => {
        mockApi({ chats: [] });

        await store.load('p');

        expect(store.loaded).toBe(true);
        expect(store.hasAgent).toBe(false);
    });

    it('opens a chat: loads its timeline oldest first and counts it read', async () => {
        const calls = mockApi({
            chats: [{ token_id: 3, name: 'builder', unread: 2 }],
            messages: [message({ id: 1 }), message({ id: 2, sender: 'human', body: 'Go on' })],
        });
        await store.load('p');

        await store.open(3);

        expect(calls.at(-1).url).toBe('/api/projects/p/chats/3/messages');
        expect(store.timeline.map((m) => m.id)).toEqual([1, 2]);
        expect(store.unread).toBe(0);
    });

    it('opens the first chat when none is chosen', async () => {
        mockApi({ chats: [{ token_id: 3, name: 'builder', unread: 0 }, { token_id: 5, name: 'reviewer', unread: 0 }] });
        await store.load('p');

        await store.open();

        expect(store.openId).toBe(3);
    });

    it('sends a reply into the open chat', async () => {
        const calls = mockApi({ chats: [{ token_id: 3, name: 'builder', unread: 0 }] });
        await store.load('p');
        await store.open(3);

        await store.send('Skip the docs');

        expect(calls.at(-1)).toMatchObject({ url: '/api/projects/p/chats/3/messages', method: 'POST', body: { body: 'Skip the docs' } });
        expect(store.timeline.at(-1).body).toBe('Skip the docs');
    });

    it('takes a pushed change: the list again, and the open chat when it is that one', async () => {
        const calls = mockApi({ chats: [{ token_id: 3, name: 'builder', unread: 0 }] });
        await store.load('p');
        await store.open(3);
        calls.length = 0;

        await store.take({ project: 'p', token_id: 3 });

        expect(calls.map((c) => c.url)).toEqual(['/api/projects/p/chats', '/api/projects/p/chats/3/messages']);
    });

    it('ignores a change in another project and reloads everything on a resync', async () => {
        const calls = mockApi({ chats: [{ token_id: 3, name: 'builder', unread: 0 }] });
        await store.load('p');
        calls.length = 0;

        await store.take({ project: 'q', token_id: 9 });
        expect(calls).toEqual([]);

        await store.take({ resync: true });
        expect(calls.map((c) => c.url)).toEqual(['/api/projects/p/chats']);
    });

    it('another project replaces the chats and closes the open one', async () => {
        mockApi({ chats: [{ token_id: 3, name: 'builder', unread: 1 }] });
        await store.load('p');
        await store.open(3);

        mockApi({ chats: [] });
        await store.load('q');

        expect(store.openId).toBeNull();
        expect(store.timeline).toEqual([]);
        expect(store.chats).toEqual([]);
    });
});
