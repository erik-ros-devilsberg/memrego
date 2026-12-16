import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import ListEditor from '../ListEditor.vue';
import { action } from '../../../test-find.js';

const editor = (items) => mount(ListEditor, {
    props: {
        modelValue: items,
        legend: 'Acceptance criteria',
        name: 'criterion',
        'onUpdate:modelValue': (value) => editor.last = value,
    },
});

describe('ListEditor.vue', () => {
    it('shows one input per item', () => {
        const wrapper = editor(['Works', 'Is fast']);

        expect(wrapper.findAll('input[name="criterion"]').map((i) => i.element.value)).toEqual(['Works', 'Is fast']);
    });

    it('edits an item in place', async () => {
        const wrapper = editor(['Works', 'Is fast']);

        await wrapper.findAll('input[name="criterion"]')[1].setValue('Is very fast');

        expect(editor.last).toEqual(['Works', 'Is very fast']);
    });

    it('adds an empty item and removes one', async () => {
        const wrapper = editor(['Works', 'Is fast']);

        await action(wrapper, 'add-item').trigger('click');
        expect(editor.last).toEqual(['Works', 'Is fast', '']);

        await action(wrapper, 'remove').trigger('click');
        expect(editor.last).toEqual(['Is fast']);
    });
});
