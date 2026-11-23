import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SubmissionForm from '../SubmissionForm.vue';
import { useSubmissionsStore } from '../../stores/submissions.js';
import { useInstallationStore } from '../../../installation/stores/installation.js';

const routerLinkStub = {
    'router-link': {
        props: ['to'],
        template: '<a :href="to"><slot /></a>',
    },
};

// A request being edited is one the store holds (the project layout loaded it).
const mountOpts = (props = {}) => {
    if (props.submission) useSubmissionsStore().apply(props.submission);
    return {
        props: { slug: 'kopplr-werkt', ...props },
        global: { stubs: routerLinkStub },
    };
};

describe('SubmissionForm.vue', () => {
    beforeEach(() => {
        useSubmissionsStore().$patch({ project: 'kopplr-werkt' });
        document.cookie = 'XSRF-TOKEN=test-token';
    });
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

        expect(wrapper.text()).not.toContain('Covered by');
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

    describe('images', () => {
        const png = (name = 'shot.png', size = 10) => new File([new Uint8Array(size)], name, { type: 'image/png' });
        const pick = async (wrapper, files) => {
            const input = wrapper.find('input[type="file"]');
            Object.defineProperty(input.element, 'files', { value: files, configurable: true });
            await input.trigger('change');
        };
        const thumbs = (wrapper) => wrapper.findAll('[data-image]');

        // Create answers 201 with id 7; an image upload echoes the request with
        // one more image; `failUpload` makes uploads 422.
        function imageApi({ failUpload = false } = {}) {
            const calls = [];
            let images = [];
            global.fetch = vi.fn(async (url, opts = {}) => {
                const method = opts.method ?? 'GET';
                if (url.includes('csrf')) return { ok: true, status: 204, json: async () => null };
                calls.push({ url, method, body: opts.body });
                if (url.endsWith('/images')) {
                    if (failUpload) return { ok: false, status: 422, json: async () => ({ message: 'x', errors: { image: ['The image could not be read.'] } }) };
                    images = [...images, { id: images.length + 1, url: `/storage/${images.length + 1}` }];
                    return { ok: true, status: 201, json: async () => ({ data: { id: 7, title: 'Broken', images } }) };
                }
                if (method === 'DELETE') return { ok: true, status: 200, json: async () => ({ data: { id: 7, title: 'Broken', images: [] } }) };
                return { ok: true, status: method === 'POST' ? 201 : 200, json: async () => ({ data: { id: 7, title: 'Broken', images } }) };
            });
            return calls;
        }

        beforeEach(() => {
            URL.createObjectURL = vi.fn(() => 'blob:preview');
            URL.revokeObjectURL = vi.fn();
        });

        it('takes images by picking, pasting and dropping, and uploads them once the request is created', async () => {
            const calls = imageApi();
            const wrapper = mount(SubmissionForm, mountOpts());
            await wrapper.find('input[name="title"]').setValue('Broken');

            await pick(wrapper, [png('a.png')]);
            await wrapper.find('textarea[name="body"]').trigger('paste', { clipboardData: { files: [png('b.png')] } });
            await wrapper.find('form').trigger('drop', { dataTransfer: { files: [png('c.png')] } });
            expect(thumbs(wrapper)).toHaveLength(3);
            expect(calls).toHaveLength(0);

            await wrapper.find('form').trigger('submit.prevent');
            await flushPromises();

            expect(calls.map((c) => `${c.method} ${c.url}`)).toEqual([
                'POST /api/projects/kopplr-werkt/submissions',
                'POST /api/projects/kopplr-werkt/submissions/7/images',
                'POST /api/projects/kopplr-werkt/submissions/7/images',
                'POST /api/projects/kopplr-werkt/submissions/7/images',
            ]);
            expect(calls[1].body.get('image').name).toBe('a.png');
            expect(wrapper.emitted().close).toBeTruthy();
        });

        it('refuses a file over 3 MB or one that is not an image, before sending anything', async () => {
            imageApi();
            const wrapper = mount(SubmissionForm, mountOpts());

            await pick(wrapper, [png('big.png', 3 * 1024 * 1024 + 1), new File(['x'], 'notes.pdf', { type: 'application/pdf' })]);

            expect(thumbs(wrapper)).toHaveLength(0);
            expect(wrapper.text()).toContain('big.png is larger than 3 MB');
            expect(wrapper.text()).toContain('notes.pdf is not an image');
        });

        it('takes the size cap from the installation', async () => {
            imageApi();
            useInstallationStore().$patch({ imageMaxMb: 1 });
            const wrapper = mount(SubmissionForm, mountOpts());

            await pick(wrapper, [png('big.png', 1024 * 1024 + 1)]);

            expect(thumbs(wrapper)).toHaveLength(0);
            expect(wrapper.text()).toContain('big.png is larger than 1 MB');
            expect(wrapper.text()).toContain('at most 1 MB each');
        });

        it('lets a picked image go again before saving, without asking', async () => {
            imageApi();
            const wrapper = mount(SubmissionForm, mountOpts());
            await pick(wrapper, [png('a.png')]);

            await wrapper.find('button[aria-label="Remove a.png"]').trigger('click');

            expect(thumbs(wrapper)).toHaveLength(0);
        });

        it('removes a saved image only after confirming', async () => {
            const calls = imageApi();
            const wrapper = mount(SubmissionForm, mountOpts({
                submission: { id: 7, type: 'bug', title: 'Broken', body: '', images: [{ id: 3, url: '/storage/3' }] },
            }));
            expect(thumbs(wrapper)).toHaveLength(1);

            await wrapper.find('button[aria-label="Remove image 1"]').trigger('click');
            expect(calls).toHaveLength(0);
            await wrapper.findAll('button').find((b) => b.text() === 'Remove').trigger('click');
            await flushPromises();

            expect(calls).toEqual([{ url: '/api/projects/kopplr-werkt/submissions/7/images/3', method: 'DELETE', body: undefined }]);
            expect(thumbs(wrapper)).toHaveLength(0);
        });

        it('stays open with the reason when an upload fails, and saves the same request again', async () => {
            const calls = imageApi({ failUpload: true });
            const wrapper = mount(SubmissionForm, mountOpts());
            await wrapper.find('input[name="title"]').setValue('Broken');
            await pick(wrapper, [png('a.png')]);

            await wrapper.find('form').trigger('submit.prevent');
            await flushPromises();

            expect(wrapper.text()).toContain('a.png: The image could not be read.');
            expect(wrapper.emitted().close).toBeUndefined();

            await wrapper.find('form').trigger('submit.prevent');
            await flushPromises();
            expect(calls.filter((c) => c.url.endsWith('/submissions')).length).toBe(1);
            expect(calls.some((c) => c.method === 'PATCH' && c.url.endsWith('/submissions/7'))).toBe(true);
        });
    });
});
