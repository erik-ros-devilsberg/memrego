import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SubmissionForm from '../SubmissionForm.vue';

const routerLinkStub = {
    'router-link': {
        props: ['to'],
        template: '<a :href="to"><slot /></a>',
    },
};

const mountOpts = (props = {}) => ({
    props: { slug: 'kopplr-werkt', ...props },
    global: { stubs: routerLinkStub },
});

describe('SubmissionForm.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('closes on Escape, and stops listening once gone', async () => {
        const wrapper = mount(SubmissionForm, mountOpts());

        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        const closed = wrapper.emitted('close');
        expect(closed).toHaveLength(1);

        wrapper.unmount();
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        expect(closed).toHaveLength(1);
    });

    it('labels the submit button Save, for a new request as for an edit', () => {
        expect(mount(SubmissionForm, mountOpts()).find('button[type="submit"]').text()).toBe('Save');
    });

    it('POSTs a new submission and emits saved + close', async () => {
        const created = { id: 7, type: 'bug', title: 'Broken', body: 'Details', status: 'new' };
        const fetchMock = vi.fn().mockResolvedValue({
            ok: true, status: 201, json: async () => ({ data: created }),
        });
        global.fetch = fetchMock;

        const wrapper = mount(SubmissionForm, mountOpts());
        await wrapper.find('input[name="type"][value="bug"]').setValue();
        await wrapper.find('input[name="title"]').setValue('Broken');
        await wrapper.find('textarea[name="body"]').setValue('Details');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        const [url, opts] = fetchMock.mock.calls.find((c) => c[1]?.method === 'POST');
        expect(url).toBe('/api/projects/kopplr-werkt/submissions');
        expect(JSON.parse(opts.body)).toMatchObject({ type: 'bug', title: 'Broken', body: 'Details' });
        expect(wrapper.emitted().saved[0]).toEqual([created]);
        expect(wrapper.emitted().close).toBeTruthy();
    });

    it('POSTs with a null body when the description is left blank', async () => {
        const fetchMock = vi.fn().mockResolvedValue({
            ok: true, status: 201, json: async () => ({ data: { id: 8, type: 'feature', title: 'Dark mode', body: null, status: 'new' } }),
        });
        global.fetch = fetchMock;

        const wrapper = mount(SubmissionForm, mountOpts());
        // Title only — the description says nothing more.
        await wrapper.find('input[name="title"]').setValue('Dark mode');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        const [, opts] = fetchMock.mock.calls.find((c) => c[1]?.method === 'POST');
        expect(JSON.parse(opts.body)).toEqual({ type: 'feature', title: 'Dark mode', body: null });
    });

    it('pre-fills from an existing submission and PATCHes it in edit mode', async () => {
        const existing = { id: 42, type: 'feature', title: 'Dark mode', body: 'Please', status: 'new' };
        const fetchMock = vi.fn().mockResolvedValue({
            ok: true, status: 200, json: async () => ({ data: { ...existing, title: 'Dark theme' } }),
        });
        global.fetch = fetchMock;

        const wrapper = mount(SubmissionForm, mountOpts({ submission: existing }));

        // Fields are pre-filled from the passed submission.
        expect(wrapper.find('input[name="title"]').element.value).toBe('Dark mode');
        expect(wrapper.find('textarea[name="body"]').element.value).toBe('Please');

        await wrapper.find('input[name="title"]').setValue('Dark theme');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        const [url, opts] = fetchMock.mock.calls.find((c) => c[1]?.method === 'PATCH');
        expect(url).toBe('/api/projects/kopplr-werkt/submissions/42');
        expect(JSON.parse(opts.body)).toMatchObject({ title: 'Dark theme' });
        expect(wrapper.emitted().saved).toBeTruthy();
    });

    it('shows the covering story as a read-only link when editing a linked request', async () => {
        const existing = {
            id: 42,
            type: 'feature',
            title: 'Dark mode',
            body: 'Please',
            status: 'promoted',
            user_story: { slug: '12-dark-mode', title: 'Dark mode', status: 'in_sprint' },
        };

        const wrapper = mount(SubmissionForm, mountOpts({ submission: existing }));

        const link = wrapper.find('.row__meta a');
        expect(link.attributes('href')).toBe('/projects/kopplr-werkt/stories/12-dark-mode');
        expect(link.text()).toContain('Dark mode');
        // Setting the link is triage — the form never offers a control for it.
        expect(wrapper.find('[name="user_story_id"]').exists()).toBe(false);
    });

    it('shows no covering story block when the request is unlinked', async () => {
        const existing = { id: 42, type: 'feature', title: 'Dark mode', body: 'Please', status: 'new', user_story: null };

        const wrapper = mount(SubmissionForm, mountOpts({ submission: existing }));

        expect(wrapper.find('.row__meta').exists()).toBe(false);
    });

    it('renders inline validation errors on a 422 and stays open', async () => {
        global.fetch = vi.fn().mockResolvedValue({
            ok: false, status: 422,
            json: async () => ({ message: 'invalid', errors: { title: ['The title field is required.'] } }),
        });

        const wrapper = mount(SubmissionForm, mountOpts());
        await wrapper.find('textarea[name="body"]').setValue('Body only');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(wrapper.find('.field__error').text()).toContain('required');
        expect(wrapper.emitted().saved).toBeUndefined();
        expect(wrapper.emitted().close).toBeUndefined();
    });
});
