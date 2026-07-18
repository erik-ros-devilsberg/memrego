import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import ProjectModal from '../ProjectModal.vue';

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

describe('ProjectModal.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('creates a project (POST) and emits created when opened with no project', async () => {
        const sentPayload = mockWrite('POST');

        const wrapper = mount(ProjectModal, { props: { project: null } });

        await wrapper.find('input[name="slug"]').setValue('new-project');
        await wrapper.find('input[name="name"]').setValue('New Project');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(global.fetch).toHaveBeenCalledWith('/api/projects', expect.objectContaining({ method: 'POST' }));
        const payload = sentPayload();
        expect(payload.slug).toBe('new-project');
        expect(payload.name).toBe('New Project');
        expect(wrapper.emitted('created')[0][0]).toMatchObject({ slug: 'new-project' });
        expect(wrapper.emitted('close')).toBeTruthy();
    });

    it('updates a project (PATCH without slug) and emits saved when opened with one', async () => {
        const sentPayload = mockWrite('PATCH');

        const wrapper = mount(ProjectModal, { props: { project: project() } });

        await wrapper.find('input[name="name"]').setValue('Renamed');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(global.fetch).toHaveBeenCalledWith('/api/projects/kopplr-werkt', expect.objectContaining({ method: 'PATCH' }));
        const payload = sentPayload();
        expect(payload.name).toBe('Renamed');
        // Slug is immutable — never sent on update.
        expect(payload).not.toHaveProperty('slug');
        expect(wrapper.emitted('saved')[0][0]).toMatchObject({ name: 'Renamed' });
    });

    it('renders read-only and never writes for a viewer who cannot update', async () => {
        global.fetch = vi.fn();

        const wrapper = mount(ProjectModal, { props: { project: project({ can: { update: false } }) } });

        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.find('input[name="name"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('Kopplr Werkt');
        expect(global.fetch).not.toHaveBeenCalled();
    });

    it('blocks the write and shows an error when config is not valid JSON', async () => {
        global.fetch = vi.fn();

        const wrapper = mount(ProjectModal, { props: { project: project() } });

        await wrapper.find('textarea[name="config"]').setValue('{ not json');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(global.fetch).not.toHaveBeenCalled();
        expect(wrapper.find('.field__error').exists()).toBe(true);
    });
});
