import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SprintBacklog from '../SprintBacklog.vue';

const routerLinkStub = { 'router-link': { props: ['to'], template: '<a :href="to"><slot /></a>' } };

function workPackage(overrides = {}) {
    return {
        id: 3,
        position: 1,
        text: 'Build the form',
        status: 'open',
        story: null,
        assignee: null,
        can: { update: true },
        ...overrides,
    };
}

const login = { slug: '41-login', title: 'Login' };
const signup = { slug: '42-signup', title: 'Signup' };

// Answer the work-package GET with `index`; PATCHes go to `onPatch`.
function mockApi({ index = [], onPatch } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET') return { ok: true, status: 200, json: async () => ({ data: index }) };
        return onPatch(url, opts.body ? JSON.parse(opts.body) : {});
    });
}

function mountBacklog(props = {}) {
    return mount(SprintBacklog, {
        props: {
            slug: 'kopplr-werkt',
            sprintSlug: 'week-40',
            stories: [
                { ...login, status: 'in_sprint' },
                { ...signup, status: 'in_sprint' },
            ],
            canAccept: true,
            definitionOfDone: [],
            ...props,
        },
        global: { stubs: routerLinkStub },
    });
}

const group = (wrapper, title) => wrapper.findAll('.sprint-backlog__story').find((g) => g.find('.sprint-backlog__title').text() === title);
const button = (scope, label) => scope.findAll('button').find((b) => b.text() === label);

describe('SprintBacklog.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('nests each work package under its story with the story progress', async () => {
        global.fetch = mockApi({ index: [
            workPackage({ id: 1, text: 'Form', status: 'done', story: login }),
            workPackage({ id: 2, text: 'API', status: 'in_progress', story: login, assignee: { id: 5, name: 'Ada' } }),
            workPackage({ id: 3, text: 'Page', story: signup }),
        ] });
        const wrapper = mountBacklog();
        await flushPromises();

        const loginGroup = group(wrapper, 'Login');
        expect(loginGroup.text()).toContain('1 of 2 done');
        expect(loginGroup.findAll('.sprint-backlog__package').map((r) => r.find('.sprint-backlog__text').text())).toEqual(['Form', 'API']);
        expect(loginGroup.text()).toContain('In progress · Ada');
        expect(group(wrapper, 'Signup').text()).toContain('0 of 1 done');
        expect(wrapper.find('.sprint-backlog').text()).toContain('1 of 3 work packages done');
    });

    it('gathers work packages without a story in their own group', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 4, text: 'Chore' })] });
        const wrapper = mountBacklog();
        await flushPromises();

        const loose = group(wrapper, 'Not linked to a story');
        expect(loose.text()).toContain('Chore');
        expect(loose.text()).toContain('Open · Unassigned');
    });

    it('offers Accept, highlighted, only on a story whose work packages are all done', async () => {
        global.fetch = mockApi({ index: [
            workPackage({ id: 1, status: 'done', story: login }),
            workPackage({ id: 2, status: 'open', story: signup }),
        ] });
        const wrapper = mountBacklog();
        await flushPromises();

        const accept = button(group(wrapper, 'Login'), 'Accept');
        expect(accept.classes()).toContain('btn--primary');
        expect(group(wrapper, 'Login').classes()).toContain('sprint-backlog__story--ready');
        expect(button(group(wrapper, 'Signup'), 'Accept')).toBeUndefined();
    });

    it('ends every story head with a same-width status pill, after any Accept', async () => {
        global.fetch = mockApi({ index: [
            workPackage({ id: 1, status: 'done', story: login }),
            workPackage({ id: 2, status: 'open', story: signup }),
            workPackage({ id: 3, status: 'open', story: null }),
        ] });
        const wrapper = mountBacklog();
        await flushPromises();

        const heads = wrapper.findAll('.sprint-backlog__head');
        expect(heads.length).toBe(3);
        for (const head of heads) {
            const last = head.element.lastElementChild;
            expect(last.classList.contains('badge')).toBe(true);
            expect(last.classList.contains('badge--fixed')).toBe(true);
        }
        expect(group(wrapper, 'Login').find('.badge--fixed').text()).toBe('1 of 1 done');
    });

    it('offers no Accept to a viewer who may not accept, nor on a story already done', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 1, status: 'done', story: login })] });
        const wrapper = mountBacklog({ canAccept: false });
        await flushPromises();
        expect(button(group(wrapper, 'Login'), 'Accept')).toBeUndefined();

        const done = mountBacklog({ stories: [{ ...login, status: 'done' }] });
        await flushPromises();
        expect(button(group(done, 'Login'), 'Accept')).toBeUndefined();
        expect(group(done, 'Login').text()).toContain('Done');
    });

    it('accepts through the Definition of Done check and reports the accepted story', async () => {
        const onPatch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: { ...login, status: 'done' } }) }));
        global.fetch = mockApi({ index: [workPackage({ id: 1, status: 'done', story: login })], onPatch });
        const wrapper = mountBacklog({ definitionOfDone: ['Tests pass'] });
        await flushPromises();

        await button(group(wrapper, 'Login'), 'Accept').trigger('click');
        const dialog = wrapper.find('[role="dialog"]');
        expect(dialog.text()).toContain('Tests pass');
        expect(onPatch).not.toHaveBeenCalled();

        await dialog.find('input[type="checkbox"]').setValue(true);
        await button(dialog, 'Accept').trigger('click');
        await flushPromises();

        expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/stories/41-login/accept', {});
        expect(wrapper.emitted('accepted')[0][0]).toMatchObject({ slug: '41-login', status: 'done' });
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });

    it('keeps the dialog open with the refusal when accepting fails', async () => {
        const onPatch = vi.fn(async () => ({ ok: false, status: 403, json: async () => ({ message: 'no' }) }));
        global.fetch = mockApi({ index: [workPackage({ id: 1, status: 'done', story: login })], onPatch });
        const wrapper = mountBacklog();
        await flushPromises();

        await button(group(wrapper, 'Login'), 'Accept').trigger('click');
        await button(wrapper.find('[role="dialog"]'), 'Accept').trigger('click');
        await flushPromises();

        expect(wrapper.find('[role="dialog"] [role="alert"]').text()).toBe('Could not accept the story. Please try again.');
        expect(wrapper.emitted('accepted')).toBeUndefined();
    });

    it('moves a work package to another story of the sprint', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 200, json: async () => ({ data: workPackage({ id: 4, text: 'Chore', story: body.story ? signup : null }) }),
        }));
        global.fetch = mockApi({ index: [workPackage({ id: 4, text: 'Chore' })], onPatch });
        const wrapper = mountBacklog();
        await flushPromises();

        const select = group(wrapper, 'Not linked to a story').find('select[name="story"]');
        expect(select.findAll('option').map((o) => o.element.value)).toEqual(['', '41-login', '42-signup']);
        await select.setValue('42-signup');
        await flushPromises();

        expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/week-40/work-packages/4', { story: '42-signup' });
        expect(group(wrapper, 'Signup').text()).toContain('Chore');
    });

    it('says so when the sprint has no stories and no work packages', async () => {
        global.fetch = mockApi({ index: [] });
        const wrapper = mountBacklog({ stories: [] });
        await flushPromises();

        expect(wrapper.text()).toContain('No stories or work packages yet.');
    });
});
