import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import StoryPage from '../StoryPage.vue';
import { useSprintsStore } from '../../../sprints/stores/sprints.js';
import { useStoriesStore } from '../../stores/stories.js';
import { useSubmissionsStore } from '../../../requests/stores/submissions.js';
import { useProjectsStore } from '../../../projects/stores/projects.js';
import CommentThread from '../../../comments/components/CommentThread.vue';
import StoryEditDialog from '../../components/StoryEditDialog.vue';
import StorySprintPicker from '../../components/StorySprintPicker.vue';
import StoryArchiveDialog from '../../components/StoryArchiveDialog.vue';
import SubmissionDetail from '../../../requests/components/SubmissionDetail.vue';
import { stopLive } from '../../../../shared/live.js';
import { useLiveEventsStore } from '../../../live/stores/liveEvents.js';
import { startFakeLive } from '../../../../shared/__tests__/liveFake.js';

function story(overrides = {}) {
    return {
        id: 1,
        slug: '01-first',
        title: 'First story',
        description: 'Why we want it.',
        acceptance_criteria: ['one', 'two'],
        status: 'backlog',
        comment_count: 0,
        created_at: '2026-09-26T10:00:00Z',
        created_by_name: 'Erik',
        sprint: null,
        updated_at: '2026-10-01T10:00:00.000000Z',
        can: { update: true, delete: true },
        ...overrides,
    };
}

function mockApi(show) {
    global.fetch = vi.fn(async (url) => {
        if (url.includes('/comments')) {
            return { ok: true, status: 200, json: async () => ({ data: [] }) };
        }
        if (show === null) {
            return { ok: false, status: 404, json: async () => ({}) };
        }
        return { ok: true, status: 200, json: async () => ({ data: show, requests: [] }) };
    });
}

// The project layout selects the project (its stories store) before the page
// mounts; `rows` are the stories it already holds.
function selectProject(rows = []) {
    useProjectsStore().apply({ id: 1, slug: 'kw', name: 'KW', status: 'active', can: { comment: true } });
    const store = useStoriesStore();
    store.project = 'kw';
    rows.forEach((row) => store.apply(row));
    return store;
}

// The project's requests, as the project layout loads them into the store.
function holdRequests(rows) {
    const store = useSubmissionsStore();
    store.$patch({ project: 'kw', loaded: true });
    rows.forEach((row) => store.apply({ updated_at: '2026-10-01T10:00:00.000000Z', ...row }));
    return store;
}

async function mountPage(data = story()) {
    mockApi(data);
    selectProject();
    const wrapper = mount(StoryPage, {
        props: { slug: 'kw', storySlug: '01-first' },
        global: { stubs: { RouterLink: RouterLinkStub } },
    });
    await flushPromises();
    return wrapper;
}

// The quiet line under the title: status and sprint.
const facts = (wrapper) => wrapper.get('[data-story-when]');
const tabs = (wrapper) => wrapper.findAll('[data-story-bar] [role="tab"]');
const tab = (wrapper, label) => tabs(wrapper).find((t) => t.text().startsWith(label));
// A tab panel is shown with v-show: hidden ones carry display: none.
const shown = (wrapper, key) => !(wrapper.get(`[data-story-panel="${key}"]`).attributes('style') ?? '').includes('display: none');

describe('StoryPage.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('fetches the story once when the store does not hold it yet', async () => {
        await mountPage();
        expect(global.fetch).toHaveBeenCalledWith('/api/projects/kw/stories/01-first', expect.anything());
        expect(useStoriesStore().findBySlug('01-first')).not.toBeNull();
    });

    it('reads the description as text and the criteria as a list, with no preview boxes', async () => {
        const wrapper = await mountPage();

        expect(wrapper.get('h1').text()).toBe('First story');
        expect(wrapper.text()).toContain('Why we want it.');
        expect(wrapper.findAll('[aria-label="Acceptance criteria"] li').map((li) => li.text())).toEqual(['one', 'two']);
        // The only text box on the page is the comment box.
        expect(wrapper.findAll('textarea').map((t) => t.attributes('aria-label'))).toEqual(['Add a comment']);
    });

    it('says under the title where the story stands, with no votes', async () => {
        const wrapper = await mountPage(story({ status: 'in_sprint', sprint: { slug: 'next', name: 'Next sprint', status: 'proposed' } }));
        const line = facts(wrapper);

        expect(line.text()).toContain('In sprint');
        expect(line.text()).toContain('Next sprint');
        const sprintLink = line.findAllComponents(RouterLinkStub).find((l) => l.text() === 'Next sprint');
        expect(sprintLink.props('to')).toBe('/projects/kw/sprints/next');
        expect(wrapper.find('.vote-control').exists()).toBe(false);
    });

    it('keeps the title to the title, and leads the line under it with the slug', async () => {
        const wrapper = await mountPage();

        expect(wrapper.get('[data-title] h1').text()).toBe('First story');
        const line = facts(wrapper);
        expect(line.get('.row__slug').text()).toBe('01-first');
        expect(line.text()).toMatch(/^01-first · /);
    });

    it('says who created the story at the foot of the details, without repeating the slug', async () => {
        const wrapper = await mountPage();

        const line = wrapper.get('[data-story-facts]');
        expect(line.find('.row__slug').exists()).toBe(false);
        expect(line.text()).toMatch(/^created /);
        expect(line.text()).toContain('by Erik');
    });

    it('names a deleted creator as Deleted user', async () => {
        const wrapper = await mountPage(story({ created_by_name: null }));

        expect(wrapper.get('[data-story-facts]').text()).toContain('by Deleted user');
    });

    it('starts with a breadcrumb back to the stories', async () => {
        const wrapper = await mountPage();
        const crumb = wrapper.get('nav.breadcrumb');

        expect(crumb.getComponent(RouterLinkStub).props('to')).toBe('/projects/kw/stories');
        expect(crumb.get('[aria-current="page"]').text()).toContain('First story');
    });

    it('keeps the title bar to the title and its pen', async () => {
        const wrapper = await mountPage();
        const bar = wrapper.get('[data-title]');

        expect(bar.classes()).toContain('page-bar--title');
        expect(bar.get('button').attributes('aria-label')).toBe('Edit story');
        expect(bar.get('button').classes()).toContain('page-bar__end');
    });

    it('says when the story is not planned', async () => {
        const wrapper = await mountPage();
        expect(facts(wrapper).text()).toContain('Not planned');
    });

    it('lists the requests it answers, from the requests store', async () => {
        holdRequests([
            { id: 4, title: 'Page is hard to read', type: 'feature', status: 'promoted', user_story_id: 1 },
            { id: 5, title: 'Another story\'s', type: 'bug', status: 'promoted', user_story_id: 2 },
        ]);
        const wrapper = await mountPage();
        const panel = wrapper.get('[aria-label="Requests"]');
        expect(panel.text()).not.toContain('Another story');
        const row = panel.get('button[data-request]');

        expect(row.find('.row__title').text()).toBe('Page is hard to read');
        expect(row.find('.row__meta .row__slug').text()).toBe('#4');
        expect(row.text()).toContain('Promoted');
        expect(row.text()).not.toContain('feature');
        // Requests are voted on from the requests page; a story takes no votes.
        expect(panel.find('.vote-control').exists()).toBe(false);
        // The row unfolds on this page: no link away to the requests page.
        expect(panel.findAllComponents(RouterLinkStub)).toHaveLength(0);
    });

    it('unfolds a linked request on the story page, one at a time, and folds it again', async () => {
        holdRequests([
            { id: 4, title: 'Page is hard to read', body: 'The grey is too light.', type: 'feature', status: 'promoted', user_story_id: 1 },
            { id: 6, title: 'Numbers in the backlog', body: 'Show them.', type: 'feature', status: 'promoted', user_story_id: 1 },
        ]);
        const wrapper = await mountPage();
        const row = (title) => wrapper.findAll('[aria-label="Requests"] button[data-request]').find((b) => b.text().includes(title));

        await row('Page is hard').trigger('click');
        expect(row('Page is hard').attributes('aria-expanded')).toBe('true');
        expect(wrapper.findAllComponents(SubmissionDetail)).toHaveLength(1);
        expect(wrapper.get('[aria-label="Requests"]').text()).toContain('The grey is too light.');

        await row('Numbers').trigger('click');
        expect(wrapper.findAllComponents(SubmissionDetail)).toHaveLength(1);
        expect(wrapper.getComponent(SubmissionDetail).props('submission').id).toBe(6);
        expect(row('Page is hard').attributes('aria-expanded')).toBe('false');

        await row('Numbers').trigger('click');
        expect(wrapper.findComponent(SubmissionDetail).exists()).toBe(false);
    });

    it('leaves no request open behind it for the requests page', async () => {
        holdRequests([{ id: 4, title: 'Page is hard to read', type: 'feature', status: 'promoted', user_story_id: 1 }]);
        const wrapper = await mountPage();

        await wrapper.get('[aria-label="Requests"] button[data-request]').trigger('click');
        expect(useSubmissionsStore().openId).toBe(4);
        wrapper.unmount();

        expect(useSubmissionsStore().openId).toBeNull();
    });


    it('opens the edit modal from the pen, for an editor', async () => {
        const wrapper = await mountPage();

        await wrapper.get('button[aria-label="Edit story"]').trigger('click');
        expect(useStoriesStore().dialog).toBe('edit');
        expect(wrapper.findComponent(StoryEditDialog).exists()).toBe(true);
    });

    it('opens the sprint picker and the archive modal from the actions', async () => {
        const wrapper = await mountPage();

        await wrapper.findAll('button').find((b) => b.text() === 'Add to sprint').trigger('click');
        expect(wrapper.findComponent(StorySprintPicker).exists()).toBe(true);

        await wrapper.findAll('button').find((b) => b.text() === 'Archive').trigger('click');
        expect(wrapper.findComponent(StoryArchiveDialog).exists()).toBe(true);
    });

    it('names a planned story\'s sprint on a button that opens it, with a second button to change it', async () => {
        const name = 'A sprint with a name long enough to be cut short';
        const wrapper = await mountPage(story({ sprint: { slug: 'next', name, status: 'proposed' }, status: 'shaping' }));
        const group = wrapper.get('[data-actions] [data-sprint]');

        expect(group.classes()).toContain('segmented');
        const open = group.getComponent(RouterLinkStub);
        expect(open.props('to')).toBe('/projects/kw/sprints/next');
        expect(open.text()).toBe(name);
        // Cut with an ellipsis when long; the full name is in the title.
        expect(open.classes()).toEqual(expect.arrayContaining(['btn', 'btn--label']));
        expect(open.attributes('title')).toBe(name);
        expect(wrapper.findAll('button').some((b) => b.text() === 'Add to sprint')).toBe(false);

        // A link icon, not a second pen beside Edit story.
        const change = group.getComponent({ name: 'IconButton' });
        expect(change.props('label')).toBe('Change sprint');
        expect(change.props('icon')).toBe('link');
        await group.get('button[aria-label="Change sprint"]').trigger('click');
        expect(wrapper.findComponent(StorySprintPicker).exists()).toBe(true);
    });

    it('offers only Add to sprint for a story without one', async () => {
        const wrapper = await mountPage();
        const group = wrapper.get('[data-actions] [data-sprint]');

        expect(group.findAll('button').map((b) => b.text())).toEqual(['Add to sprint']);
        expect(group.findAllComponents(RouterLinkStub)).toHaveLength(0);
    });

    it('still leads to the sprint when the sprint cannot be changed', async () => {
        const wrapper = await mountPage(story({ status: 'done', sprint: { slug: 'old', name: 'Old', status: 'done' } }));
        const group = wrapper.get('[data-actions] [data-sprint]');

        expect(group.getComponent(RouterLinkStub).props('to')).toBe('/projects/kw/sprints/old');
        expect(group.find('button[aria-label="Change sprint"]').exists()).toBe(false);
    });

    it('shows the story as the store holds it: a planned story and a closed picker', async () => {
        const wrapper = await mountPage();
        await wrapper.findAll('button').find((b) => b.text() === 'Add to sprint').trigger('click');

        const store = useStoriesStore();
        store.apply(story({ status: 'shaping', sprint: { slug: 'next', name: 'Next', status: 'proposed' }, updated_at: '2026-10-02T10:00:00.000000Z' }));
        store.show(null);
        await flushPromises();

        expect(facts(wrapper).text()).toContain('Shaping');
        expect(facts(wrapper).text()).toContain('Next');
        expect(wrapper.findComponent(StorySprintPicker).exists()).toBe(false);
    });

    describe('ready for implementation', () => {
        const button = (wrapper, label) => wrapper.findAll('button').find((b) => b.text() === label);
        const answers = (status) => {
            const writes = [];
            global.fetch = vi.fn(async (url, opts = {}) => {
                if (url.includes('/sanctum/')) return { ok: true, status: 204, json: async () => null };
                if (opts.method === 'PATCH') writes.push({ method: opts.method, url, body: JSON.parse(opts.body) });
                return { ok: true, status: 200, json: async () => ({ data: story({ status, updated_at: '2026-10-02T10:00:00.000000Z' }), requests: [] }) };
            });
            return writes;
        };

        it.each(['backlog', 'shaping'])('a product owner marks a %s story ready', async (status) => {
            const wrapper = await mountPage(story({ status }));
            const writes = answers('ready');

            await button(wrapper, 'Mark ready').trigger('click');
            await flushPromises();

            expect(writes).toEqual([{ method: 'PATCH', url: '/api/projects/kw/stories/01-first', body: { status: 'ready' } }]);
            expect(wrapper.find('[data-header]').text()).toContain('Ready for implementation');
            expect(button(wrapper, 'Not ready')).toBeDefined();
            expect(button(wrapper, 'Mark ready')).toBeUndefined();
        });

        it('takes the mark away, back to the backlog', async () => {
            const wrapper = await mountPage(story({ status: 'ready' }));
            const writes = answers('backlog');

            await button(wrapper, 'Not ready').trigger('click');
            await flushPromises();

            expect(writes[0].body).toEqual({ status: 'backlog' });
            expect(button(wrapper, 'Mark ready')).toBeDefined();
        });

        it('says so when it fails', async () => {
            const wrapper = await mountPage(story());
            global.fetch = vi.fn(async (url) => (url.includes('/sanctum/')
                ? { ok: true, status: 204, json: async () => null }
                : { ok: false, status: 500, json: async () => ({}) }));

            await button(wrapper, 'Mark ready').trigger('click');
            await flushPromises();

            expect(wrapper.text()).toContain('Could not save the change.');
        });

        it.each(['in_sprint', 'done', 'archived'])('offers neither on a story that is %s', async (status) => {
            const wrapper = await mountPage(story({ status }));

            expect(button(wrapper, 'Mark ready')).toBeUndefined();
            expect(button(wrapper, 'Not ready')).toBeUndefined();
        });

        it('offers neither to someone who may not edit the story', async () => {
            const wrapper = await mountPage(story({ can: {} }));

            expect(button(wrapper, 'Mark ready')).toBeUndefined();
        });
    });

    it('restores an archived story through the store, and says so when it fails', async () => {
        const wrapper = await mountPage(story({ status: 'archived' }));
        global.fetch = vi.fn(async (url) => (url.includes('/sanctum/')
            ? { ok: true, status: 204, json: async () => null }
            : { ok: false, status: 500, json: async () => ({}) }));

        await wrapper.findAll('button').find((b) => b.text() === 'Restore').trigger('click');
        await flushPromises();

        expect(wrapper.text()).toContain('Could not restore the story.');
    });

    it('a read-only viewer gets no pen and no actions', async () => {
        const wrapper = await mountPage(story({ can: { update: false, delete: false } }));

        expect(wrapper.find('button[aria-label="Edit story"]').exists()).toBe(false);
        expect(wrapper.findAll('button').some((b) => ['Mark ready', 'Add to sprint', 'Archive'].includes(b.text()))).toBe(false);
        expect(wrapper.findComponent(CommentThread).exists()).toBe(true);
    });

    it('an archived story can be brought back to the backlog', async () => {
        const wrapper = await mountPage(story({ status: 'archived' }));
        expect(wrapper.findAll('button').some((b) => b.text() === 'Restore')).toBe(true);
        expect(wrapper.findAll('button').some((b) => b.text() === 'Archive')).toBe(false);
    });

    it('shows no access for a story it cannot load', async () => {
        const wrapper = await mountPage(null);

        expect(wrapper.text()).toContain('No access');
        expect(wrapper.findComponent(CommentThread).exists()).toBe(false);
    });
});

describe('StoryPage.vue tabs', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('opens on the Story tab, then Comments and Requests with their counts', async () => {
        holdRequests([{ id: 4, title: 'Page is hard to read', type: 'feature', status: 'promoted', user_story_id: 1 }]);
        const wrapper = await mountPage();

        // Each count is a pill beside its label.
        expect(tabs(wrapper).map((t) => [t.element.firstChild.textContent.trim(), t.find('.badge--count').exists() ? t.get('.badge--count').text() : null]))
            .toEqual([['Story', null], ['Comments', '0'], ['Requests', '1']]);
        expect(tab(wrapper, 'Story').attributes('aria-selected')).toBe('true');
        expect(shown(wrapper, 'story')).toBe(true);
        expect(shown(wrapper, 'comments')).toBe(false);
        expect(shown(wrapper, 'requests')).toBe(false);
    });

    it('remembers the chosen tab for the session', async () => {
        const first = await mountPage();
        await tab(first, 'Requests').trigger('click');
        first.unmount();

        const again = await mountPage();

        expect(tab(again, 'Requests').attributes('aria-selected')).toBe('true');
        expect(shown(again, 'requests')).toBe(true);
    });

    it('shows one tab at a time', async () => {
        const wrapper = await mountPage();

        await tab(wrapper, 'Comments').trigger('click');
        expect(shown(wrapper, 'comments')).toBe(true);
        expect(shown(wrapper, 'story')).toBe(false);

        await tab(wrapper, 'Requests').trigger('click');
        expect(shown(wrapper, 'requests')).toBe(true);
        expect(shown(wrapper, 'comments')).toBe(false);
    });

    it('holds the description and criteria as white boxes on one grey card', async () => {
        const wrapper = await mountPage();
        const panel = wrapper.get('[data-story-panel="story"]');

        expect(panel.classes()).toContain('card');
        expect(panel.findAll(':scope > .card').map((c) => [c.attributes('aria-label'), c.classes('card--paper')])).toEqual([
            ['Description', true],
            ['Acceptance criteria', true],
        ]);
    });

    it('shows no work packages, also for a story in a running sprint: they belong to the sprint', async () => {
        const wrapper = await mountPage(story({ status: 'in_sprint', sprint: { slug: 'w40', name: 'Week 40', status: 'in_progress' } }));

        expect(wrapper.find('[aria-label="Work packages"]').exists()).toBe(false);
        expect(wrapper.find('button[aria-label="Add a work package"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Work packages');
    });
});

describe('StoryPage.vue linking requests', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    const open = { id: 7, title: 'Make the board calmer', type: 'feature', status: 'new', user_story: null, can: { triage: true } };

    async function mountAs(role, puts = [], { archived = false } = {}) {
        global.fetch = vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (url.includes('/comments')) return { ok: true, status: 200, json: async () => ({ data: [] }) };
            if (method === 'PUT') {
                puts.push({ url, body: JSON.parse(opts.body) });
                return { ok: true, status: 200, json: async () => ({ data: { ...open, status: 'promoted', user_story_id: 1, updated_at: '2026-10-02T10:00:00.000000Z' } }) };
            }
            return { ok: true, status: 200, json: async () => ({ data: story(), requests: [] }) };
        });
        holdRequests([open]);
        selectProject();
        const wrapper = mount(StoryPage, {
            props: { slug: 'kw', storySlug: '01-first' },
            // The project row's `can.update` is the product owner's (an admin's), false once archived.
            global: { stubs: { RouterLink: RouterLinkStub }, provide: { project: { value: { role, can: { update: role === 'product-owner' && !archived } } } } },
            attachTo: document.body,
        });
        await flushPromises();
        return wrapper;
    }

    it('lets a product owner link an open request to the story', async () => {
        const puts = [];
        const wrapper = await mountAs('product-owner', puts);

        await wrapper.get('button[aria-label="Link a request"]').trigger('click');
        await flushPromises();
        const choice = wrapper.findAll('[role="dialog"] button.row').find((b) => b.text().includes('Make the board calmer'));
        expect(choice.find('.row__title').text()).toBe('Make the board calmer');
        expect(choice.find('.row__meta .row__slug').text()).toBe('#7');
        await choice.trigger('click');
        await flushPromises();

        expect(puts).toEqual([{ url: '/api/projects/kw/submissions/7/story', body: { user_story_id: 1 } }]);
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(wrapper.get('[aria-label="Requests"]').text()).toContain('Make the board calmer');
        expect(tab(wrapper, 'Requests').get('.badge--count').text()).toBe('1');
        // The link's response is applied: no list or story refetch.
        expect(global.fetch.mock.calls.filter(([url]) => /\/(submissions|stories\/01-first)$/.test(url))).toHaveLength(1);
    });

    it('offers no link on an archived project, the product owner included', async () => {
        const wrapper = await mountAs('product-owner', [], { archived: true });

        expect(wrapper.find('button[aria-label="Link a request"]').exists()).toBe(false);
    });

    it('shows the linked requests read-only to everyone else', async () => {
        for (const role of ['developer', 'stakeholder']) {
            const wrapper = await mountAs(role);
            expect(wrapper.find('button[aria-label="Link a request"]').exists()).toBe(false);
            wrapper.unmount();
        }
    });
});

describe('StoryPage.vue actions', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('puts its actions in the tab bar, beside the tabs', async () => {
        const wrapper = await mountPage();

        expect(wrapper.get('[data-story-bar]').classes()).toContain('page-bar--tabs');
        expect(wrapper.get('[data-story-bar] [data-actions]').findAll('button').map((b) => b.text())).toEqual(['Mark ready', 'Add to sprint', 'Archive']);
        expect(wrapper.find('[aria-label="Story facts"]').exists()).toBe(false);
    });
});

describe('StoryPage.vue accept', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    const wp = (status) => ({ id: 1, sprint_id: 40, position: 1, title: 'Build it', status, story: { slug: '01-first', title: 'x' }, assignee: null, can: {} });

    // The project's sprints are held (loaded with the project); the sprint's work packages load with the page.
    async function mountFor(data, wpStatus, accepts = [], { workPackagesFail = false } = {}) {
        global.fetch = vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (url.includes('/comments')) return { ok: true, status: 200, json: async () => ({ data: [] }) };
            if (url.endsWith('/work-packages')) {
                return workPackagesFail
                    ? { ok: false, status: 500, json: async () => ({}) }
                    : { ok: true, status: 200, json: async () => ({ data: [wp(wpStatus)], meta: { can_create: false } }) };
            }
            if (method === 'PATCH' && url.endsWith('/accept')) {
                accepts.push(url);
                return { ok: true, status: 200, json: async () => ({ data: { ...data, status: 'done', updated_at: '2026-10-02T10:00:00.000000Z' }, requests: [] }) };
            }
            return { ok: true, status: 200, json: async () => ({ data, requests: [] }) };
        });
        selectProject();
        useSprintsStore().project = 'kw';
        useSprintsStore().apply({ id: 40, slug: 'w40', name: 'Week 40', status: 'in_progress', stories: [] });
        const wrapper = mount(StoryPage, {
            props: { slug: 'kw', storySlug: '01-first' },
            global: { stubs: { RouterLink: RouterLinkStub }, provide: { project: { value: { role: 'product-owner', definition_of_done: [] } } } },
            attachTo: document.body,
        });
        await flushPromises();
        return wrapper;
    }

    const running = (over = {}) => story({ status: 'in_sprint', sprint: { slug: 'w40', name: 'Week 40', status: 'in_progress' }, can: { update: true, delete: true, accept: true }, ...over });
    const acceptButton = (wrapper) => (wrapper.find('[data-actions]').exists() ? wrapper.get('[data-actions]').findAll('button').find((b) => b.text() === 'Accept') : undefined);

    it('offers Accept on a ready story to a product owner, confirms, then reads Accepted', async () => {
        const accepts = [];
        const wrapper = await mountFor(running(), 'done', accepts);

        await acceptButton(wrapper).trigger('click');
        // The story's own criteria come first in the check.
        const boxes = wrapper.get('[role="dialog"]').findAll('input[type="checkbox"]');
        expect(boxes).toHaveLength(2);
        for (const box of boxes) {
            await box.setValue(true);
        }
        await wrapper.get('[role="dialog"]').findAll('button').find((b) => b.text() === 'Accept').trigger('click');
        await flushPromises();

        expect(accepts).toEqual(['/api/projects/kw/stories/01-first/accept']);
        const accepted = wrapper.get('[data-actions]').findAll('button').find((b) => b.text() === 'Accepted');
        expect(accepted.attributes('disabled')).toBeDefined();
    });

    it('offers no Accept while work is open, nor to someone who may not accept', async () => {
        expect(acceptButton(await mountFor(running(), 'open'))).toBeUndefined();
        expect(acceptButton(await mountFor(running({ can: { update: false, delete: false, accept: false } }), 'done'))).toBeUndefined();
    });

    it('offers no Accept until the sprint\'s work packages are held', async () => {
        expect(acceptButton(await mountFor(running(), 'done', [], { workPackagesFail: true }))).toBeUndefined();
    });
});

describe('StoryPage.vue for a viewer who sees no sprints', () => {
    afterEach(() => vi.restoreAllMocks());

    it('leaves the sprint out of the line under the title', async () => {
        mockApi(story({ status: 'in_sprint', sprint: null }));
        selectProject();
        const wrapper = mount(StoryPage, {
            props: { slug: 'kw', storySlug: '01-first' },
            global: { stubs: { RouterLink: RouterLinkStub }, provide: { project: { value: { role: 'stakeholder', can: { view_sprints: false } } } } },
        });
        await flushPromises();

        expect(facts(wrapper).text()).not.toContain('Sprint');
        expect(facts(wrapper).text()).not.toContain('Not planned');
    });
});

describe('StoryPage.vue loading', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    const showFetches = () => global.fetch.mock.calls.filter(([url]) => url.endsWith('/stories/01-first')).length;
    const mountNow = () => mount(StoryPage, {
        props: { slug: 'kw', storySlug: '01-first' },
        global: { stubs: { RouterLink: RouterLinkStub } },
    });

    it('shows a story the store holds at once, and fetches nothing', async () => {
        mockApi(story());
        selectProject([story({ sprint: { slug: 's1', name: 'Sprint one', status: 'in_progress' } })]);

        const wrapper = mountNow();

        expect(wrapper.text()).not.toContain('Loading story');
        expect(wrapper.get('[data-title]').text()).toContain('First story');
        expect(facts(wrapper).text()).toContain('Sprint one');
        await flushPromises();
        expect(showFetches()).toBe(0);
    });

    it('waits for the project\'s requests before counting them', async () => {
        mockApi(story());
        selectProject();
        const wrapper = mountNow();
        await flushPromises();

        expect(tab(wrapper, 'Requests').find('.badge--count').exists()).toBe(false);
        expect(wrapper.get('[data-story-panel="requests"]').text()).toContain('Loading');

        holdRequests([{ id: 4, title: 'Page is hard to read', type: 'feature', status: 'promoted', user_story_id: 1 }]);
        await flushPromises();
        expect(tab(wrapper, 'Requests').get('.badge--count').text()).toBe('1');
    });
});

describe('StoryPage.vue live updates', () => {
    let live;
    beforeEach(() => { live = startFakeLive(); });
    afterEach(() => {
        stopLive();
        vi.restoreAllMocks();
    });

    // A notification listing one change.
    const change = ({ kind = 'story', id = 1, slug = '01-first' } = {}) => ({
        project: 'kw', messages: ['x'], changes: [{ type: kind, id, slug, deleted: false }],
    });

    it('shows a change to this story as soon as the store takes it, without a fetch of its own', async () => {
        const wrapper = await mountPage();
        mockApi(story());

        live.push(change());
        useStoriesStore().apply(story({ title: 'Renamed elsewhere', updated_at: '2026-10-02T10:00:00.000000Z' }));
        await flushPromises();

        expect(wrapper.text()).toContain('Renamed elsewhere');
        expect(global.fetch.mock.calls.some(([url]) => url.endsWith('/stories/01-first'))).toBe(false);
    });

    it('does not refetch the story when a request changes, and shows the changed request from the store', async () => {
        const requests = holdRequests([{ id: 4, title: 'Page is hard to read', type: 'feature', status: 'promoted', user_story_id: 1 }]);
        const wrapper = await mountPage();
        mockApi(story());

        live.push(change({ kind: 'request', id: 4, slug: null }));
        requests.apply({ id: 4, title: 'Page is hard to read', type: 'feature', status: 'done', user_story_id: 1, updated_at: '2026-10-02T10:00:00.000000Z' });
        await flushPromises();

        expect(global.fetch.mock.calls.some(([url]) => url.endsWith('/stories/01-first'))).toBe(false);
        expect(wrapper.get('[aria-label="Requests"]').text()).toContain('Done');
    });

    it('ignores a change to another story', async () => {
        await mountPage();
        mockApi(story());

        live.push(change({ id: 2, slug: '02-other' }));
        await flushPromises();

        expect(global.fetch).not.toHaveBeenCalled();
    });
});

describe('StoryPage.vue changed mark', () => {
    afterEach(() => vi.restoreAllMocks());

    it('counts opening the story as interacting with it', async () => {
        const live = useLiveEventsStore();
        live.receive({ project: 'kw', messages: ['x'], changes: [{ type: 'story', id: 1, slug: '01-first', deleted: false }] });

        await mountPage();

        expect(live.isChanged('kw', 'story:01-first')).toBe(false);
    });
});

// Previous and next story: the list the user came from (the stories store's
// trail) says what comes before and after; a story opened any other way has
// no controls. They sit at the bottom of the page.
describe('StoryPage.vue (previous and next story)', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    const nav = (wrapper) => wrapper.find('[data-story-nav]');
    const control = (wrapper, which) => wrapper.find(`[data-${which}-story]`);

    it('links to the previous and the next story of the list the story was opened from', async () => {
        useStoriesStore().follow('kw', ['00-zero', '01-first', '07-seventh'], '01-first');
        const wrapper = await mountPage();

        const previous = wrapper.getComponent('[data-previous-story]');
        expect(previous.props('to')).toBe('/projects/kw/stories/00-zero');
        expect(previous.attributes('aria-label')).toBe('Previous story');
        const next = wrapper.getComponent('[data-next-story]');
        expect(next.props('to')).toBe('/projects/kw/stories/07-seventh');
        expect(next.attributes('aria-label')).toBe('Next story');

        await next.trigger('click');
        expect(useStoriesStore().trail.at).toBe('07-seventh');
    });

    it('moves the trail back when going to the previous story', async () => {
        useStoriesStore().follow('kw', ['00-zero', '01-first', '07-seventh'], '01-first');
        const wrapper = await mountPage();

        await wrapper.getComponent('[data-previous-story]').trigger('click');
        expect(useStoriesStore().trail.at).toBe('00-zero');
    });

    it('sits at the bottom of the page, after the tab panels', async () => {
        useStoriesStore().follow('kw', ['00-zero', '01-first', '07-seventh'], '01-first');
        const wrapper = await mountPage();

        expect(wrapper.find('[data-title] [data-next-story]').exists()).toBe(false);
        const html = wrapper.html();
        expect(html.indexOf('data-story-nav')).toBeGreaterThan(html.indexOf('data-story-panel="requests"'));
    });

    it('disables next on the last story of that list', async () => {
        useStoriesStore().follow('kw', ['00-zero', '01-first'], '01-first');
        const wrapper = await mountPage();

        expect(control(wrapper, 'next').element.tagName).toBe('BUTTON');
        expect(control(wrapper, 'next').attributes('disabled')).toBeDefined();
        expect(control(wrapper, 'previous').attributes('disabled')).toBeUndefined();
    });

    it('disables previous on the first story of that list', async () => {
        useStoriesStore().follow('kw', ['01-first', '07-seventh'], '01-first');
        const wrapper = await mountPage();

        expect(control(wrapper, 'previous').element.tagName).toBe('BUTTON');
        expect(control(wrapper, 'previous').attributes('disabled')).toBeDefined();
        expect(control(wrapper, 'next').attributes('disabled')).toBeUndefined();
    });

    it('shows no controls for a story opened directly, not from the list', async () => {
        const wrapper = await mountPage();
        expect(nav(wrapper).exists()).toBe(false);

        // A trail left at another story does not count either.
        useStoriesStore().follow('kw', ['01-first', '07-seventh'], '07-seventh');
        const again = await mountPage();
        expect(nav(again).exists()).toBe(false);
    });
});
