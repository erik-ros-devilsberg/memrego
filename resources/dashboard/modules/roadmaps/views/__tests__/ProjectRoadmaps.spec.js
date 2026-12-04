import { describe, it, expect, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import ProjectRoadmaps from '../ProjectRoadmaps.vue';
import { useRoadmapsStore } from '../../stores/roadmaps.js';
import { useLiveEventsStore } from '../../../live/stores/liveEvents.js';

const ALL = { update: true, delete: true, choose: true };
const NONE = { update: false, delete: false, choose: false };

function milestone(overrides = {}) {
    return { id: 11, roadmap_id: 1, position: 1, title: 'Beta', description: null, target_date: null, comment_count: 0, updated_at: '2026-10-01T10:00:00.000000Z', ...overrides };
}

function roadmap(overrides = {}) {
    return {
        id: 1, name: 'Plan A', description: 'Go wide first.', chosen: false, comment_count: 0, created_by_name: 'Ann',
        milestones: [], updated_at: '2026-10-01T10:00:00.000000Z', can: ALL, ...overrides,
    };
}

const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });

// Every write answers `write({ url, method, body })`; GETs (comment threads) answer empty.
async function mountAt(path, { items = [], canCreate = true, write = () => ({}) } = {}) {
    const sent = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        if (method === 'GET') return ok({ data: [] });
        const body = typeof opts.body === 'string' ? JSON.parse(opts.body) : null;
        sent.push({ method, url, body });
        const answer = write({ method, url, body });
        return answer === null ? ok(null, 204) : ok(answer);
    });
    document.cookie = 'XSRF-TOKEN=test-token';
    const store = useRoadmapsStore();
    store.$patch({ project: 'kw', loaded: true, canCreate });
    items.forEach((row) => store.apply(row));

    const router = createRouter({
        history: createMemoryHistory(),
        routes: [{ path: '/projects/:slug/roadmaps', component: ProjectRoadmaps, props: true }],
    });
    router.push(path);
    await router.isReady();
    const wrapper = mount(ProjectRoadmaps, { props: { slug: 'kw' }, global: { plugins: [router] }, attachTo: document.body });
    await flushPromises();
    return { wrapper, router, sent, store };
}

const button = (wrapper, label) => wrapper.findAll('button').find((b) => b.text() === label || b.attributes('aria-label') === label);
const rows = (wrapper) => wrapper.findAll('[data-roadmap]');

describe('ProjectRoadmaps.vue', () => {
    afterEach(() => {
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    it('lists the roadmaps, the chosen one first and marked, with what each holds', async () => {
        const { wrapper } = await mountAt('/projects/kw/roadmaps', {
            items: [roadmap({ milestones: [milestone(), milestone({ id: 12 })], comment_count: 3 }), roadmap({ id: 2, name: 'Plan B', chosen: true })],
        });

        expect(rows(wrapper).map((r) => r.find('.row__title').text())).toEqual(['Plan B', 'Plan A']);
        expect(rows(wrapper)[0].text()).toContain('Chosen');
        expect(rows(wrapper)[1].text()).not.toContain('Chosen');
        expect(rows(wrapper)[1].text()).toContain('2 milestones');
        expect(rows(wrapper)[1].text()).toContain('3 comments');
    });

    it('says so when there are no roadmaps yet', async () => {
        const { wrapper } = await mountAt('/projects/kw/roadmaps', { canCreate: false });

        expect(wrapper.text()).toContain('No roadmaps yet.');
    });

    it('opens a roadmap through the URL, marks it seen, and folds it closed again', async () => {
        const { wrapper, router, store } = await mountAt('/projects/kw/roadmaps', { items: [roadmap()] });
        useLiveEventsStore().mark('kw', 'roadmap:1');

        await rows(wrapper)[0].trigger('click');
        await flushPromises();
        expect(router.currentRoute.value.query.roadmap).toBe('1');
        expect(store.openId).toBe(1);
        expect(useLiveEventsStore().isChanged('kw', 'roadmap:1')).toBe(false);
        expect(wrapper.text()).toContain('Go wide first.');

        await rows(wrapper)[0].trigger('click');
        await flushPromises();
        expect(router.currentRoute.value.query.roadmap).toBeUndefined();
    });

    it('shows the open roadmap\'s milestones by target date, undated last, with their dates', async () => {
        const { wrapper } = await mountAt('/projects/kw/roadmaps?roadmap=1', {
            items: [roadmap({ milestones: [
                milestone({ id: 11, position: 1, title: 'Someday' }),
                milestone({ id: 12, position: 2, title: 'Launch', target_date: '2027-03-01' }),
                milestone({ id: 13, position: 3, title: 'Alpha', target_date: '2027-01-15' }),
                milestone({ id: 14, position: 4, title: 'Later' }),
            ] })],
        });

        const titles = wrapper.findAll('[data-milestone] .row__title').map((t) => t.text());
        expect(titles).toEqual(['Alpha', 'Launch', 'Someday', 'Later']);
        expect(button(wrapper, 'Move Launch up')).toBeUndefined();
        expect(wrapper.find('[data-milestone]').text()).toContain('2027');
    });

    it('creates a roadmap from the + and opens it', async () => {
        const { wrapper, router, sent } = await mountAt('/projects/kw/roadmaps', {
            write: () => ({ data: roadmap({ id: 5, name: 'Plan C' }) }),
        });

        await button(wrapper, 'New roadmap').trigger('click');
        await wrapper.find('input[name="name"]').setValue('Plan C');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(sent[0]).toEqual({ method: 'POST', url: '/api/projects/kw/roadmaps', body: { name: 'Plan C', description: null } });
        expect(router.currentRoute.value.query.roadmap).toBe('5');
    });

    it('offers no + without the right to create', async () => {
        const { wrapper } = await mountAt('/projects/kw/roadmaps', { canCreate: false, items: [roadmap()] });

        expect(button(wrapper, 'New roadmap')).toBeUndefined();
    });

    it('lets a product owner choose a roadmap, and unchoose the chosen one', async () => {
        const { wrapper, sent } = await mountAt('/projects/kw/roadmaps?roadmap=1', {
            items: [roadmap()],
            write: ({ method }) => ({ data: roadmap({ chosen: method === 'PUT', updated_at: '2026-10-02T10:00:00.000000Z' }), roadmaps: [] }),
        });

        await button(wrapper, 'Choose').trigger('click');
        await flushPromises();
        expect(sent[0]).toMatchObject({ method: 'PUT', url: '/api/projects/kw/roadmaps/1/chosen' });

        await button(wrapper, 'Unchoose').trigger('click');
        await flushPromises();
        expect(sent[1]).toMatchObject({ method: 'DELETE', url: '/api/projects/kw/roadmaps/1/chosen' });
    });

    it('edits the open roadmap in a dialog', async () => {
        const { wrapper, sent } = await mountAt('/projects/kw/roadmaps?roadmap=1', {
            items: [roadmap()],
            write: () => ({ data: roadmap({ name: 'Plan A+', updated_at: '2026-10-02T10:00:00.000000Z' }) }),
        });

        await button(wrapper, 'Edit roadmap').trigger('click');
        await wrapper.find('input[name="name"]').setValue('Plan A+');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(sent[0]).toEqual({ method: 'PATCH', url: '/api/projects/kw/roadmaps/1', body: { name: 'Plan A+', description: 'Go wide first.' } });
        expect(rows(wrapper)[0].find('.row__title').text()).toBe('Plan A+');
    });

    it('deletes a roadmap only after the confirmation', async () => {
        const { wrapper, sent, router } = await mountAt('/projects/kw/roadmaps?roadmap=1', { items: [roadmap()], write: () => null });

        await button(wrapper, 'Delete roadmap').trigger('click');
        expect(sent).toEqual([]);
        await wrapper.find('[role="alertdialog"] .btn--danger').trigger('click');
        await flushPromises();

        expect(sent[0]).toMatchObject({ method: 'DELETE', url: '/api/projects/kw/roadmaps/1' });
        expect(rows(wrapper)).toHaveLength(0);
        expect(router.currentRoute.value.query.roadmap).toBeUndefined();
    });

    it('adds a milestone in its dialog', async () => {
        const { wrapper, sent } = await mountAt('/projects/kw/roadmaps?roadmap=1', {
            items: [roadmap()],
            write: () => ({ data: milestone(), roadmap: roadmap({ milestones: [milestone()] }) }),
        });

        await button(wrapper, 'Add milestone').trigger('click');
        await wrapper.find('input[name="title"]').setValue('Beta');
        await wrapper.find('input[name="target_date"]').setValue('2027-02-01');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(sent[0]).toEqual({ method: 'POST', url: '/api/projects/kw/roadmaps/1/milestones', body: { title: 'Beta', description: null, target_date: '2027-02-01' } });
        expect(wrapper.findAll('[data-milestone]')).toHaveLength(1);
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });

    it('shows a milestone\'s 422 under its field', async () => {
        const { wrapper } = await mountAt('/projects/kw/roadmaps?roadmap=1', { items: [roadmap()] });
        global.fetch = vi.fn(async (url) => (url.includes('csrf') ? ok(null, 204) : { ok: false, status: 422, json: async () => ({ message: 'Invalid', errors: { target_date: ['Not a date.'] } }) }));

        await button(wrapper, 'Add milestone').trigger('click');
        await wrapper.find('input[name="title"]').setValue('Beta');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(wrapper.find('[role="dialog"]').text()).toContain('Not a date.');
    });

    it('edits a milestone from its title, and removes one after the confirmation', async () => {
        const a = milestone({ id: 11, title: 'Alpha' });
        const b = milestone({ id: 12, position: 2, title: 'Beta' });
        const { wrapper, sent } = await mountAt('/projects/kw/roadmaps?roadmap=1', {
            items: [roadmap({ milestones: [a, b] })],
            write: ({ method }) => (method === 'PATCH' ? { data: a, roadmap: roadmap({ milestones: [a, b] }) } : { roadmap: roadmap({ milestones: [b] }) }),
        });

        await wrapper.findAll('[data-milestone] .row__title')[0].trigger('click');
        expect(wrapper.find('input[name="title"]').element.value).toBe('Alpha');
        await wrapper.find('input[name="title"]').setValue('Alpha 2');
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(sent[0]).toMatchObject({ method: 'PATCH', url: '/api/projects/kw/milestones/11', body: { title: 'Alpha 2' } });

        await button(wrapper, 'Remove Alpha').trigger('click');
        expect(sent).toHaveLength(1);
        await wrapper.find('[role="alertdialog"] .btn--danger').trigger('click');
        await flushPromises();
        expect(sent[1]).toMatchObject({ method: 'DELETE', url: '/api/projects/kw/milestones/11' });
    });

    it('marks a milestone reached in its dialog and takes the mark off again', async () => {
        const open = milestone({ id: 11, title: 'Alpha', reached: false, reached_at: null });
        const reached = { ...open, reached: true, reached_at: '2026-12-01T10:00:00.000000Z' };
        let answer = reached;
        const { wrapper, sent } = await mountAt('/projects/kw/roadmaps?roadmap=1', {
            items: [roadmap({ milestones: [open] })],
            write: () => ({ data: answer, roadmap: roadmap({ milestones: [answer] }) }),
        });
        const edit = async (value) => {
            await wrapper.get('[data-milestone] .row__title').trigger('click');
            const box = wrapper.get('[role="dialog"] input[type="checkbox"][name="reached"]');
            expect(box.element.checked).toBe(!value);
            await box.setValue(value);
            await wrapper.get('[role="dialog"] form').trigger('submit');
            await flushPromises();
        };

        await edit(true);
        expect(sent[0]).toMatchObject({ method: 'PATCH', url: '/api/projects/kw/milestones/11', body: { title: 'Alpha', reached: true } });

        answer = open;
        await edit(false);
        expect(sent[1]).toMatchObject({ method: 'PATCH', url: '/api/projects/kw/milestones/11', body: { reached: false } });
    });

    it('offers no Reached field on a milestone not yet saved', async () => {
        const { wrapper } = await mountAt('/projects/kw/roadmaps?roadmap=1', { items: [roadmap()] });

        await button(wrapper, 'Add milestone').trigger('click');
        expect(wrapper.find('[role="dialog"] input[name="reached"]').exists()).toBe(false);
    });

    it('shows on its row when a milestone was reached, without a checkbox', async () => {
        const { wrapper } = await mountAt('/projects/kw/roadmaps?roadmap=1', {
            items: [roadmap({ milestones: [milestone({ reached: true, reached_at: '2026-12-01T10:00:00.000000Z' })] })],
        });

        expect(wrapper.find('[data-milestone] input[type="checkbox"]').exists()).toBe(false);
        expect(wrapper.get('[data-milestone] .row__meta').text()).toMatch(/Reached \(.+\)/);
    });

    it('shows a reader which milestones are reached, without the control', async () => {
        const { wrapper } = await mountAt('/projects/kw/roadmaps?roadmap=1', {
            canCreate: false,
            items: [roadmap({ can: NONE, milestones: [milestone({ reached: true, reached_at: '2026-12-01T10:00:00.000000Z' })] })],
        });

        expect(wrapper.find('[data-milestone] input[type="checkbox"]').exists()).toBe(false);
        expect(wrapper.get('[data-milestone] .row__meta').text()).toContain('Reached');
    });

    it('reads only for a viewer who may not write', async () => {
        const { wrapper } = await mountAt('/projects/kw/roadmaps?roadmap=1', { canCreate: false, items: [roadmap({ can: NONE, milestones: [milestone()] })] });

        for (const label of ['Choose', 'Edit roadmap', 'Delete roadmap', 'Add milestone', 'Remove Beta']) {
            expect(button(wrapper, label)).toBeUndefined();
        }
        await wrapper.find('[data-milestone] .row__title').trigger('click');
        expect(wrapper.find('[role="dialog"] input[name="title"]').exists()).toBe(false);
        expect(wrapper.find('[role="dialog"]').text()).toContain('Beta');
    });

    it('shows the roadmap\'s comment thread on its Comments tab, with the count', async () => {
        const { wrapper } = await mountAt('/projects/kw/roadmaps?roadmap=1', { items: [roadmap({ comment_count: 2 })] });

        const tab = wrapper.findAll('[role="tab"]').find((t) => t.text().startsWith('Comments'));
        expect(tab.text()).toBe('Comments 2');
        expect(wrapper.findComponent({ name: 'CommentThread' }).exists()).toBe(false);

        await tab.trigger('click');
        await flushPromises();

        const thread = wrapper.findComponent({ name: 'CommentThread' });
        expect(thread.props()).toMatchObject({ slug: 'kw', type: 'roadmap', owner: 1, version: '2026-10-01T10:00:00.000000Z' });
        expect(global.fetch.mock.calls.map(([url]) => url)).toContain('/api/projects/kw/roadmaps/1/comments');
    });

    it('shows a milestone\'s comment thread in its dialog, for every viewer', async () => {
        const { wrapper } = await mountAt('/projects/kw/roadmaps?roadmap=1', {
            canCreate: false,
            items: [roadmap({ can: NONE, milestones: [milestone({ comment_count: 1 })] })],
        });

        await wrapper.find('[data-milestone] .row__title').trigger('click');
        const tab = wrapper.findAll('[role="dialog"] [role="tab"]').find((t) => t.text().startsWith('Comments'));
        expect(tab.text()).toBe('Comments 1');
        await tab.trigger('click');
        await flushPromises();

        const thread = wrapper.findComponent({ name: 'CommentThread' });
        expect(thread.props()).toMatchObject({ type: 'milestone', owner: 11, version: '2026-10-01T10:00:00.000000Z' });
    });

    it('offers no comments on a milestone not yet saved', async () => {
        const { wrapper } = await mountAt('/projects/kw/roadmaps?roadmap=1', { items: [roadmap()] });

        await button(wrapper, 'Add milestone').trigger('click');

        expect(wrapper.find('[role="dialog"] [role="tab"]').exists()).toBe(false);
    });
});
