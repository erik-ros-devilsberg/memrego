import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import ModuleTags from '../ModuleTags.vue';

function mockApi(respond) {
    const writes = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        const body = opts.body ? JSON.parse(opts.body) : null;
        writes.push({ method: opts.method, url, body });
        return respond(body);
    });
    return writes;
}

const project = (overrides = {}) => ({ id: 1, slug: 'kw', name: 'KW', module_tags: ['api'], can: { update: true }, ...overrides });
const button = (scope, label) => scope.findAll('button').find((b) => b.text() === label);

describe('ModuleTags.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('saves the list, trimmed, without empty or repeated tags', async () => {
        const writes = mockApi((body) => ({ ok: true, status: 200, json: async () => ({ data: project({ module_tags: body.items }) }) }));
        const wrapper = mount(ModuleTags, { props: { project: project() } });

        await button(wrapper, 'Add tag').trigger('click');
        await wrapper.findAll('input[name="module-tag"]')[1].setValue(' sprints ');
        await button(wrapper, 'Add tag').trigger('click');
        await button(wrapper, 'Add tag').trigger('click');
        await wrapper.findAll('input[name="module-tag"]')[3].setValue('api');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes).toEqual([{ method: 'PUT', url: '/api/projects/kw/module-tags', body: { items: ['api', 'sprints'] } }]);
        expect(wrapper.text()).toContain('Saved.');
    });

    it('reads only for someone who may not edit the project, following the project row', async () => {
        const wrapper = mount(ModuleTags, { props: { project: project({ can: {} }) } });

        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.text()).toContain('api');

        await wrapper.setProps({ project: project({ can: {}, module_tags: ['ui'] }) });
        expect(wrapper.text()).toContain('ui');
        expect(wrapper.text()).not.toContain('api');
    });
});
