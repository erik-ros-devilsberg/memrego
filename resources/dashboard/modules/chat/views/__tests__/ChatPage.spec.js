import { describe, it, expect, beforeEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { setActivePinia, createPinia } from 'pinia';
import ChatPage from '../ChatPage.vue';
import { useChatStore } from '../../stores/chat.js';
import { useAuthStore } from '../../../auth/stores/auth.js';

const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });
const message = (overrides = {}) => ({ id: 1, sender: 'human', author: { id: 1, name: 'Me' }, agent: null, body: 'Hi', created_at: '2026-11-27T10:00:00.000000Z', ...overrides });

function mockApi({ messages = [], post = null } = {}) {
    const calls = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        const body = opts.body ? JSON.parse(opts.body) : null;
        calls.push({ url, method, body });
        if (method === 'POST') return post ?? ok({ data: message({ id: 99, body: body.body }) }, 201);
        if (url.endsWith('/unread')) return ok({ data: { unread: 0 } });
        return ok({ data: messages });
    });
    return calls;
}

async function mountPage(options) {
    const calls = mockApi(options);
    useAuthStore().user = { id: 1, name: 'Me' };
    await useChatStore().load('p');
    const wrapper = mount(ChatPage, { props: { slug: 'p' }, attachTo: document.body });
    await flushPromises();
    return { wrapper, calls };
}

describe('ChatPage.vue', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });

    it('shows the one project chat oldest first, each message with its sender', async () => {
        const { wrapper } = await mountPage({ messages: [
            message({ id: 1, body: 'Start with story 3' }),
            message({ id: 2, sender: 'agent', agent: 'builder', author: { id: 2, name: 'Ada' }, body: 'Work package 1 done' }),
            message({ id: 3, author: { id: 3, name: 'Erik' }, body: 'Thanks' }),
        ] });

        const lines = wrapper.findAll('[data-chat-message]');
        expect(lines.map((l) => l.get('.row__meta').text().split(' · ')[0])).toEqual(['You', 'builder for Ada', 'Erik']);
        expect(lines.map((l) => l.get('.prose').text())).toEqual(['Start with story 3', 'Work package 1 done', 'Thanks']);
        // One chat: no agent picker.
        expect(wrapper.find('[data-chat-agents]').exists()).toBe(false);
    });

    it('lists nothing when nobody has written yet', async () => {
        const { wrapper } = await mountPage();

        expect(wrapper.find('[data-chat-message]').exists()).toBe(false);
    });

    it('sends a message and clears the box', async () => {
        const { wrapper, calls } = await mountPage();

        await wrapper.get('[data-chat-input]').setValue('Story 3 first');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(calls.at(-1)).toEqual({ url: '/api/projects/p/chat', method: 'POST', body: { body: 'Story 3 first' } });
        expect(wrapper.get('[data-chat-input]').element.value).toBe('');
        expect(wrapper.findAll('[data-chat-message]').map((l) => l.get('.prose').text())).toEqual(['Story 3 first']);
    });

    it('shows why a message was refused', async () => {
        const { wrapper } = await mountPage({ post: { ok: false, status: 422, json: async () => ({ message: 'x', errors: { body: ['The body is too long.'] } }) } });

        await wrapper.get('[data-chat-input]').setValue('x');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('.field__error').text()).toBe('The body is too long.');
    });
});
