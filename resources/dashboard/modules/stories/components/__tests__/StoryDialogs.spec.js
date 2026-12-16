import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import StoryForm from '../StoryForm.vue';
import StoryArchiveDialog from '../StoryArchiveDialog.vue';
import StorySprintPicker from '../StorySprintPicker.vue';
import { useSprintsStore } from '../../../sprints/stores/sprints.js';
import { useStoriesStore } from '../../stores/stories.js';
import { action } from '../../../../test-find.js';

function story(overrides = {}) {
    return {
        id: 1, slug: '01-first', title: 'First', description: 'D', acceptance_criteria: ['a'], status: 'backlog',
        sprint: null, updated_at: '2026-10-01T10:00:00.000000Z', can: { update: true, delete: true }, ...overrides,
    };
}

// The story page holds the story in the stories store with its dialog open.
function openOn(dialog, row = story()) {
    const store = useStoriesStore();
    store.project = 'kw';
    store.apply(row);
    store.show(dialog);
    return store;
}

const later = (overrides) => ({ data: story({ updated_at: '2026-10-02T10:00:00.000000Z', ...overrides }), requests: [] });

// Records every write and answers with `respond(method, url, body)`.
function mockApi(respond = () => later()) {
    const writes = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        if (method === 'GET') throw new Error(`unexpected GET ${url}`);
        const body = opts.body ? JSON.parse(opts.body) : null;
        writes.push({ method, url, body });
        const answer = respond(method, url, body);
        if (answer.status) {
            return { ok: false, status: answer.status, json: async () => answer.body };
        }
        return { ok: true, status: 200, json: async () => answer };
    });
    return writes;
}

describe('StoryForm.vue editing a story', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('saves title, description and criteria through the store', async () => {
        const store = openOn('edit');
        const writes = mockApi((method, url, body) => later(body));
        const wrapper = mount(StoryForm, { props: { story: story() } });

        expect(wrapper.get('input[name="title"]').element.value).toBe('First');
        await wrapper.get('input[name="title"]').setValue('Renamed');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes[0]).toEqual({
            method: 'PATCH',
            url: '/api/projects/kw/stories/01-first',
            body: { title: 'Renamed', description: 'D', acceptance_criteria: ['a'] },
        });
        expect(store.find(1).title).toBe('Renamed');
        expect(wrapper.emitted('saved')).toHaveLength(1);
    });

    it('edits the criteria as a list and drops empty items', async () => {
        openOn('edit');
        const writes = mockApi((method, url, body) => later(body));
        const wrapper = mount(StoryForm, { props: { story: story() } });

        await wrapper.get('input[name="criterion"]').setValue('a, sharper');
        await action(wrapper, 'add-item').trigger('click');
        await action(wrapper, 'add-item').trigger('click');
        await wrapper.findAll('input[name="criterion"]')[1].setValue('  b  ');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes[0].body.acceptance_criteria).toEqual(['a, sharper', 'b']);
    });

    it('shows an error on a criterion', async () => {
        openOn('edit');
        mockApi(() => ({ status: 422, body: { errors: { 'acceptance_criteria.0': ['The item is too long.'] } } }));
        const wrapper = mount(StoryForm, { props: { story: story() } });

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).toContain('The item is too long.');
    });

    it('shows a 422 inline', async () => {
        openOn('edit');
        mockApi(() => ({ status: 422, body: { errors: { title: ['The title is required.'] } } }));
        const wrapper = mount(StoryForm, { props: { story: story() } });

        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).toContain('The title is required.');
        expect(wrapper.emitted('saved')).toBeUndefined();
    });

    it('has no slug field, and asks to close on cancel', async () => {
        openOn('edit');
        const wrapper = mount(StoryForm, { props: { story: story() } });

        expect(wrapper.find('input[name="slug"]').exists()).toBe(false);
        await action(wrapper, 'cancel').trigger('click');

        expect(wrapper.emitted('cancel')).toHaveLength(1);
    });
});

describe('StoryArchiveDialog', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('archives the story', async () => {
        const store = openOn('archive');
        const writes = mockApi(() => later({ status: 'archived' }));
        const wrapper = mount(StoryArchiveDialog, { props: { story: story() } });

        await action(wrapper, 'archive').trigger('click');
        await flushPromises();

        expect(writes).toEqual([{ method: 'DELETE', url: '/api/projects/kw/stories/01-first', body: null }]);
        expect(store.find(1).status).toBe('archived');
        expect(store.dialog).toBeNull();
    });

    it('records a reason as a comment on the story', async () => {
        openOn('archive');
        const writes = mockApi((method) => (method === 'POST'
            ? { data: { id: 3, body: 'x' }, story: story({ status: 'archived', comment_count: 1, updated_at: '2026-10-03T10:00:00.000000Z' }) }
            : later({ status: 'archived' })));
        const wrapper = mount(StoryArchiveDialog, { props: { story: story() } });

        await wrapper.get('textarea').setValue('Superseded by 62');
        await action(wrapper, 'archive').trigger('click');
        await flushPromises();

        expect(writes[1]).toEqual({
            method: 'POST',
            url: '/api/projects/kw/stories/01-first/comments',
            body: { body: 'Archived: Superseded by 62' },
        });
    });
});

describe('StorySprintPicker', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    const sprints = [
        { id: 1, slug: 'proposed-one', name: 'Proposed one', status: 'proposed', start_date: '2026-10-05', end_date: '2026-10-09' },
        { id: 2, slug: 'running-one', name: 'Running one', status: 'in_progress', start_date: '2026-09-28', end_date: '2026-10-02' },
        { id: 4, slug: 'review-one', name: 'Review one', status: 'review' },
        { id: 5, slug: 'done-one', name: 'Done one', status: 'done' },
    ];

    async function mountPicker(props = {}, respond) {
        openOn('sprint', props.story ?? story());
        // The sprints are loaded with the project (ProjectDetail), not by the picker.
        const sprintsStore = useSprintsStore();
        sprintsStore.project = 'kw';
        sprints.forEach((row) => sprintsStore.apply(row));
        const writes = mockApi(respond ?? ((method, url, body) => later({ sprint: body?.sprint ? { slug: body.sprint } : null })));
        const wrapper = mount(StorySprintPicker, { props: { story: story(), ...props } });
        await flushPromises();
        return { wrapper, writes };
    }

    it('lists the proposed and running sprints only', async () => {
        const { wrapper } = await mountPicker();
        const names = wrapper.findAll('[data-sprint]').map((b) => b.find('.row__title').text());

        expect(names).toEqual(['Proposed one', 'Running one']);
    });

    it('puts the story into the picked sprint', async () => {
        const { wrapper, writes } = await mountPicker();

        await wrapper.findAll('[data-sprint]')[1].trigger('click');
        await flushPromises();

        expect(writes).toEqual([{ method: 'PUT', url: '/api/projects/kw/stories/01-first/sprint', body: { sprint: 'running-one' } }]);
        expect(useStoriesStore().find(1).sprint.slug).toBe('running-one');
        expect(useStoriesStore().dialog).toBeNull();
    });

    it('sends a planned story back to the backlog', async () => {
        const { wrapper, writes } = await mountPicker({ story: story({ sprint: { slug: 'proposed-one' }, status: 'shaping' }) });

        await action(wrapper, 'back-to-the-backlog').trigger('click');
        await flushPromises();

        expect(writes[0].body).toEqual({ sprint: null });
    });

    it('marks the sprint the story is in', async () => {
        const { wrapper } = await mountPicker({ story: story({ sprint: { slug: 'proposed-one' }, status: 'shaping' }) });
        expect(wrapper.findAll('[data-sprint]')[0].attributes('aria-current')).toBe('true');
    });

    it('plans a new sprint with this story', async () => {
        const { wrapper, writes } = await mountPicker({}, (method, url, body) => (method === 'POST'
            ? { data: { id: 9, slug: 'new-sprint', name: 'New sprint', status: 'proposed' }, stories: [], requests: [] }
            : later({ status: 'shaping', sprint: { slug: body.sprint } })));

        await action(wrapper, 'plan-a-new-sprint').trigger('click');
        await wrapper.get('input[name="name"]').setValue('New sprint');
        await wrapper.get('textarea[name="goal"]').setValue('Ship it');
        await wrapper.get('input[name="start_date"]').setValue('2026-10-12');
        await wrapper.get('input[name="end_date"]').setValue('2026-10-16');
        await wrapper.get('form').trigger('submit');
        await flushPromises();

        expect(writes[0]).toEqual({
            method: 'POST',
            url: '/api/projects/kw/sprints',
            body: { name: 'New sprint', slug: 'new-sprint', goal: 'Ship it', start_date: '2026-10-12', end_date: '2026-10-16' },
        });
        expect(writes[1]).toEqual({ method: 'PUT', url: '/api/projects/kw/stories/01-first/sprint', body: { sprint: 'new-sprint' } });
        expect(useStoriesStore().find(1).sprint.slug).toBe('new-sprint');
        expect(useSprintsStore().findBySlug('new-sprint')).not.toBeNull();
    });

    it('starts a new sprint on today', async () => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date(2026, 11, 17, 9, 0));
        const { wrapper } = await mountPicker();
        await action(wrapper, 'plan-a-new-sprint').trigger('click');
        vi.useRealTimers();

        expect(wrapper.get('input[name="start_date"]').element.value).toBe('2026-12-17');
        expect(wrapper.get('input[name="end_date"]').element.value).toBe('2026-12-17');
    });

    it('stays open with the error when planning fails', async () => {
        const { wrapper } = await mountPicker({}, () => ({ status: 422, body: { errors: { sprint: ['The selected sprint is invalid.'] } } }));

        await wrapper.findAll('[data-sprint]')[0].trigger('click');
        await flushPromises();

        expect(wrapper.text()).toContain('The selected sprint is invalid.');
        expect(useStoriesStore().dialog).toBe('sprint');
    });

    // The API refuses a move out of a proposed sprint until it is confirmed.
    const refusesUnconfirmed = (method, url, body) => (body?.move
        ? later({ status: 'shaping', sprint: { slug: body.sprint } })
        : { status: 422, body: { errors: { move: ['Story 01-first is in the proposed sprint "Proposed one"; moving it takes it out of that sprint.'] } } });

    it('warns before moving the story out of its proposed sprint, and Continue moves it', async () => {
        const { wrapper, writes } = await mountPicker({ story: story({ sprint: { slug: 'proposed-one' }, status: 'shaping' }) }, refusesUnconfirmed);

        await wrapper.findAll('[data-sprint]')[1].trigger('click');
        await flushPromises();
        const warning = wrapper.find('[role="alertdialog"]');
        expect(warning.text()).toContain('in the proposed sprint "Proposed one"');

        await action(warning, 'confirm').trigger('click');
        await flushPromises();

        expect(writes.at(-1).body).toEqual({ sprint: 'running-one', move: true });
        expect(useStoriesStore().find(1).sprint.slug).toBe('running-one');
        expect(useStoriesStore().dialog).toBeNull();
    });

    it('changes nothing when the move warning is cancelled', async () => {
        const { wrapper, writes } = await mountPicker({ story: story({ sprint: { slug: 'proposed-one' }, status: 'shaping' }) }, refusesUnconfirmed);

        await wrapper.findAll('[data-sprint]')[1].trigger('click');
        await flushPromises();
        await action(wrapper.find('[role="alertdialog"]'), 'cancel').trigger('click');

        expect(writes).toHaveLength(1);
        expect(wrapper.find('[role="alertdialog"]').exists()).toBe(false);
        expect(useStoriesStore().dialog).toBe('sprint');
    });
});
