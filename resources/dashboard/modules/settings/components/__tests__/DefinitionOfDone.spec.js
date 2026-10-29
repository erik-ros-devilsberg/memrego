import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import DefinitionOfDone from '../DefinitionOfDone.vue';

const project = (overrides = {}) => ({ id: 1, slug: 'kw', definition_of_done: ['Tests pass'], can: {}, ...overrides });

describe('DefinitionOfDone.vue', () => {
    it('keeps what is being typed while the project row changes underneath', async () => {
        const wrapper = mount(DefinitionOfDone, { props: { project: project({ can: { edit_definition_of_done: true } }) } });
        await wrapper.find('input[name="dod-item"]').setValue('Tests pass, typed');

        await wrapper.setProps({ project: project({ can: { edit_definition_of_done: true }, definition_of_done: ['Pushed from elsewhere'] }) });

        expect(wrapper.find('input[name="dod-item"]').element.value).toBe('Tests pass, typed');
    });

    it('reads only for someone who may not edit, following the project row', async () => {
        const wrapper = mount(DefinitionOfDone, { props: { project: project() } });

        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.text()).toContain('Tests pass');

        await wrapper.setProps({ project: project({ definition_of_done: ['Docs updated'] }) });
        expect(wrapper.text()).toContain('Docs updated');
        expect(wrapper.text()).not.toContain('Tests pass');
    });

    it('lets a developer edit it without the other settings', () => {
        const wrapper = mount(DefinitionOfDone, {
            props: { project: project({ can: { update: false, edit_definition_of_done: true } }) },
        });

        expect(wrapper.find('form').exists()).toBe(true);
    });

    it('reads only for a product owner role without the edit flag', () => {
        const wrapper = mount(DefinitionOfDone, { props: { project: project({ can: { update: true } }) } });

        expect(wrapper.find('form').exists()).toBe(false);
    });
});
