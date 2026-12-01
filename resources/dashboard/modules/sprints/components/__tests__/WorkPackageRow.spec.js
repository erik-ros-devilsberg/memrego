import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { computed } from 'vue';
import { createPinia, setActivePinia } from 'pinia';
import WorkPackageRow from '../WorkPackageRow.vue';
import { useAuthStore } from '../../../auth/stores/auth.js';
import { useWorkPackagesStore } from '../../stores/workPackages.js';

const ME = { id: 5, name: 'Ada' };

function workPackage(overrides = {}) {
    return {
        id: 3, title: 'Build the form', checklist: [], comment_count: 0, status: 'open', story: null, assignee: null,
        can: { update: true, delete: true, change_status: true, claim: true, release: false },
        ...overrides,
    };
}

// Record every write; answer with `respond(method, url, body)` or the work package itself.
function mockApi(respond) {
    const writes = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        const body = opts.body ? JSON.parse(opts.body) : null;
        writes.push({ method: opts.method, url, body });
        return respond(opts.method, url, body);
    });
    return writes;
}

const ok = (data) => ({ ok: true, status: 200, json: async () => ({ data }) });

// The project is selected (the work packages store's) before the sprint page mounts.
function mountRow(wp, props = {}) {
    useAuthStore().user = ME;
    useWorkPackagesStore().project = 'kw';
    return mount(WorkPackageRow, {
        props: { sprintSlug: 'w40', workPackage: wp, stories: [], ...props },
        attachTo: document.body,
    });
}

const button = (scope, label) => scope.findAll('button').find((b) => b.text() === label || b.attributes('aria-label') === label);
const URL = '/api/projects/kw/sprints/w40/work-packages/3';

describe('WorkPackageRow.vue', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    it('shows a stakeholder the work package read-only', () => {
        const wrapper = mountRow(workPackage({ can: {} , assignee: { id: 7, name: 'Bo' }, status: 'in_progress' }));

        expect(wrapper.text()).toContain('Build the form');
        expect(wrapper.text()).toContain('In progress · Bo');
        // Only the title, which opens the dialog to read it.
        expect(wrapper.findAll('button')).toHaveLength(1);
    });

    it('opens the work package dialog from its title', async () => {
        const wrapper = mountRow(workPackage());

        await wrapper.get('[data-title]').trigger('click');

        expect(useWorkPackagesStore().dialog).toEqual({ id: 3 });
    });

    it('names its repository only when the project has several', () => {
        const meta = (repositories) => mount(WorkPackageRow, {
            props: { sprintSlug: 'w40', workPackage: workPackage({ repository: 'api' }) },
            global: { provide: { project: computed(() => ({ repositories })) } },
        }).find('.row__meta').text();

        expect(meta([{ name: 'api' }, { name: 'web' }])).toContain('api');
        expect(meta([{ name: 'api' }])).not.toContain('api');
    });
    it('says its id, then module, checklist progress and comments after the status and assignee', () => {
        const wrapper = mountRow(workPackage({
            assignee: ME,
            module: 'api',
            checklist: [{ text: 'A', done: true }, { text: 'B', done: false }],
            comment_count: 2,
        }));

        expect(wrapper.get('.row__meta').text()).toBe('#3 · Open · Ada · api · 1/2 · 2 comments');
    });

    it('names who did a done work package as Deleted user once their account is gone', () => {
        expect(mountRow(workPackage({ status: 'done', assignee: null })).get('.row__meta').text()).toBe('#3 · Done · Deleted user');
        expect(mountRow(workPackage({ status: 'open', assignee: null })).get('.row__meta').text()).toBe('#3 · Open · Unassigned');
    });

    it('has no pen: the details are edited in the dialog', () => {
        const wrapper = mountRow(workPackage());

        expect(button(wrapper, 'Edit Build the form')).toBeUndefined();
    });

    it('claims an unassigned work package for me, and releases mine', async () => {
        const writes = mockApi((m, u, body) => ok(workPackage({ assignee: body.user_id ? ME : null })));
        const wrapper = mountRow(workPackage());

        await button(wrapper, 'Claim').trigger('click');
        await flushPromises();
        expect(writes.at(-1)).toEqual({ method: 'PUT', url: `${URL}/assignee`, body: { user_id: 5 } });

        const mine = mountRow(workPackage({ assignee: ME, can: { release: true } }));
        await button(mine, 'Release').trigger('click');
        await flushPromises();
        expect(writes.at(-1)).toEqual({ method: 'PUT', url: `${URL}/assignee`, body: { user_id: null } });
    });

    it('moves its status: Start when it may start, then Done, then Reopen', async () => {
        const writes = mockApi((m, u, body) => ok(workPackage(body)));
        const can = { change_status: true };

        expect(button(mountRow(workPackage({ can })), 'Start')).toBeUndefined();

        await button(mountRow(workPackage({ can: { ...can, start: true }, assignee: ME })), 'Start').trigger('click');
        await button(mountRow(workPackage({ can, assignee: ME, status: 'in_progress' })), 'Done').trigger('click');
        await button(mountRow(workPackage({ can, assignee: ME, status: 'done' })), 'Reopen').trigger('click');
        await flushPromises();

        expect(writes.map((w) => w.body)).toEqual([{ status: 'in_progress' }, { status: 'done' }, { status: 'open' }]);
    });

    it('offers neither Claim nor Start outside a running sprint', () => {
        // The API says so in the can block: no claim, no start, release still open.
        const free = mountRow(workPackage({ can: { change_status: true, claim: false } }));
        const mine = mountRow(workPackage({ assignee: ME, can: { change_status: true, start: false, release: true } }));

        expect(button(free, 'Claim')).toBeUndefined();
        expect(button(mine, 'Start')).toBeUndefined();
        expect(button(mine, 'Release')).toBeDefined();
    });

    it('deletes only after confirmation', async () => {
        const writes = mockApi(() => ({ ok: true, status: 204, json: async () => null }));
        const wrapper = mountRow(workPackage());

        await button(wrapper, 'Delete Build the form').trigger('click');
        expect(writes).toEqual([]);
        await button(wrapper.find('[role="alertdialog"]'), 'Delete').trigger('click');
        await flushPromises();

        expect(writes).toEqual([{ method: 'DELETE', url: URL, body: null }]);
    });

    it('says so when a change is refused', async () => {
        mockApi(() => ({ ok: false, status: 422, json: async () => ({ message: 'no', errors: {} }) }));
        const wrapper = mountRow(workPackage());

        await button(wrapper, 'Claim').trigger('click');
        await flushPromises();

        expect(wrapper.find('[role="alert"]').text()).toBe('Could not save the change. Please try again.');
    });
});
