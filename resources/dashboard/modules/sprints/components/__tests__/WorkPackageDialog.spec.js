import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { computed } from 'vue';
import WorkPackageDialog from '../WorkPackageDialog.vue';
import { useWorkPackagesStore } from '../../stores/workPackages.js';
import { action, tab } from '../../../../test-find.js';

const project = { slug: 'kw', module_tags: ['api', 'sprints'] };

function workPackage(overrides = {}) {
    return {
        id: 3, sprint_id: 40, position: 1, title: 'Build the form', description: 'Why', module: 'api',
        checklist: [{ text: 'A', done: true }, { text: 'B', done: false }],
        comment_count: 0, status: 'open', story: null, assignee: null, updated_at: '2026-10-25T10:00:00Z',
        can: { update: true, comment: true }, ...overrides,
    };
}

// Record every write and answer it with `respond`; a GET answers `get`.
function mockApi(respond, get = { data: [] }) {
    const writes = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        if (!opts.method || opts.method === 'GET') return { ok: true, status: 200, json: async () => get };
        const body = opts.body ? JSON.parse(opts.body) : null;
        writes.push({ method: opts.method, url, body });
        return respond(opts.method, url, body);
    });
    return writes;
}

function mountDialog(wp, dialog = { id: wp?.id }) {
    const store = useWorkPackagesStore();
    store.project = 'kw';
    if (wp) store.apply(wp);
    store.show(dialog);
    return mount(WorkPackageDialog, {
        props: { slug: 'kw', sprintSlug: 'w40', stories: [] },
        global: { provide: { project: computed(() => project) } },
        attachTo: document.body,
    });
}

const URL = '/api/projects/kw/sprints/w40/work-packages/3';

describe('WorkPackageDialog.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    it('edits the title, description, module and checklist, and closes once saved', async () => {
        const writes = mockApi((m, u, body) => ({ ok: true, status: 200, json: async () => ({ data: workPackage(body) }) }));
        const wrapper = mountDialog(workPackage());

        expect(wrapper.get('input[name="title"]').element.value).toBe('Build the form');
        await wrapper.get('input[name="title"]').setValue('Build the login form');
        await wrapper.get('textarea[name="description"]').setValue('');
        await wrapper.get('select[name="module"]').setValue('sprints');
        await wrapper.findAll('input[type="checkbox"]')[1].setValue(true);
        await action(wrapper, 'add-item').trigger('click');
        await wrapper.findAll('input[name="checklist-item"]')[2].setValue('C');
        await wrapper.findAll('[data-action="move-item-up"]').at(-1).trigger('click');
        await action(wrapper, 'remove-item').trigger('click');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes).toEqual([{ method: 'PATCH', url: URL, body: {
            title: 'Build the login form',
            description: null,
            module: 'sprints',
            checklist: [{ text: 'C', done: false }, { text: 'B', done: true }],
        } }]);
        expect(useWorkPackagesStore().dialog).toBeNull();
    });

    it('drops empty checklist items and counts the ticked ones', async () => {
        const writes = mockApi((m, u, body) => ({ ok: true, status: 200, json: async () => ({ data: workPackage(body) }) }));
        const wrapper = mountDialog(workPackage());

        expect(wrapper.get('legend').text()).toMatch(/1\D+2/);
        await action(wrapper, 'add-item').trigger('click');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes[0].body.checklist).toEqual([{ text: 'A', done: true }, { text: 'B', done: false }]);
    });

    it('stays open with the field error when the save is refused', async () => {
        mockApi(() => ({ ok: false, status: 422, json: async () => ({ message: 'The module is invalid.', errors: { module: ['The module is invalid.'] } }) }));
        const wrapper = mountDialog(workPackage());

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).toContain('The module is invalid.');
        expect(useWorkPackagesStore().dialog).toEqual({ id: 3 });
    });

    it('lets a product owner correct who did a done work package', async () => {
        const writes = mockApi((m, u, body) => ({ ok: true, status: 200, json: async () => ({ data: workPackage({ status: 'done', assignee: { id: 8, name: 'Bo' } }) }) }), {
            data: [{ id: 7, name: 'Ada', role: 'developer' }, { id: 8, name: 'Bo', role: 'product-owner' }, { id: 9, name: 'Cy', role: 'stakeholder' }],
            meta: {},
        });
        const wrapper = mountDialog(workPackage({ status: 'done', assignee: { id: 7, name: 'Ada' }, can: { update: true, reassign: true } }));
        await flushPromises();

        // A done one keeps an owner: no Unassigned; stakeholders hold no work.
        expect(wrapper.findAll('select[name="assignee"] option').map((o) => o.text())).toEqual(['Ada', 'Bo']);
        await wrapper.get('select[name="assignee"]').setValue('8');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes.at(-1)).toEqual({ method: 'PUT', url: `${URL}/assignee`, body: { user_id: 8 } });
    });

    it('names a deleted owner of a done work package as Deleted user, and lets a product owner pick a new one', async () => {
        mockApi(() => null, { data: [{ id: 7, name: 'Ada', role: 'developer' }], meta: {} });
        const wrapper = mountDialog(workPackage({ status: 'done', assignee: null, can: { update: true, reassign: true } }));
        await flushPromises();

        expect(wrapper.text()).toContain('Done · Deleted user');
        expect(wrapper.findAll('select[name="assignee"] option').map((o) => o.text())).toEqual(['Deleted user', 'Ada']);
    });

    it('shows the work package id', () => {
        mockApi(() => null);
        const wrapper = mountDialog(workPackage({ id: 719 }));

        expect(wrapper.get('[role="dialog"] .row__meta').text()).toMatch(/^#719 · Open/);
    });

    it('offers no assignee to anyone else', () => {
        mockApi(() => null);
        const wrapper = mountDialog(workPackage());

        expect(wrapper.find('select[name="assignee"]').exists()).toBe(false);
    });

    it('reads only for a viewer who may not edit', () => {
        mockApi(() => null);
        const wrapper = mountDialog(workPackage({ can: {} }));

        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.text()).toContain('Why');
        expect(wrapper.text()).toContain('Done: A');
    });

    it('creates a new one linked to the story it was opened from, with no comments tab', async () => {
        const writes = mockApi((m, u, body) => ({ ok: true, status: 201, json: async () => ({ data: workPackage({ id: 9, ...body }) }) }));
        const wrapper = mountDialog(null, { id: null, story: '41-login' });

        expect(wrapper.find('[role="tab"]').exists()).toBe(false);
        await wrapper.get('input[name="title"]').setValue('New one');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes[0]).toEqual({ method: 'POST', url: '/api/projects/kw/sprints/w40/work-packages', body: {
            title: 'New one', description: null, module: null, checklist: [], story: '41-login',
        } });
    });

    describe('the repository', () => {
        const REPOSITORIES = [{ id: 1, name: 'api' }, { id: 2, name: 'web' }];
        const created = () => ({ ok: true, status: 201, json: async () => ({ data: workPackage() }) });
        afterEach(() => { delete project.repositories; });

        it('is not asked for while the project has none', () => {
            const wrapper = mountDialog(null, { id: null });

            expect(wrapper.find('select[name="repository"]').exists()).toBe(false);
        });

        it('is preselected when the project has one', async () => {
            project.repositories = [REPOSITORIES[0]];
            const writes = mockApi(created);
            const wrapper = mountDialog(null, { id: null });

            expect(wrapper.get('select[name="repository"]').element.value).toBe('api');
            await wrapper.get('input[name="title"]').setValue('New one');
            await wrapper.get('form').trigger('submit');
            await flushPromises();

            expect(writes[0].body.repository).toBe('api');
        });

        it('must be chosen for new work among several', async () => {
            project.repositories = REPOSITORIES;
            const writes = mockApi(created);
            const wrapper = mountDialog(null, { id: null });
            const select = wrapper.get('select[name="repository"]');

            expect(select.element.value).toBe('');
            expect(select.attributes('required')).toBeDefined();
            await select.setValue('web');
            await wrapper.get('input[name="title"]').setValue('New one');
            await wrapper.get('form').trigger('submit');
            await flushPromises();

            expect(writes[0].body.repository).toBe('web');
        });

        it('starts from the work package\'s own, and moves it', async () => {
            project.repositories = REPOSITORIES;
            const writes = mockApi(() => ({ ok: true, status: 200, json: async () => ({ data: workPackage() }) }));
            const wrapper = mountDialog(workPackage({ repository: 'api' }));
            const select = wrapper.get('select[name="repository"]');

            expect(select.element.value).toBe('api');
            await select.setValue('web');
            await wrapper.get('form').trigger('submit');
            await flushPromises();

            expect(writes[0].body.repository).toBe('web');
        });

        it('leaves work from before the repositories without one when not chosen', async () => {
            project.repositories = REPOSITORIES;
            const writes = mockApi(() => ({ ok: true, status: 200, json: async () => ({ data: workPackage() }) }));
            const wrapper = mountDialog(workPackage({ repository: null }));

            expect(wrapper.get('select[name="repository"]').attributes('required')).toBeUndefined();
            await wrapper.get('form').trigger('submit');
            await flushPromises();

            expect(writes[0].body).not.toHaveProperty('repository');
        });
    });

    it('says why a checklist was refused, which has no field of its own', async () => {
        mockApi(() => ({ ok: false, status: 422, json: async () => ({ message: 'x', errors: { 'checklist.0.text': ['The item is too long.'] } }) }));
        const wrapper = mountDialog(workPackage());

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[role="alert"]').text()).toBe('The item is too long.');
        expect(wrapper.find('form').exists()).toBe(true);
    });

    it('shows the comments on their own tab', async () => {
        mockApi(() => null, { data: [{ id: 1, body: 'Takes a slug', author: { id: 7, name: 'Ada' }, created_at: '2026-10-25T10:00:00Z', can: { delete: false } }] });
        const wrapper = mountDialog(workPackage({ comment_count: 1 }));

        await tab(wrapper, 'comments').trigger('click');
        await flushPromises();

        expect(wrapper.text()).toContain('Takes a slug');
        expect(wrapper.find('input[name="title"]').exists()).toBe(false);
    });
});
