import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import WorkPackageList from '../WorkPackageList.vue';

function workPackage(overrides = {}) {
    return {
        id: 3,
        position: 1,
        text: 'Build the form',
        status: 'open',
        story: null,
        assignee: null,
        can: { update: true, delete: false, change_status: true },
        ...overrides,
    };
}

const stories = [
    { slug: '41-login', title: 'Login' },
    { slug: '42-signup', title: 'Signup' },
];

// Answer the list GET with `index`, and PATCHes with `onPatch`.
function mockApi({ index = [], onPatch } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        if (method === 'GET') return { ok: true, status: 200, json: async () => ({ data: index }) };
        return onPatch(url, JSON.parse(opts.body));
    });
}

const mountOpts = () => ({ props: { slug: 'kopplr-werkt', sprintSlug: 'week-40', stories } });

describe('WorkPackageList.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('puts each work package in its status column with its assignee and story', async () => {
        global.fetch = mockApi({ index: [
            workPackage({ id: 1, text: 'Form', status: 'in_progress', assignee: { id: 5, name: 'Ada' }, story: { slug: '41-login', title: 'Login' } }),
            workPackage({ id: 2, text: 'Chore', status: 'open' }),
        ] });
        const wrapper = mount(WorkPackageList, mountOpts());
        await flushPromises();

        const [open, inProgress, done] = wrapper.findAll('.board__column');
        expect(open.findAll('.work-package')).toHaveLength(1);
        expect(open.text()).toContain('Chore');
        expect(open.text()).toContain('Unassigned');
        expect(open.find('select[name="story"]').element.value).toBe('');
        expect(inProgress.text()).toContain('Form');
        expect(inProgress.text()).toContain('Ada');
        expect(inProgress.find('select[name="story"]').element.value).toBe('41-login');
        expect(done.findAll('.work-package')).toHaveLength(0);
    });

    it('says so when the sprint has no work packages', async () => {
        global.fetch = mockApi({ index: [] });
        const wrapper = mount(WorkPackageList, mountOpts());
        await flushPromises();

        expect(wrapper.text()).toContain('No work packages yet');
    });

    it('changes the story link through the store', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 200,
            json: async () => ({ data: workPackage({ story: body.story ? { slug: body.story, title: 'Signup' } : null }) }),
        }));
        global.fetch = mockApi({ index: [workPackage()], onPatch });
        const wrapper = mount(WorkPackageList, mountOpts());
        await flushPromises();

        const select = wrapper.find('select[name="story"]');
        expect(select.findAll('option').map((o) => o.element.value)).toEqual(['', '41-login', '42-signup']);
        await select.setValue('42-signup');
        await flushPromises();

        expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/week-40/work-packages/3', { story: '42-signup' });

        await select.setValue('');
        await flushPromises();
        expect(onPatch).toHaveBeenLastCalledWith('/api/projects/kopplr-werkt/sprints/week-40/work-packages/3', { story: null });
    });

    it('shows the story read-only when the viewer cannot edit', async () => {
        global.fetch = mockApi({ index: [workPackage({ story: { slug: '41-login', title: 'Login' }, can: { update: false } })] });
        const wrapper = mount(WorkPackageList, mountOpts());
        await flushPromises();

        expect(wrapper.find('select[name="story"]').exists()).toBe(false);
        expect(wrapper.find('.work-package').text()).toContain('Login');
    });

    it('shows an error and resets the select when a change is refused', async () => {
        const onPatch = vi.fn(async () => ({ ok: false, status: 422, json: async () => ({ errors: { story: ['nope'] } }) }));
        global.fetch = mockApi({ index: [workPackage()], onPatch });
        const wrapper = mount(WorkPackageList, mountOpts());
        await flushPromises();

        await wrapper.find('select[name="story"]').setValue('41-login');
        await flushPromises();

        expect(wrapper.text()).toContain('Could not change the story');
        expect(wrapper.find('select[name="story"]').element.value).toBe('');
    });
});
