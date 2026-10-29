import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import ListEditor from '../ListEditor.vue';

const editor = (items) => mount(ListEditor, {
    props: {
        modelValue: items,
        legend: 'Acceptance criteria',
        name: 'criterion',
        'onUpdate:modelValue': (value) => editor.last = value,
    },
});

describe('ListEditor.vue', () => {
    it('shows one input per item under its legend', () => {
        const wrapper = editor(['Works', 'Is fast']);

        expect(wrapper.find('legend').text()).toBe('Acceptance criteria');
        expect(wrapper.findAll('input[name="criterion"]').map((i) => i.element.value)).toEqual(['Works', 'Is fast']);
    });

    it('edits an item in place', async () => {
        const wrapper = editor(['Works', 'Is fast']);

        await wrapper.findAll('input[name="criterion"]')[1].setValue('Is very fast');

        expect(editor.last).toEqual(['Works', 'Is very fast']);
    });

    it('adds an empty item and removes one', async () => {
        const wrapper = editor(['Works', 'Is fast']);

        await wrapper.findAll('button').find((b) => b.text() === 'Add item').trigger('click');
        expect(editor.last).toEqual(['Works', 'Is fast', '']);

        await wrapper.findAll('button').filter((b) => b.text() === 'Remove')[0].trigger('click');
        expect(editor.last).toEqual(['Is fast']);
    });

    it('names each input by its position', () => {
        const wrapper = editor(['Works']);

        expect(wrapper.get('input[name="criterion"]').attributes('aria-label')).toBe('Item 1');
    });
});
