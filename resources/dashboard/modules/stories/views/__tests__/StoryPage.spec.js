import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import StoryPage from '../StoryPage.vue';
import StoryComments from '../../components/StoryComments.vue';
import StoryEditDialog from '../../components/StoryEditDialog.vue';
import StorySprintPicker from '../../components/StorySprintPicker.vue';
import StoryArchiveDialog from '../../components/StoryArchiveDialog.vue';

function story(overrides = {}) {
    return {
        id: 1,
        slug: '01-first',
        title: 'First story',
        description: 'Why we want it.',
        acceptance_criteria: '- one\n- two',
        status: 'backlog',
        up_votes: 1,
        down_votes: 0,
        my_vote: null,
        comment_count: 0,
        created_at: '2026-09-26T10:00:00Z',
        created_by_name: 'Erik',
        sprint: null,
        requests: [{ id: 4, title: 'Page is hard to read', type: 'feature', status: 'promoted' }],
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
        return { ok: true, status: 200, json: async () => ({ data: show }) };
    });
}

async function mountPage(data = story()) {
    mockApi(data);
    const wrapper = mount(StoryPage, {
        props: { slug: 'kw', storySlug: '01-first' },
        global: { stubs: { RouterLink: RouterLinkStub } },
    });
    await flushPromises();
    return wrapper;
}

const facts = (wrapper) => wrapper.get('[aria-label="Story facts"]');

describe('StoryPage.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('always loads the story fresh, for its sprint and requests', async () => {
        await mountPage();
        expect(global.fetch).toHaveBeenCalledWith('/api/projects/kw/stories/01-first', expect.anything());
    });

    it('reads the description as text and the criteria as a list, with no preview boxes', async () => {
        const wrapper = await mountPage();

        expect(wrapper.get('h2').text()).toBe('First story');
        expect(wrapper.text()).toContain('Why we want it.');
        expect(wrapper.findAll('[aria-label="Acceptance criteria"] li').map((li) => li.text())).toEqual(['one', 'two']);
        // The only text box on the page is the comment box.
        expect(wrapper.findAll('textarea').map((t) => t.attributes('aria-label'))).toEqual(['Add a comment']);
    });

    it('lists the facts on the side', async () => {
        const wrapper = await mountPage(story({ sprint: { slug: 'next', name: 'Next sprint', status: 'proposed' } }));
        const side = facts(wrapper);

        expect(side.text()).toContain('Backlog');
        expect(side.text()).toContain('Next sprint');
        expect(side.text()).toContain('01-first');
        expect(side.text()).toContain('by Erik');
        const sprintLink = side.findAllComponents(RouterLinkStub).find((l) => l.text() === 'Next sprint');
        expect(sprintLink.props('to')).toBe('/projects/kw/sprints/next');
    });

    it('says when the story is not planned', async () => {
        const wrapper = await mountPage();
        expect(facts(wrapper).text()).toContain('Not planned');
    });

    it('links the requests it answers', async () => {
        const wrapper = await mountPage();
        const link = wrapper.findAllComponents(RouterLinkStub).find((l) => l.text().includes('Page is hard to read'));

        expect(link.props('to')).toEqual({ path: '/projects/kw/requests', query: { request: 4 } });
        expect(link.text()).toContain('Promoted');
        expect(link.text()).not.toContain('feature');
    });

    it('has no back link: the Stories menu item sits right above it', async () => {
        const wrapper = await mountPage();
        expect(wrapper.findAllComponents(RouterLinkStub).some((l) => l.text().includes('Stories'))).toBe(false);
    });

    it('opens the edit modal from the pen, for an editor', async () => {
        const wrapper = await mountPage();

        await wrapper.get('button[aria-label="Edit story"]').trigger('click');
        expect(wrapper.findComponent(StoryEditDialog).exists()).toBe(true);
    });

    it('opens the sprint picker and the archive modal from the actions', async () => {
        const wrapper = await mountPage();

        await wrapper.findAll('button').find((b) => b.text() === 'Add to sprint').trigger('click');
        expect(wrapper.findComponent(StorySprintPicker).exists()).toBe(true);

        await wrapper.findAll('button').find((b) => b.text() === 'Archive').trigger('click');
        expect(wrapper.findComponent(StoryArchiveDialog).exists()).toBe(true);
    });

    it('a planned story offers to change its sprint', async () => {
        const wrapper = await mountPage(story({ sprint: { slug: 'next', name: 'Next', status: 'proposed' }, status: 'shaping' }));
        expect(wrapper.findAll('button').some((b) => b.text() === 'Change sprint')).toBe(true);
    });

    it('takes the planned story the picker returns', async () => {
        const wrapper = await mountPage();
        await wrapper.findAll('button').find((b) => b.text() === 'Add to sprint').trigger('click');

        wrapper.findComponent(StorySprintPicker).vm.$emit('saved', story({ status: 'shaping', sprint: { slug: 'next', name: 'Next', status: 'proposed' } }));
        await flushPromises();

        expect(facts(wrapper).text()).toContain('Shaping');
        expect(facts(wrapper).text()).toContain('Next');
        expect(wrapper.findComponent(StorySprintPicker).exists()).toBe(false);
    });

    it('a read-only viewer gets no pen and no actions', async () => {
        const wrapper = await mountPage(story({ can: { update: false, delete: false } }));

        expect(wrapper.find('button[aria-label="Edit story"]').exists()).toBe(false);
        expect(wrapper.findAll('button').some((b) => ['Add to sprint', 'Archive'].includes(b.text()))).toBe(false);
        expect(wrapper.findComponent(StoryComments).exists()).toBe(true);
    });

    it('an archived story can be brought back to the backlog', async () => {
        const wrapper = await mountPage(story({ status: 'archived' }));
        expect(wrapper.findAll('button').some((b) => b.text() === 'Restore')).toBe(true);
        expect(wrapper.findAll('button').some((b) => b.text() === 'Archive')).toBe(false);
    });

    it('shows no access for a story it cannot load', async () => {
        const wrapper = await mountPage(null);

        expect(wrapper.text()).toContain('No access');
        expect(wrapper.findComponent(StoryComments).exists()).toBe(false);
    });
});

describe('StoryPage.vue work packages', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    const wp = (id, text, storySlug) => ({ id, text, status: 'open', story: storySlug ? { slug: storySlug, title: 'x' } : null, assignee: null, can: { update: true, delete: true } });

    async function mountWith(data, posts = []) {
        global.fetch = vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (url.includes('/comments')) return { ok: true, status: 200, json: async () => ({ data: [] }) };
            if (url.endsWith('/work-packages') && method === 'GET') {
                return { ok: true, status: 200, json: async () => ({ data: [wp(1, 'Build the form', '01-first'), wp(2, 'Other story work', '02-other')], meta: { can_create: true } }) };
            }
            if (url.endsWith('/work-packages')) {
                const body = JSON.parse(opts.body);
                posts.push(body);
                return { ok: true, status: 201, json: async () => ({ data: wp(9, body.text, body.story) }) };
            }
            return { ok: true, status: 200, json: async () => ({ data }) };
        });
        const wrapper = mount(StoryPage, { props: { slug: 'kw', storySlug: '01-first' }, global: { stubs: { RouterLink: RouterLinkStub } } });
        await flushPromises();
        return wrapper;
    }

    it('lists the story\'s own work packages in its sprint, and adds one to it', async () => {
        const posts = [];
        const wrapper = await mountWith(story({ status: 'in_sprint', sprint: { slug: 'w40', name: 'Week 40', status: 'in_progress' } }), posts);
        const section = wrapper.get('[aria-label="Work packages"]');

        expect(section.text()).toContain('Build the form');
        expect(section.text()).not.toContain('Other story work');
        await section.get('button[aria-label="Add a work package"]').trigger('click');
        await section.get('input[name="new-work-package"]').setValue('Write the docs');
        await section.get('form').trigger('submit');
        await flushPromises();

        expect(posts).toEqual([{ text: 'Write the docs', story: '01-first' }]);
        expect(wrapper.get('[aria-label="Work packages"]').text()).toContain('Write the docs');
    });

    it('shows no work packages for a story outside a proposed or running sprint', async () => {
        expect((await mountWith(story())).find('[aria-label="Work packages"]').exists()).toBe(false);
        expect((await mountWith(story({ sprint: { slug: 'old', name: 'Old', status: 'done' } }))).find('[aria-label="Work packages"]').exists()).toBe(false);
    });
});

describe('StoryPage.vue linking requests', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    const open = { id: 7, title: 'Make the board calmer', type: 'feature', status: 'new', user_story: null, can: { triage: true } };

    async function mountAs(role, puts = []) {
        global.fetch = vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (url.includes('/comments')) return { ok: true, status: 200, json: async () => ({ data: [] }) };
            if (url.includes('/submissions?')) return { ok: true, status: 200, json: async () => ({ data: [open], meta: {} }) };
            if (method === 'PUT') {
                puts.push({ url, body: JSON.parse(opts.body) });
                return { ok: true, status: 200, json: async () => ({ data: { ...open, status: 'promoted', user_story: { id: 1 } } }) };
            }
            const linked = puts.length ? [{ id: 7, title: open.title, type: 'feature', status: 'promoted' }] : [];
            return { ok: true, status: 200, json: async () => ({ data: story({ requests: linked }) }) };
        });
        const wrapper = mount(StoryPage, {
            props: { slug: 'kw', storySlug: '01-first' },
            global: { stubs: { RouterLink: RouterLinkStub }, provide: { project: { value: { role } } } },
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
        await choice.trigger('click');
        await flushPromises();

        expect(puts).toEqual([{ url: '/api/projects/kw/submissions/7/story', body: { user_story_id: 1 } }]);
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(wrapper.get('[aria-label="Requests"]').text()).toContain('Make the board calmer');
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

    it('puts its actions top left under the title, and keeps the facts card to facts', async () => {
        const wrapper = await mountPage();
        const actions = wrapper.get('[data-actions]');

        expect(actions.findAll('button').map((b) => b.text())).toEqual(['Add to sprint', 'Archive']);
        expect(facts(wrapper).findAll('button').map((b) => b.text()).filter((t) => ['Add to sprint', 'Archive', 'Restore'].includes(t))).toEqual([]);
        const html = wrapper.html();
        expect(html.indexOf('data-actions')).toBeLessThan(html.indexOf('Story facts'));
    });
});

describe('StoryPage.vue accept', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; });

    const wp = (status) => ({ id: 1, text: 'Build it', status, story: { slug: '01-first', title: 'x' }, assignee: null, can: {} });

    async function mountFor(data, wpStatus, accepts = []) {
        global.fetch = vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (url.includes('/comments')) return { ok: true, status: 200, json: async () => ({ data: [] }) };
            if (url.endsWith('/work-packages')) return { ok: true, status: 200, json: async () => ({ data: [wp(wpStatus)], meta: { can_create: false } }) };
            if (method === 'PATCH' && url.endsWith('/accept')) {
                accepts.push(url);
                return { ok: true, status: 200, json: async () => ({ data: { ...data, status: 'done' } }) };
            }
            return { ok: true, status: 200, json: async () => ({ data }) };
        });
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
});

describe('StoryPage.vue for a viewer who sees no sprints', () => {
    afterEach(() => vi.restoreAllMocks());

    it('leaves the sprint out of the facts', async () => {
        mockApi(story({ status: 'in_sprint', sprint: null }));
        const wrapper = mount(StoryPage, {
            props: { slug: 'kw', storySlug: '01-first' },
            global: { stubs: { RouterLink: RouterLinkStub }, provide: { project: { value: { role: 'stakeholder', can: { view_sprints: false } } } } },
        });
        await flushPromises();

        expect(facts(wrapper).text()).not.toContain('Sprint');
        expect(facts(wrapper).text()).not.toContain('Not planned');
    });
});

