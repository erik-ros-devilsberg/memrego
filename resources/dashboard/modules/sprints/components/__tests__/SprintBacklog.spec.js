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

const login = { slug: '41-login', title: 'Login', description: 'People sign in.', acceptance_criteria: '- A form\n- An error' };
const signup = { slug: '42-signup', title: 'Signup' };

// Answer the work-package GET with `index`; PATCHes go to `onPatch`.
function mockApi({ index = [], onPatch, canCreate = false } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET') return { ok: true, status: 200, json: async () => ({ data: index, meta: { can_create: canCreate } }) };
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

const group = (wrapper, title) => wrapper.findAll('[data-story-group]').find((g) => g.find('.row__title').text() === title);
const button = (scope, label) => scope.findAll('button').find((b) => b.text() === label);
const open = (wrapper, title) => group(wrapper, title).find('.row__title').trigger('click');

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
        await open(wrapper, 'Login');

        const loginGroup = group(wrapper, 'Login');
        expect(loginGroup.text()).toContain('1 of 2 done');
        expect(loginGroup.findAll('[data-work-package]').map((r) => r.find('[data-text]').text())).toEqual(['Form', 'API']);
        expect(loginGroup.text()).toContain('In progress · Ada');
        expect(group(wrapper, 'Signup').text()).toContain('0 of 1 done');
        expect(group(wrapper, 'Signup').text()).not.toContain('Page');
        expect(wrapper.find('[data-backlog]').text()).toContain('1 of 3 work packages done');
    });

    it('folds a story open in place, without leaving the sprint, and closed again', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 1, text: 'Form', story: login })] });
        const wrapper = mountBacklog();
        await flushPromises();

        const title = group(wrapper, 'Login').find('.row__title');
        expect(title.element.tagName).toBe('BUTTON');
        expect(title.attributes('aria-expanded')).toBe('false');
        expect(group(wrapper, 'Login').text()).not.toContain('People sign in.');
        expect(wrapper.find('a[href*="/stories/"]').exists()).toBe(false);

        await title.trigger('click');
        const loginGroup = group(wrapper, 'Login');
        expect(title.attributes('aria-expanded')).toBe('true');
        expect(loginGroup.classes()).toContain('fold--open');
        expect(loginGroup.text()).toContain('People sign in.');
        expect(loginGroup.findAll('[data-criteria] li').map((li) => li.text())).toEqual(['A form', 'An error']);
        expect(loginGroup.text()).toContain('Form');
        expect(loginGroup.find('.fold__body a[href="/projects/kopplr-werkt/stories/41-login"]').text()).toBe('Open story');

        await loginGroup.find('.fold__body').trigger('click');
        expect(group(wrapper, 'Login').text()).not.toContain('People sign in.');

        await title.trigger('click');
        await title.trigger('click');
        expect(title.attributes('aria-expanded')).toBe('false');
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
        expect(group(wrapper, 'Login').find('[data-story-head]').classes()).toContain('row--ready');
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

        const heads = wrapper.findAll('[data-story-head]');
        expect(heads.length).toBe(3);
        for (const head of heads) {
            const last = head.element.lastElementChild;
            expect(last.classList.contains('badge')).toBe(true);
            expect(last.classList.contains('badge--fixed')).toBe(true);
        }
        expect(group(wrapper, 'Login').find('.badge--fixed').text()).toBe('Ready');
    });

    it('offers no Accept to a viewer who may not accept, nor on a story already done', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 1, status: 'done', story: login })] });
        const wrapper = mountBacklog({ canAccept: false });
        await flushPromises();
        expect(button(group(wrapper, 'Login'), 'Accept')).toBeUndefined();

        const done = mountBacklog({ stories: [{ ...login, status: 'done' }] });
        await flushPromises();
        expect(button(group(done, 'Login'), 'Accept')).toBeUndefined();
        // For someone who may accept, the button stays and says Accepted (disabled), instead of a Done pill.
        const accepted = button(group(done, 'Login'), 'Accepted');
        expect(accepted.attributes('disabled')).toBeDefined();
        expect(group(done, 'Login').find('.badge').exists()).toBe(false);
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

    it('shows plain work package rows in a running sprint, with no story select', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 4, text: 'Chore' }), workPackage({ id: 5, story: login })] });
        const wrapper = mountBacklog();
        await flushPromises();
        await open(wrapper, 'Login');

        expect(wrapper.find('select').exists()).toBe(false);
        expect(wrapper.find('[aria-label^="Move"]').exists()).toBe(false);
    });

    it('moves a work package to another story of a proposed sprint, behind a row action', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 200, json: async () => ({ data: workPackage({ id: 4, text: 'Chore', story: body.story ? signup : null }) }),
        }));
        global.fetch = mockApi({ index: [workPackage({ id: 4, text: 'Chore' })], onPatch });
        const wrapper = mountBacklog({ planning: true, canAccept: false });
        await flushPromises();

        const loose = group(wrapper, 'Not linked to a story');
        expect(loose.find('select').exists()).toBe(false);
        await loose.find('[aria-label="Move Chore to another story"]').trigger('click');
        const select = group(wrapper, 'Not linked to a story').find('select[name="story"]');
        expect(select.findAll('option').map((o) => o.element.value)).toEqual(['', '41-login', '42-signup']);
        await select.setValue('42-signup');
        await flushPromises();

        expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/week-40/work-packages/4', { story: '42-signup' });
        await open(wrapper, 'Signup');
        expect(group(wrapper, 'Signup').text()).toContain('Chore');
    });

    it('adds a work package to the open story', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 201, json: async () => ({ data: workPackage({ id: 9, text: body.text, story: login }) }),
        }));
        global.fetch = mockApi({ index: [], onPatch, canCreate: true });
        const wrapper = mountBacklog();
        await flushPromises();
        await open(wrapper, 'Login');

        await group(wrapper, 'Login').find('[aria-label="Add a work package to Login"]').trigger('click');
        await group(wrapper, 'Login').find('input[name="new-work-package"]').setValue('Write the tests');
        await group(wrapper, 'Login').find('form[data-add]').trigger('submit');
        await flushPromises();

        expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/week-40/work-packages', { text: 'Write the tests', story: '41-login' });
        expect(group(wrapper, 'Login').text()).toContain('Write the tests');
        expect(group(wrapper, 'Login').find('input[name="new-work-package"]').exists()).toBe(false);
    });

    it('offers no add to a viewer who may not add work packages', async () => {
        global.fetch = mockApi({ index: [], canCreate: false });
        const wrapper = mountBacklog();
        await flushPromises();
        await open(wrapper, 'Login');

        expect(wrapper.find('[aria-label^="Add a work package"]').exists()).toBe(false);
    });

    it('says so when the sprint has no stories and no work packages', async () => {
        global.fetch = mockApi({ index: [] });
        const wrapper = mountBacklog({ stories: [] });
        await flushPromises();

        expect(wrapper.text()).toContain('No stories or work packages yet.');
    });
});

describe('SprintBacklog.vue work package header', () => {
    afterEach(() => vi.restoreAllMocks());

    it('heads the open story\'s work packages', async () => {
        global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: [] }) }));
        const wrapper = mountBacklog();
        await flushPromises();
        await open(wrapper, 'Login');

        expect(group(wrapper, 'Login').find('.fold__body h4').text()).toBe('Work packages');
    });
});

describe('SprintBacklog.vue add from the top', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('adds a work package without opening a story, linked to a chosen story or loose', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 201, json: async () => ({ data: workPackage({ id: 9, text: body.text, story: body.story ? { slug: body.story, title: 'Signup' } : null }) }),
        }));
        global.fetch = mockApi({ canCreate: true, onPatch });
        const wrapper = mountBacklog();
        await flushPromises();

        await wrapper.get('[data-backlog] > .title-row button[aria-label="Add a work package"]').trigger('click');
        await wrapper.get('input[name="new-work-package"]').setValue('Wire the API');
        expect(wrapper.findAll('select[name="story"] option').map((o) => o.text())).toEqual(['Not linked to a story', 'Login', 'Signup']);
        await wrapper.get('select[name="story"]').setValue('42-signup');
        await wrapper.get('form[data-add-top]').trigger('submit');
        await flushPromises();

        expect(onPatch).toHaveBeenCalledWith(expect.stringMatching(/\/work-packages$/), { text: 'Wire the API', story: '42-signup' });
        expect(wrapper.find('form[data-add-top]').exists()).toBe(false);
    });

    it('offers no add for someone who may not create', async () => {
        global.fetch = mockApi({ canCreate: false });
        const wrapper = mountBacklog();
        await flushPromises();

        expect(wrapper.find('[data-backlog] > .title-row button[aria-label="Add a work package"]').exists()).toBe(false);
    });
});
