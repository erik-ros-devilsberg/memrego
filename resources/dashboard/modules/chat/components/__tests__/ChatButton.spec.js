import { describe, it, expect, beforeEach } from 'vitest';
import { mount, RouterLinkStub } from '@vue/test-utils';
import { setActivePinia, createPinia } from 'pinia';
import ChatButton from '../ChatButton.vue';
import { useChatStore } from '../../stores/chat.js';

function mountButton() {
    return mount(ChatButton, { props: { project: 'p' }, global: { stubs: { RouterLink: RouterLinkStub } } });
}

describe('ChatButton.vue', () => {
    let store;

    beforeEach(() => {
        setActivePinia(createPinia());
        store = useChatStore();
        store.project = 'p';
        store.loaded = true;
    });

    it('opens the project chat, with nothing new', () => {
        const wrapper = mountButton();

        const link = wrapper.getComponent(RouterLinkStub);
        expect(link.props('to')).toBe('/projects/p/chat');
        expect(link.attributes('aria-label')).toBe('Project chat');
        expect(wrapper.find('.badge--count').exists()).toBe(false);
    });

    it('counts the messages new to the viewer', () => {
        store.unread = 4;

        const wrapper = mountButton();

        expect(wrapper.get('.badge--count').text()).toBe('4');
        expect(wrapper.getComponent(RouterLinkStub).attributes('aria-label')).toBe('Project chat, 4 unread');
    });

    it('shows no count held for another project', () => {
        store.project = 'q';
        store.unread = 4;

        expect(mountButton().find('.badge--count').exists()).toBe(false);
    });
});
