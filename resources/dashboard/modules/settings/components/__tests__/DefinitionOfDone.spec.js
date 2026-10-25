import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import DefinitionOfDone from '../DefinitionOfDone.vue';

const project = (overrides = {}) => ({ id: 1, slug: 'kw', definition_of_done: ['Tests pass'], can: {}, ...overrides });

describe('DefinitionOfDone.vue', () => {
    it('reads only for someone who may not edit, following the project row', async () => {
        const wrapper = mount(DefinitionOfDone, { props: { project: project() } });

        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.text()).toContain('Tests pass');

        await wrapper.setProps({ project: project({ definition_of_done: ['Docs updated'] }) });
        expect(wrapper.text()).toContain('Docs updated');
        expect(wrapper.text()).not.toContain('Tests pass');
    });
});
