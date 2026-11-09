import { describe, it, expect, beforeEach } from 'vitest';
import { mount, RouterLinkStub } from '@vue/test-utils';
import { setActivePinia, createPinia } from 'pinia';
import ChatButton from '../ChatButton.vue';
import { useChatsStore } from '../../stores/chats.js';

function mountButton() {
    return mount(ChatButton, { props: { project: 'p' }, global: { stubs: { RouterLink: RouterLinkStub } } });
}

describe('ChatButton.vue', () => {
    let store;

    beforeEach(() => {
        setActivePinia(createPinia());
        store = useChatsStore();
        store.project = 'p';
        store.loaded = true;
    });

    it('is disabled without an agent token on the project', () => {
        store.chats = [];

        const wrapper = mountButton();

        const button = wrapper.get('button');
        expect(button.attributes('disabled')).toBeDefined();
        expect(button.attributes('title')).toBe('No agent token on this project');
        expect(wrapper.findComponent(RouterLinkStub).exists()).toBe(false);
    });

    it('links to the project\'s chat page with an agent', () => {
        store.chats = [{ token_id: 3, name: 'builder', unread: 0 }];

        const wrapper = mountButton();

        expect(wrapper.getComponent(RouterLinkStub).props('to')).toBe('/projects/p/chat');
        expect(wrapper.find('.badge--count').exists()).toBe(false);
    });

    it('shows the unread messages as a pill', () => {
        store.chats = [{ token_id: 3, name: 'builder', unread: 2 }, { token_id: 5, name: 'reviewer', unread: 1 }];

        const wrapper = mountButton();

        expect(wrapper.get('.badge--count').text()).toBe('3');
        expect(wrapper.getComponent(RouterLinkStub).attributes('aria-label')).toBe('Chat with your agents, 3 unread');
    });

    it('stays disabled while the chats of another project are held', () => {
        store.project = 'q';
        store.chats = [{ token_id: 3, name: 'builder', unread: 4 }];

        const wrapper = mountButton();

        expect(wrapper.get('button').attributes('disabled')).toBeDefined();
        expect(wrapper.find('.badge--count').exists()).toBe(false);
    });
});
