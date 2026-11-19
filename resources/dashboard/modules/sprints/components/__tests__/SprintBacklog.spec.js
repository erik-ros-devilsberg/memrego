import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SprintBacklog from '../SprintBacklog.vue';
import { useLiveEventsStore } from '../../../../modules/live/stores/liveEvents.js';
import { useStoriesStore } from '../../../stories/stores/stories.js';
import { useSprintsStore } from '../../stores/sprints.js';
import { useWorkPackagesStore } from '../../stores/workPackages.js';

const routerLinkStub = { 'router-link': { props: ['to'], template: '<a :href="to"><slot /></a>' } };

function workPackage(overrides = {}) {
    return {
        id: 3,
        sprint_id: 40,
        position: 1,
        title: 'Build the form',
        checklist: [],
        comment_count: 0,
        status: 'open',
        story: null,
        assignee: null,
        can: { update: true },
        ...overrides,
    };
}

const login = { id: 41, slug: '41-login', title: 'Login', description: 'People sign in.', acceptance_criteria: ['A form', 'An error'] };
const signup = { slug: '42-signup', title: 'Signup' };

// Answer the work-package GET with `index`; PATCHes go to `onPatch`.
function mockApi({ index = [], onPatch, canCreate = false } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET') return { ok: true, status: 200, json: async () => ({ data: index, meta: { can_create: canCreate } }) };
        return onPatch(url, opts.body ? JSON.parse(opts.body) : {});
    });
}

// Before the backlog mounts, the layout selects the project (its stores) and
// the sprint page holds the sprint and loads its work packages once.
function mountBacklog(props = {}) {
    const sprintSlug = props.sprintSlug ?? 'week-40';
    useStoriesStore().project = 'kopplr-werkt';
    useSprintsStore().project = 'kopplr-werkt';
    useSprintsStore().apply({ id: Number(sprintSlug.split('-')[1]), slug: sprintSlug, stories: [] });
    useWorkPackagesStore().load('kopplr-werkt', sprintSlug);
    return mount(SprintBacklog, {
        props: {
            slug: 'kopplr-werkt',
            sprintSlug,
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

// A head's main part is the title with the slug under it; the title is its first line.
const group = (wrapper, title) => wrapper.findAll('[data-story-group]').find((g) => g.find('[data-story-head] .row__main > :first-child').text() === title);
const head = (wrapper, title) => group(wrapper, title).get('[data-story-head]');
const isOpen = (wrapper, title) => group(wrapper, title).classes('fold--open') && group(wrapper, title).get('.fold__body').isVisible();
const button = (scope, label) => scope.findAll('button').find((b) => b.text() === label);
const addRow = (scope) => scope.find('[data-add-row]');
const tab = (scope, label) => scope.findAll('[role="tab"]').find((t) => t.text().startsWith(label));
const details = (wrapper, title) => tab(group(wrapper, title), 'Details').trigger('click');

describe('SprintBacklog.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('nests each work package under its story with the story progress', async () => {
        global.fetch = mockApi({ index: [
            workPackage({ id: 1, title: 'Form', status: 'done', story: login }),
            workPackage({ id: 2, title: 'API', status: 'in_progress', story: login, assignee: { id: 5, name: 'Ada' } }),
            workPackage({ id: 3, title: 'Page', story: signup }),
        ] });
        const wrapper = mountBacklog();
        await flushPromises();

        const loginGroup = group(wrapper, 'Login');
        expect(loginGroup.text()).toContain('1 of 2 done');
        expect(loginGroup.findAll('[data-work-package]').map((r) => r.find('[data-title]').text())).toEqual(['Form', 'API']);
        expect(loginGroup.text()).toContain('In progress · Ada');
        expect(group(wrapper, 'Signup').text()).toContain('0 of 1 done');
        expect(group(wrapper, 'Signup').text()).toContain('Page');
        expect(wrapper.find('[data-backlog]').text()).toContain('1 of 3 work packages done');
    });

    it('shows each story as two tabs: its details first, its work packages selected', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 1, title: 'Form', story: login })] });
        const wrapper = mountBacklog();
        await flushPromises();

        const loginGroup = () => group(wrapper, 'Login');
        expect(loginGroup().find('[data-story-head] .row__main').element.tagName).not.toBe('BUTTON');
        expect(loginGroup().findAll('[role="tab"]').map((t) => t.text())).toEqual(['Details', 'Work packages 1']);
        expect(tab(loginGroup(), 'Work packages').attributes('aria-selected')).toBe('true');
        expect(loginGroup().text()).toContain('Form');
        expect(loginGroup().text()).not.toContain('People sign in.');

        await details(wrapper, 'Login');
        expect(tab(loginGroup(), 'Details').attributes('aria-selected')).toBe('true');
        expect(loginGroup().text()).not.toContain('Form');
        expect(loginGroup().text()).toContain('People sign in.');
        expect(loginGroup().findAll('[data-criteria] li').map((li) => li.text())).toEqual(['A form', 'An error']);
        expect(loginGroup().find('a[href="/projects/kopplr-werkt/stories/41-login"]').text()).toBe('Open story');
        // The other stories stay on their work packages.
        expect(tab(group(wrapper, 'Signup'), 'Work packages').attributes('aria-selected')).toBe('true');

        await tab(loginGroup(), 'Work packages').trigger('click');
        expect(loginGroup().text()).toContain('Form');
        expect(loginGroup().text()).not.toContain('People sign in.');
    });

    it('remembers the open story of this sprint for the session', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 1, title: 'Form', story: login }), workPackage({ id: 3, title: 'Page', story: signup })] });
        const first = mountBacklog();
        await flushPromises();
        await head(first, 'Signup').trigger('click');
        first.unmount();

        const again = mountBacklog();
        await flushPromises();
        expect(isOpen(again, 'Signup')).toBe(true);
        expect(isOpen(again, 'Login')).toBe(false);

        const other = mountBacklog({ sprintSlug: 'week-41' });
        await flushPromises();
        expect(isOpen(other, 'Signup')).toBe(false);
    });

    it('shows the story slug under its title, and nothing on the loose group', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 4, title: 'Chore' })] });
        const wrapper = mountBacklog({ stories: [{ ...login, status: 'in_sprint' }] });
        await flushPromises();

        expect(head(wrapper, 'Login').get('.row__slug').text()).toBe(login.slug);
        expect(head(wrapper, 'Not linked to a story').find('.row__slug').exists()).toBe(false);
    });

    it('gathers work packages without a story in their own group', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 4, title: 'Chore' })] });
        const wrapper = mountBacklog();
        await flushPromises();

        const loose = group(wrapper, 'Not linked to a story');
        expect(loose.text()).toContain('Chore');
        expect(loose.text()).toContain('Open · Unassigned');
    });

    it('offers Accept (plain; the row is marked ready) only on a story whose work packages are all done', async () => {
        global.fetch = mockApi({ index: [
            workPackage({ id: 1, status: 'done', story: login }),
            workPackage({ id: 2, status: 'open', story: signup }),
        ] });
        const wrapper = mountBacklog();
        await flushPromises();

        const accept = button(group(wrapper, 'Login'), 'Accept');
        expect(accept.classes()).not.toContain('btn--primary');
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

    it('accepts through the Definition of Done check; the stories store takes the accepted story', async () => {
        const onPatch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: { ...login, status: 'done' } }) }));
        global.fetch = mockApi({ index: [workPackage({ id: 1, status: 'done', story: login })], onPatch });
        const wrapper = mountBacklog({ definitionOfDone: ['Tests pass'] });
        await flushPromises();

        await button(group(wrapper, 'Login'), 'Accept').trigger('click');
        const dialog = wrapper.find('[role="dialog"]');
        expect(dialog.text()).toContain('Tests pass');
        expect(dialog.text()).toContain('A form');
        expect(onPatch).not.toHaveBeenCalled();

        for (const box of dialog.findAll('input[type="checkbox"]')) {
            await box.setValue(true);
        }
        await button(dialog, 'Accept').trigger('click');
        await flushPromises();

        expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/stories/41-login/accept', { criteria: [true, true], definition_of_done: [true] });
        expect(useStoriesStore().find(41).status).toBe('done');
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });

    it('keeps the dialog open with the refusal when accepting fails', async () => {
        const onPatch = vi.fn(async () => ({ ok: false, status: 403, json: async () => ({ message: 'no' }) }));
        global.fetch = mockApi({ index: [workPackage({ id: 1, status: 'done', story: login })], onPatch });
        const wrapper = mountBacklog();
        await flushPromises();

        await button(group(wrapper, 'Login'), 'Accept').trigger('click');
        for (const box of wrapper.find('[role="dialog"]').findAll('input[type="checkbox"]')) {
            await box.setValue(true);
        }
        await button(wrapper.find('[role="dialog"]'), 'Accept').trigger('click');
        await flushPromises();

        expect(wrapper.find('[role="dialog"] [role="alert"]').text()).toBe('Could not accept the story. Please try again.');
        expect(useStoriesStore().find(41)).toBeNull();
    });

    it('shows plain work package rows in a running sprint, with no story select', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 4, title: 'Chore' }), workPackage({ id: 5, story: login })] });
        const wrapper = mountBacklog();
        await flushPromises();

        expect(wrapper.find('select').exists()).toBe(false);
        expect(wrapper.find('[aria-label^="Move"]').exists()).toBe(false);
    });

    it('moves a work package to another story of a proposed sprint, behind a row action', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 200, json: async () => ({ data: workPackage({ id: 4, title: 'Chore', story: body.story ? signup : null }) }),
        }));
        global.fetch = mockApi({ index: [workPackage({ id: 4, title: 'Chore' })], onPatch });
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
        expect(group(wrapper, 'Signup').text()).toContain('Chore');
    });

    it('adds a work package to the open story through the work package dialog', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 201, json: async () => ({ data: workPackage({ id: 9, title: body.title, story: login }) }),
        }));
        global.fetch = mockApi({ index: [], onPatch, canCreate: true });
        const wrapper = mountBacklog();
        await flushPromises();

        await addRow(group(wrapper, 'Login')).trigger('click');
        expect(useWorkPackagesStore().dialog).toEqual({ id: null, story: '41-login' });
        const dialog = wrapper.get('[role="dialog"]');
        await dialog.get('input[name="title"]').setValue('Write the tests');
        await dialog.get('form').trigger('submit');
        await flushPromises();

        expect(onPatch).toHaveBeenCalledWith('/api/projects/kopplr-werkt/sprints/week-40/work-packages', {
            title: 'Write the tests', description: null, module: null, checklist: [], story: '41-login',
        });
        expect(group(wrapper, 'Login').text()).toContain('Write the tests');
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });

    it('pages a story with many work packages, ten at a time', async () => {
        const index = Array.from({ length: 12 }, (_, i) => workPackage({ id: i + 1, position: i + 1, title: `WP ${i + 1}`, story: login }));
        global.fetch = mockApi({ index });
        const wrapper = mountBacklog();
        await flushPromises();

        const loginGroup = () => group(wrapper, 'Login');
        expect(loginGroup().findAll('[data-work-package]')).toHaveLength(10);
        expect(loginGroup().text()).toContain('1–10 of 12');
        expect(loginGroup().find('button[aria-label="Previous page"]').exists()).toBe(false);

        await loginGroup().get('button[aria-label="Next page"]').trigger('click');
        expect(loginGroup().findAll('[data-work-package]').map((w) => w.get('[data-title]').text())).toEqual(['WP 11', 'WP 12']);
        expect(loginGroup().text()).toContain('11–12 of 12');
    });

    it('offers no add to a viewer who may not add work packages', async () => {
        global.fetch = mockApi({ index: [], canCreate: false });
        const wrapper = mountBacklog();
        await flushPromises();

        expect(wrapper.find('[aria-label^="Add a work package"]').exists()).toBe(false);
        expect(wrapper.find('[data-add-row]').exists()).toBe(false);
    });

    it('says so when the sprint has no stories and no work packages', async () => {
        global.fetch = mockApi({ index: [] });
        const wrapper = mountBacklog({ stories: [] });
        await flushPromises();

        expect(wrapper.text()).toContain('No stories or work packages yet.');
    });
});

describe('SprintBacklog.vue add from the top', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('opens the work package dialog unlinked, with the sprint stories to choose from', async () => {
        const onPatch = vi.fn(async (url, body) => ({
            ok: true, status: 201, json: async () => ({ data: workPackage({ id: 9, title: body.title, story: body.story ? { slug: body.story, title: 'Signup' } : null }) }),
        }));
        global.fetch = mockApi({ canCreate: true, onPatch });
        const wrapper = mountBacklog();
        await flushPromises();

        await wrapper.get('[data-backlog] > .title-row button[aria-label="Add a work package"]').trigger('click');
        const dialog = wrapper.get('[role="dialog"]');
        await dialog.get('input[name="title"]').setValue('Wire the API');
        expect(dialog.findAll('select[name="story"] option').map((o) => o.text())).toEqual(['Not linked to a story', 'Login', 'Signup']);
        await dialog.get('select[name="story"]').setValue('42-signup');
        await dialog.get('form').trigger('submit');
        await flushPromises();

        expect(onPatch).toHaveBeenCalledWith(expect.stringMatching(/\/work-packages$/), expect.objectContaining({ title: 'Wire the API', story: '42-signup' }));
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });

    it('offers no add for someone who may not create', async () => {
        global.fetch = mockApi({ canCreate: false });
        const wrapper = mountBacklog();
        await flushPromises();

        expect(wrapper.find('[data-backlog] > .title-row button[aria-label="Add a work package"]').exists()).toBe(false);
    });
});

// A story is the same record on its own page; it is edited there, not here.
describe('SprintBacklog.vue story text is read-only', () => {
    afterEach(() => vi.restoreAllMocks());

    it('shows the description and criteria with no pen, and links to the story to edit it', async () => {
        global.fetch = mockApi({});
        const wrapper = mountBacklog();
        await flushPromises();
        await details(wrapper, 'Login');

        expect(group(wrapper, 'Login').find('button[aria-label^="Edit"]').exists()).toBe(false);
        expect(group(wrapper, 'Login').find('textarea').exists()).toBe(false);
        expect(group(wrapper, 'Login').find('a[href="/projects/kopplr-werkt/stories/41-login"]').exists()).toBe(true);
    });
});

describe('SprintBacklog.vue folds', () => {
    afterEach(() => vi.restoreAllMocks());

    async function backlog() {
        global.fetch = mockApi({ index: [workPackage({ id: 1, status: 'done', story: login })] });
        const wrapper = mountBacklog();
        await flushPromises();
        return wrapper;
    }

    it('shows only the story titles at first: every story is folded', async () => {
        const wrapper = await backlog();

        expect(isOpen(wrapper, 'Login')).toBe(false);
        expect(isOpen(wrapper, 'Signup')).toBe(false);
    });

    it('opens a story from its head and closes the one open before', async () => {
        const wrapper = await backlog();

        await head(wrapper, 'Login').trigger('click');
        expect(isOpen(wrapper, 'Login')).toBe(true);
        expect(head(wrapper, 'Login').attributes('aria-expanded')).toBe('true');

        await head(wrapper, 'Signup').trigger('click');
        expect(isOpen(wrapper, 'Signup')).toBe(true);
        expect(isOpen(wrapper, 'Login')).toBe(false);
    });

    it('closes an open story when its head is clicked again', async () => {
        const wrapper = await backlog();

        await head(wrapper, 'Login').trigger('click');
        await head(wrapper, 'Login').trigger('click');

        expect(isOpen(wrapper, 'Login')).toBe(false);
    });

    it('opens from the keyboard too', async () => {
        const wrapper = await backlog();

        await head(wrapper, 'Login').trigger('keydown', { key: 'Enter' });

        expect(isOpen(wrapper, 'Login')).toBe(true);
    });

    it('does not fold when Accept in the head is clicked', async () => {
        const wrapper = await backlog();

        await button(head(wrapper, 'Login'), 'Accept').trigger('click');

        expect(isOpen(wrapper, 'Login')).toBe(false);
    });

    it('makes the whole head the click target, with the title at body weight', async () => {
        const wrapper = await backlog();

        expect(head(wrapper, 'Login').classes()).toContain('row--link');
        expect(head(wrapper, 'Login').find('.row__title').exists()).toBe(false);
    });
});

describe('SprintBacklog.vue layout', () => {
    afterEach(() => vi.restoreAllMocks());

    it('is a centred list column, not the full width of the page', async () => {
        global.fetch = mockApi({});
        const wrapper = mountBacklog();
        await flushPromises();

        expect(wrapper.get('[data-backlog]').classes()).toContain('list-page');
    });

    it('ends the work packages with an add row in place of a + by the tabs', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 1, title: 'Form', story: login })], canCreate: true });
        const wrapper = mountBacklog();
        await flushPromises();

        const loginGroup = () => group(wrapper, 'Login');
        expect(loginGroup().find('button[aria-label^="Add a work package"]').exists()).toBe(false);
        const items = loginGroup().findAll('.rows > li');
        expect(items.at(-1).find('[data-add-row]').exists()).toBe(true);
        expect(addRow(loginGroup()).text()).toBe('Add a work package');

        await details(wrapper, 'Login');
        expect(addRow(loginGroup()).exists()).toBe(false);
    });

    it('offers the add row on a story with no work packages yet', async () => {
        global.fetch = mockApi({ index: [], canCreate: true });
        const wrapper = mountBacklog();
        await flushPromises();

        expect(addRow(group(wrapper, 'Login')).exists()).toBe(true);
    });

    it('gives a group without a story only its work packages tab', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 4, title: 'Chore' })] });
        const wrapper = mountBacklog();
        await flushPromises();

        expect(group(wrapper, 'Not linked to a story').findAll('[role="tab"]').map((t) => t.text())).toEqual(['Work packages 1']);
    });

    it('keeps the story head to its title and its status: no pen there', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 1, status: 'done', story: login })] });
        const wrapper = mountBacklog();
        await flushPromises();

        for (const head of wrapper.findAll('[data-story-head]')) {
            expect(head.find('button[aria-label^="Edit"]').exists()).toBe(false);
        }
    });
});

describe('SprintBacklog.vue changed work', () => {
    afterEach(() => vi.restoreAllMocks());

    const head = (wrapper, title) => wrapper.findAll('[data-story-head]').find((h) => h.text().includes(title));

    it('tints a closed story whose work package changed, not the open one, until that work package is clicked', async () => {
        global.fetch = mockApi({ index: [workPackage({ id: 1, title: 'Form', story: login })] });
        const wrapper = mountBacklog();
        await flushPromises();

        useLiveEventsStore().receive({ project: 'kopplr-werkt', messages: ['x'], changes: [{ type: 'work_package', id: 1, sprint: 'week-40', story: '41-login', deleted: false }] });
        await flushPromises();
        expect(head(wrapper, 'Login').classes()).toContain('row--changed');
        expect(head(wrapper, 'Signup').classes()).not.toContain('row--changed');

        await head(wrapper, 'Login').trigger('click');
        expect(head(wrapper, 'Login').classes()).not.toContain('row--changed');

        await wrapper.get('[data-work-package]').trigger('click');
        await head(wrapper, 'Login').trigger('click');
        expect(head(wrapper, 'Login').classes()).not.toContain('row--changed');
    });
});
