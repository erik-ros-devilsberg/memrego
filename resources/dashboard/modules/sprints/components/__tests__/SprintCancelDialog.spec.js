import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import SprintCancelDialog from '../SprintCancelDialog.vue';

const stories = [
    { id: 1, slug: '01-kept', title: 'Kept story', status: 'in_sprint' },
    { id: 2, slug: '02-dropped', title: 'Dropped story', status: 'in_sprint' },
];

const mountDialog = (props = {}) => mount(SprintCancelDialog, { props: { stories, ...props } });
const row = (wrapper, text) => wrapper.findAll('li').find((li) => li.text().includes(text));
const confirm = (wrapper) => wrapper.findAll('button').find((b) => b.text() === 'Yes, cancel it');

describe('SprintCancelDialog.vue', () => {
    it('asks per story: back to the backlog or archive, with nothing chosen yet', () => {
        const wrapper = mountDialog();

        for (const title of ['Kept story', 'Dropped story']) {
            const labels = row(wrapper, title).findAll('label').map((l) => l.text());
            expect(labels).toEqual(['Back to the backlog', 'Archive']);
            expect(row(wrapper, title).findAll('input:checked')).toHaveLength(0);
        }
        expect(confirm(wrapper).attributes('disabled')).toBeDefined();
    });

    it('cancels once every story has a choice, sending the choices by slug', async () => {
        const wrapper = mountDialog();

        await row(wrapper, 'Kept story').find('input[value="backlog"]').setValue();
        expect(confirm(wrapper).attributes('disabled')).toBeDefined();
        await row(wrapper, 'Dropped story').find('input[value="archive"]').setValue();
        await confirm(wrapper).trigger('click');

        expect(wrapper.emitted('confirm')).toEqual([[{ '01-kept': 'backlog', '02-dropped': 'archive' }]]);
    });

    it('cancels a sprint without stories at once', async () => {
        const wrapper = mountDialog({ stories: [] });

        expect(wrapper.findAll('li')).toHaveLength(0);
        await confirm(wrapper).trigger('click');

        expect(wrapper.emitted('confirm')).toEqual([[{}]]);
    });

    it('keeps the sprint on Keep sprint', async () => {
        const wrapper = mountDialog();

        await wrapper.findAll('button').find((b) => b.text() === 'Keep sprint').trigger('click');

        expect(wrapper.emitted('cancel')).toHaveLength(1);
    });
});
