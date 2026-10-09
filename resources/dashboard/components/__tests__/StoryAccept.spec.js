import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import StoryAccept from '../StoryAccept.vue';

const story = { slug: '41-login', title: 'Login', status: 'in_sprint' };
const button = (scope, label) => scope.findAll('button').find((b) => b.text() === label);

function mountAccept(respond, props = {}) {
    global.fetch = vi.fn(async () => respond());
    return mount(StoryAccept, { props: { slug: 'kw', story, definitionOfDone: ['Tests pass'], ...props }, attachTo: document.body });
}

describe('StoryAccept.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    it('accepts through the Definition of Done check and reports the accepted story', async () => {
        const wrapper = mountAccept(() => ({ ok: true, status: 200, json: async () => ({ data: { ...story, status: 'done' } }) }));

        const accept = button(wrapper, 'Accept');
        expect(accept.classes()).toContain('btn--primary');
        await accept.trigger('click');
        const dialog = wrapper.find('[role="dialog"]');
        expect(dialog.text()).toContain('Tests pass');
        expect(global.fetch).not.toHaveBeenCalled();

        await dialog.find('input[type="checkbox"]').setValue(true);
        await button(dialog, 'Accept').trigger('click');
        await flushPromises();

        expect(global.fetch.mock.calls.at(-1)[0]).toBe('/api/projects/kw/stories/41-login/accept');
        expect(wrapper.emitted('accepted')[0][0]).toMatchObject({ slug: '41-login', status: 'done' });
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });

    it('keeps the dialog open with the refusal when accepting fails', async () => {
        const wrapper = mountAccept(() => ({ ok: false, status: 403, json: async () => ({ message: 'no' }) }), { definitionOfDone: [] });

        await button(wrapper, 'Accept').trigger('click');
        await button(wrapper.find('[role="dialog"]'), 'Accept').trigger('click');
        await flushPromises();

        expect(wrapper.find('[role="dialog"] [role="alert"]').text()).toBe('Could not accept the story. Please try again.');
        expect(wrapper.emitted('accepted')).toBeUndefined();
    });
});
