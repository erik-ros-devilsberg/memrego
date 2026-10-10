import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import ProjectForm from '../ProjectForm.vue';

function project(overrides = {}) {
    return {
        slug: 'kopplr-werkt',
        name: 'Kopplr Werkt',
        description: 'A thing.',
        status: 'active',
        repo_url: null,
        config: {},
        goals: 'Long-term direction.',
        priorities: 'What matters now.',
        can: { update: true },
        ...overrides,
    };
}

// Answer a write with the sent payload merged onto a base project.
function mockWrite(method, base = project()) {
    let sent = null;
    global.fetch = vi.fn(async (url, opts = {}) => {
        if ((opts.method ?? 'GET') === method) {
            sent = JSON.parse(opts.body);
            return { ok: true, status: method === 'POST' ? 201 : 200, json: async () => ({ data: { ...base, ...sent } }) };
        }
        throw new Error(`unexpected ${opts.method} ${url}`);
    });
    return () => sent;
}

describe('ProjectForm.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('creates a project (POST) and emits created when opened with no project', async () => {
        const sentPayload = mockWrite('POST');

        const wrapper = mount(ProjectForm, { props: { project: null } });

        await wrapper.find('input[name="slug"]').setValue('new-project');
        await wrapper.find('input[name="name"]').setValue('New Project');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(global.fetch).toHaveBeenCalledWith('/api/projects', expect.objectContaining({ method: 'POST' }));
        const payload = sentPayload();
        expect(payload.slug).toBe('new-project');
        expect(payload.name).toBe('New Project');
        expect(wrapper.emitted('created')[0][0]).toMatchObject({ slug: 'new-project' });
    });

    it('updates a project (PATCH) and emits saved when opened with one', async () => {
        const sentPayload = mockWrite('PATCH');

        const wrapper = mount(ProjectForm, { props: { project: project() } });

        await wrapper.find('input[name="name"]').setValue('Renamed');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(global.fetch).toHaveBeenCalledWith('/api/projects/kopplr-werkt', expect.objectContaining({ method: 'PATCH' }));
        const payload = sentPayload();
        expect(payload.name).toBe('Renamed');
        // An untouched slug never rides along on the update.
        expect(payload).not.toHaveProperty('slug');
        expect(wrapper.emitted('saved')[0][0]).toMatchObject({ name: 'Renamed' });
    });

    it('autofills the slug from the name in create mode', async () => {
        global.fetch = vi.fn();

        const wrapper = mount(ProjectForm, { props: { project: null } });

        await wrapper.find('input[name="name"]').setValue('My New Project!');
        expect(wrapper.find('input[name="slug"]').element.value).toBe('my-new-project');
    });

    it('stops autofilling the slug once it is edited by hand', async () => {
        global.fetch = vi.fn();

        const wrapper = mount(ProjectForm, { props: { project: null } });

        await wrapper.find('input[name="slug"]').setValue('custom-slug');
        await wrapper.find('input[name="name"]').setValue('Totally Different');
        expect(wrapper.find('input[name="slug"]').element.value).toBe('custom-slug');
    });

    it('shows the slug read-only behind an Edit button on an existing project', async () => {
        global.fetch = vi.fn();

        const wrapper = mount(ProjectForm, { props: { project: project() } });

        // No slug input until Edit is clicked; the value shows as read-only text.
        expect(wrapper.find('input[name="slug"]').exists()).toBe(false);
        expect(wrapper.find('.field__readout').text()).toContain('kopplr-werkt');

        await wrapper.find('button[aria-label="Edit slug"]').trigger('click');
        expect(wrapper.find('input[name="slug"]').exists()).toBe(true);
    });

    it('sends the changed slug on update', async () => {
        const sentPayload = mockWrite('PATCH');

        const wrapper = mount(ProjectForm, { props: { project: project() } });

        await wrapper.find('button[aria-label="Edit slug"]').trigger('click'); // Edit
        await wrapper.find('input[name="slug"]').setValue('renamed-slug');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        // The PATCH still targets the original slug in the URL, carrying the new one in the body.
        expect(global.fetch).toHaveBeenCalledWith('/api/projects/kopplr-werkt', expect.objectContaining({ method: 'PATCH' }));
        expect(sentPayload().slug).toBe('renamed-slug');
    });

    it('cancels a slug edit, restoring it and never sending it', async () => {
        const sentPayload = mockWrite('PATCH');

        const wrapper = mount(ProjectForm, { props: { project: project() } });

        await wrapper.find('button[aria-label="Edit slug"]').trigger('click'); // Edit
        await wrapper.find('input[name="slug"]').setValue('discard-me');
        await wrapper.find('.field .form__actions .btn').trigger('click'); // Cancel

        // The input is gone and the original slug is back.
        expect(wrapper.find('input[name="slug"]').exists()).toBe(false);
        expect(wrapper.find('.field__readout').text()).toContain('kopplr-werkt');

        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();
        expect(sentPayload()).not.toHaveProperty('slug');
    });

    it('picks a status from the segmented control and sends the chosen one', async () => {
        const sentPayload = mockWrite('PATCH');

        const wrapper = mount(ProjectForm, { props: { project: project({ status: 'active' }) } });

        const status = (text) => wrapper.findAll('.segmented .btn').find((b) => b.text() === text);

        // The current status is the green (selected) button; the rest are grey.
        expect(status('active').classes()).toContain('btn--primary');
        expect(status('paused').classes()).not.toContain('btn--primary');

        // Picking another moves the selection to it.
        await status('paused').trigger('click');
        expect(status('paused').classes()).toContain('btn--primary');
        expect(status('active').classes()).not.toContain('btn--primary');

        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();
        expect(sentPayload().status).toBe('paused');
    });

    it('renders read-only and never writes for a viewer who cannot update', async () => {
        global.fetch = vi.fn();

        const wrapper = mount(ProjectForm, { props: { project: project({ can: { update: false } }) } });

        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.find('input[name="name"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('Kopplr Werkt');
        expect(global.fetch).not.toHaveBeenCalled();
    });

    it('saves a project whose empty config the API serialised as an array', async () => {
        // PHP encodes an empty array as `[]`, so an untouched config arrives as one.
        const sentPayload = mockWrite('PATCH', project({ config: [] }));

        const wrapper = mount(ProjectForm, { props: { project: project({ config: [] }) } });

        await wrapper.find('input[name="name"]').setValue('Renamed');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(wrapper.find('.field__error').exists()).toBe(false);
        expect(sentPayload().name).toBe('Renamed');
        expect(sentPayload().config).toEqual({});
    });

    it('blocks the write and shows an error when config is not valid JSON', async () => {
        global.fetch = vi.fn();

        const wrapper = mount(ProjectForm, { props: { project: project() } });

        await wrapper.find('textarea[name="config"]').setValue('{ not json');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(global.fetch).not.toHaveBeenCalled();
        expect(wrapper.find('.field__error').exists()).toBe(true);
    });

    it('keeps the config JSON under a collapsed Advanced section', async () => {
        const wrapper = mount(ProjectForm, { props: { project: project() } });

        const advanced = wrapper.get('details');
        expect(advanced.attributes('open')).toBeUndefined();
        expect(advanced.get('summary').text()).toContain('Advanced');
        expect(advanced.find('textarea[name="config"]').exists()).toBe(true);
    });
});
