import { describe, it, expect, afterEach, vi } from 'vitest';
import { mount, RouterLinkStub } from '@vue/test-utils';
import StorySummary from '../StorySummary.vue';

function story(overrides = {}) {
    return {
        id: 1,
        slug: '01-first',
        title: 'First story',
        description: 'Why we want this.',
        status: 'backlog',
        can: { update: true, delete: true },
        ...overrides,
    };
}

const editStub = { name: 'StoryEditDialog', props: ['slug', 'story'], emits: ['close', 'saved'], template: '<div class="edit-stub" />' };

function mountSummary(props = {}) {
    return mount(StorySummary, {
        props: { slug: 'kw', story: story(), ...props },
        global: { stubs: { RouterLink: RouterLinkStub, StoryEditDialog: editStub } },
    });
}

describe('StorySummary.vue', () => {
    afterEach(() => vi.restoreAllMocks());

    it('shows the description, without repeating the row title', () => {
        const wrapper = mountSummary();

        expect(wrapper.text()).toContain('Why we want this.');
        expect(wrapper.text()).not.toContain('First story');
    });

    it('says when there is no description yet', () => {
        expect(mountSummary({ story: story({ description: null }) }).text()).toContain('No description yet.');
    });

    it('offers Open story, leading to the story page', () => {
        const link = mountSummary().findAllComponents(RouterLinkStub).find((l) => l.text() === 'Open story');

        expect(link.props('to')).toBe('/projects/kw/stories/01-first');
    });

    it('offers Edit only to someone who may edit, opening the edit dialog', async () => {
        const wrapper = mountSummary();
        await wrapper.findAll('button').find((b) => b.text() === 'Edit').trigger('click');
        expect(wrapper.find('.edit-stub').exists()).toBe(true);

        const readOnly = mountSummary({ story: story({ can: { update: false } }) });
        expect(readOnly.findAll('button').some((b) => b.text() === 'Edit')).toBe(false);
    });
});
