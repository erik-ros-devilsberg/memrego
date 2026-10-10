import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import ProjectModal from '../ProjectModal.vue';

// The modal is create-only; editing an existing project lives on the Settings
// page. The form's own behaviour is covered in ProjectForm.spec.js.
describe('ProjectModal.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('creates a project (POST), emits created and closes', async () => {
        global.fetch = vi.fn(async (url, opts = {}) => ({
            ok: true,
            status: 201,
            json: async () => ({ data: { id: 9, ...JSON.parse(opts.body), can: { update: true } } }),
        }));

        const wrapper = mount(ProjectModal);

        await wrapper.find('input[name="name"]').setValue('New Project');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(global.fetch).toHaveBeenCalledWith('/api/projects', expect.objectContaining({ method: 'POST' }));
        expect(wrapper.emitted('created')[0][0]).toMatchObject({ slug: 'new-project' });
        expect(wrapper.emitted('close')).toBeTruthy();
    });

    it('closes on Cancel without writing', async () => {
        global.fetch = vi.fn();

        const wrapper = mount(ProjectModal);

        const cancel = wrapper.findAll('.form__actions .btn').find((b) => b.text() === 'Cancel');
        await cancel.trigger('click');

        expect(wrapper.emitted('close')).toBeTruthy();
        expect(global.fetch).not.toHaveBeenCalled();
    });
});
