import { describe, it, expect, beforeEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { setActivePinia, createPinia } from 'pinia';
import ChatPage from '../ChatPage.vue';
import { useChatsStore } from '../../stores/chats.js';

const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });

const message = (overrides = {}) => ({ id: 1, sender: 'agent', body: 'Started', created_at: '2026-11-09T10:00:00.000000Z', read_at: null, ...overrides });

function mockApi({ chats, messages = {} }) {
    const calls = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        const body = opts.body ? JSON.parse(opts.body) : null;
        calls.push({ url, method, body });
        if (method === 'POST') return ok({ data: message({ id: 99, sender: 'human', ...body }) }, 201);
        const match = url.match(/chats\/(\d+)\/messages$/);
        if (match) return ok({ data: messages[match[1]] ?? [] });
        return ok({ data: chats });
    });
    return calls;
}

async function mountPage(chats, messages) {
    const calls = mockApi({ chats, messages });
    await useChatsStore().load('p');
    const wrapper = mount(ChatPage, { props: { slug: 'p' }, attachTo: document.body });
    await flushPromises();
    return { wrapper, calls };
}

describe('ChatPage.vue', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });

    it('shows the one agent\'s timeline oldest first, with no agent list', async () => {
        const { wrapper } = await mountPage(
            [{ token_id: 3, name: 'builder', unread: 1 }],
            { 3: [message({ id: 1, body: 'Started' }), message({ id: 2, sender: 'human', body: 'Go on' })] },
        );

        const lines = wrapper.findAll('[data-chat-message]');
        expect(lines.map((l) => l.text())).toEqual([
            expect.stringContaining('Started'),
            expect.stringContaining('Go on'),
        ]);
        expect(lines[0].text()).toContain('builder');
        expect(lines[1].text()).toContain('You');
        expect(wrapper.find('[data-chat-agents]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('lists the agents on the left with more than one, and switches chats', async () => {
        const { wrapper, calls } = await mountPage(
            [{ token_id: 3, name: 'builder', unread: 0 }, { token_id: 5, name: 'reviewer', unread: 2 }],
            { 3: [message({ body: 'From builder' })], 5: [message({ body: 'From reviewer' })] },
        );

        const agents = wrapper.findAll('[data-chat-agents] button');
        expect(agents.map((a) => a.text())).toEqual(['builder', 'reviewer2']);
        expect(agents[0].attributes('aria-current')).toBe('true');

        await agents[1].trigger('click');
        await flushPromises();

        expect(calls.at(-1).url).toBe('/api/projects/p/chats/5/messages');
        expect(wrapper.text()).toContain('From reviewer');
        wrapper.unmount();
    });

    it('sends a reply from the input at the bottom and clears it', async () => {
        const { wrapper, calls } = await mountPage([{ token_id: 3, name: 'builder', unread: 0 }], { 3: [] });

        await wrapper.get('[data-chat-input]').setValue('Skip the docs');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(calls.at(-1)).toMatchObject({ method: 'POST', body: { body: 'Skip the docs' } });
        expect(wrapper.get('[data-chat-input]').element.value).toBe('');
        expect(wrapper.text()).toContain('Skip the docs');
        wrapper.unmount();
    });

    it('keeps the text and says so when sending fails', async () => {
        await mountPage([{ token_id: 3, name: 'builder', unread: 0 }], { 3: [] });
        const wrapper = mount(ChatPage, { props: { slug: 'p' } });
        await flushPromises();
        global.fetch = vi.fn(async (url) => (url.includes('csrf') ? ok(null, 204) : { ok: false, status: 500, json: async () => ({}) }));

        await wrapper.get('[data-chat-input]').setValue('Hello');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[data-chat-input]').element.value).toBe('Hello');
        expect(wrapper.get('.field__error').text()).toContain('Could not send');
    });

    it('says there is no agent to chat with without a token', async () => {
        const { wrapper } = await mountPage([], {});

        expect(wrapper.text()).toContain('No agent token on this project');
        expect(wrapper.find('form').exists()).toBe(false);
    });

    it('closes the chat when it leaves', async () => {
        const { wrapper } = await mountPage([{ token_id: 3, name: 'builder', unread: 0 }], { 3: [message()] });

        wrapper.unmount();

        expect(useChatsStore().openId).toBeNull();
    });
});
