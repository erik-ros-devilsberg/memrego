import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import Repositories from '../Repositories.vue';
import ConfirmDialog from '../../../../shared/components/ConfirmDialog.vue';

const API = { id: 3, name: 'api', url: 'git@example.com:a/api.git', default_branch: 'main' };
const project = (overrides = {}) => ({ id: 1, slug: 'kw', name: 'KW', repositories: [API], can: { update: true }, ...overrides });

function mockApi(respond) {
    const writes = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => ({}) };
        const body = opts.body ? JSON.parse(opts.body) : null;
        writes.push({ method: opts.method, url, body });
        return respond(body);
    });
    return writes;
}
const answers = (data, status = 200) => () => ({ ok: true, status, json: async () => ({ data }) });
const refuses = (errors) => () => ({ ok: false, status: 422, json: async () => ({ message: 'Invalid.', errors }) });
const button = (scope, label) => scope.findAll('button').find((b) => b.text() === label || b.attributes('aria-label') === label);

describe('Repositories.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    it('lists each repository with its URL and default branch', () => {
        const wrapper = mount(Repositories, { props: { project: project() } });
        const row = wrapper.get('[data-repository="api"]');

        expect(row.find('.row__title').text()).toBe('api');
        expect(row.text()).toContain('git@example.com:a/api.git');
        expect(row.text()).toContain('main');
    });

    it('says so when there are none', () => {
        const wrapper = mount(Repositories, { props: { project: project({ repositories: [] }) } });

        expect(wrapper.text()).toContain('No repositories yet.');
    });

    it('reads only for someone who may not edit the project, following the project row', async () => {
        const wrapper = mount(Repositories, { props: { project: project({ can: {} }) } });

        expect(button(wrapper, 'Add repository')).toBeUndefined();
        expect(button(wrapper, 'Edit api')).toBeUndefined();
        expect(button(wrapper, 'Remove api')).toBeUndefined();

        await wrapper.setProps({ project: project({ can: {}, repositories: [{ ...API, id: 4, name: 'web' }] }) });
        expect(wrapper.find('[data-repository="web"]').exists()).toBe(true);
        expect(wrapper.find('[data-repository="api"]').exists()).toBe(false);
    });

    it('adds a repository, starting on the main branch', async () => {
        const writes = mockApi(answers(project(), 201));
        const wrapper = mount(Repositories, { props: { project: project({ repositories: [] }) } });

        await button(wrapper, 'Add repository').trigger('click');
        expect(wrapper.get('input[name="default_branch"]').element.value).toBe('main');
        await wrapper.get('input[name="name"]').setValue('api');
        await wrapper.get('input[name="url"]').setValue('git@example.com:a/api.git');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes).toEqual([{
            method: 'POST',
            url: '/api/projects/kw/repositories',
            body: { name: 'api', url: 'git@example.com:a/api.git', default_branch: 'main' },
        }]);
        expect(wrapper.find('form').exists()).toBe(false);
    });

    it('edits a repository from its current values', async () => {
        const writes = mockApi(answers(project()));
        const wrapper = mount(Repositories, { props: { project: project() } });

        await button(wrapper, 'Edit api').trigger('click');
        expect(wrapper.get('input[name="name"]').element.value).toBe('api');
        await wrapper.get('input[name="default_branch"]').setValue('trunk');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes).toEqual([{
            method: 'PATCH',
            url: '/api/projects/kw/repositories/3',
            body: { name: 'api', url: 'git@example.com:a/api.git', default_branch: 'trunk' },
        }]);
    });

    it('keeps the form open and shows why a save was refused', async () => {
        mockApi(refuses({ name: ['The name has already been taken.'] }));
        const wrapper = mount(Repositories, { props: { project: project() } });

        await button(wrapper, 'Edit api').trigger('click');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.find('form').exists()).toBe(true);
        expect(wrapper.get('[role="alert"]').text()).toContain('already been taken');
    });

    it('removes a repository only after confirming', async () => {
        const writes = mockApi(answers(project({ repositories: [] })));
        const wrapper = mount(Repositories, { props: { project: project() } });

        await button(wrapper, 'Remove api').trigger('click');
        expect(writes).toEqual([]);

        wrapper.getComponent(ConfirmDialog).vm.$emit('confirm');
        await flushPromises();

        expect(writes).toEqual([{ method: 'DELETE', url: '/api/projects/kw/repositories/3', body: null }]);
        expect(wrapper.findComponent(ConfirmDialog).exists()).toBe(false);
    });

    it('shows why a repository with work packages cannot be removed', async () => {
        mockApi(refuses({ repository: ['This repository has work packages. Move them to another repository first.'] }));
        const wrapper = mount(Repositories, { props: { project: project() } });

        await button(wrapper, 'Remove api').trigger('click');
        wrapper.getComponent(ConfirmDialog).vm.$emit('confirm');
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toContain('has work packages');
        expect(wrapper.findComponent(ConfirmDialog).exists()).toBe(false);
    });
});
