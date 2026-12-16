import { describe, it, expect, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import SprintList from '../SprintList.vue';
import { useLiveEventsStore } from '../../../../modules/live/stores/liveEvents.js';
import { useSprintsStore } from '../../stores/sprints.js';
import { action, tab } from '../../../../test-find.js';

function sprint(overrides = {}) {
    return {
        id: 1, slug: 's', name: 'Sprint', status: 'proposed', start_date: '2026-09-28', end_date: '2026-10-02',
        stories_count: 2, work_packages_count: 0, work_packages_done_count: 0, ...overrides,
    };
}

const SPRINTS = [
    sprint({ id: 1, slug: 'rework', name: 'Sprint Page Rework', status: 'proposed', goal: 'The sprint page reads in one column.' }),
    sprint({ id: 2, slug: 'members', name: 'Members and Quick Fixes', status: 'in_progress', work_packages_count: 7, work_packages_done_count: 2, work_packages_in_progress_count: 1 }),
    sprint({ id: 3, slug: 'weekly', name: 'Weekly Sprints', status: 'review', work_packages_count: 9, work_packages_done_count: 9 }),
    sprint({ id: 4, slug: 'triage', name: 'Request Triage', status: 'done', stories_count: 1 }),
];

// The sprints are loaded with the project (ProjectDetail); the list reads the
// store and fetches nothing itself.
async function mountList(props = {}, sprints = SPRINTS, canCreate = false) {
    setActivePinia(createPinia());
    global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: sprints, meta: { can_create: canCreate } }) }));
    await useSprintsStore().load(props.slug ?? 'kw');
    global.fetch.mockClear();
    const wrapper = mount(SprintList, {
        props: { slug: 'kw', ...props },
        global: { stubs: {
            'router-link': { props: ['to'], template: '<a :href="to"><slot /></a>' },
            SprintForm: { name: 'SprintForm', emits: ['saved'], template: '<div class="form-stub" />' },
        } },
    });
    await flushPromises();
    return wrapper;
}

const rows = (wrapper) => wrapper.findAll('[data-sprint]');

const tabs = (wrapper) => wrapper.findAll('[role="tab"]');
// How many sprints each tab says it holds.
const counts = (wrapper) => Object.fromEntries(tabs(wrapper).map((t) => [t.attributes('data-tab'), Number(t.text().match(/\d+$/)[0])]));
const activeTab = (wrapper) => tabs(wrapper).find((t) => t.attributes('aria-selected') === 'true');

describe('SprintList.vue', () => {
    afterEach(() => vi.restoreAllMocks());

    it('shows one tab per state with its count, Running first open', async () => {
        const wrapper = await mountList();

        expect(counts(wrapper)).toEqual({ proposed: 1, active: 1, review: 1, recent: 1 });
        expect(activeTab(wrapper).attributes('data-tab')).toBe('active');
        expect(rows(wrapper).map((r) => r.text())).toHaveLength(1);
        expect(rows(wrapper)[0].text()).toContain('Members and Quick Fixes');
    });

    it('switches tabs without asking the server', async () => {
        const wrapper = await mountList();

        await tab(wrapper, 'recent').trigger('click');

        expect(rows(wrapper)[0].text()).toContain('Request Triage');
        expect(global.fetch).not.toHaveBeenCalled();
    });

    it('shows dates, a short count and the status pill on a row', async () => {
        const wrapper = await mountList();
        const text = async (title) => { await tab(wrapper, title).trigger('click'); return rows(wrapper)[0].text(); };

        expect(await text('proposed')).toContain('2 stories');
        expect(await text('active')).toContain('2 of 7 done');
        expect(await text('review')).toContain('9 of 9 done');
        expect(await text('recent')).toContain('1 story');
    });

    it('makes each sprint card a link to its sprint page, with nothing folding out', async () => {
        const wrapper = await mountList();

        expect(rows(wrapper)[0].element.tagName).toBe('A');
        expect(rows(wrapper)[0].attributes('href')).toBe('/projects/kw/sprints/members');
        expect(rows(wrapper)[0].attributes('aria-expanded')).toBeUndefined();
        expect(wrapper.find('.fold__body').exists()).toBe(false);
    });

    it('leads the meta line with the slug, and keeps the name to the title', async () => {
        const wrapper = await mountList();
        const card = rows(wrapper)[0];

        expect(card.find('.row__title').text()).toBe('Members and Quick Fixes');
        expect(card.find('.row__meta .row__slug').text()).toBe('members');
        expect(card.find('.row__meta').text()).toMatch(/^members · /);
    });

    it('loads nothing when mounted or when a card is clicked', async () => {
        const wrapper = await mountList();

        await rows(wrapper)[0].trigger('click');
        await flushPromises();

        expect(global.fetch).not.toHaveBeenCalled();
        expect(wrapper.find('.fold__body').exists()).toBe(false);
    });

    it('shows the goal on a card, and no empty line without one', async () => {
        const wrapper = await mountList();

        expect(rows(wrapper)[0].find('.prose').exists()).toBe(false);
        await tab(wrapper, 'proposed').trigger('click');
        expect(rows(wrapper)[0].get('.prose').text()).toBe('The sprint page reads in one column.');
    });

    it('searches every tab: the counts follow and the open tab filters', async () => {
        const wrapper = await mountList();

        await wrapper.get('input[name="q"]').setValue('weekly');

        expect(counts(wrapper)).toEqual({ proposed: 0, active: 0, review: 1, recent: 0 });
        expect(rows(wrapper)).toHaveLength(0);
        await tab(wrapper, 'review').trigger('click');
        expect(rows(wrapper)[0].text()).toContain('Weekly Sprints');
    });

    it('says so quietly when a tab is empty', async () => {
        const wrapper = await mountList({ slug: 'other' }, [SPRINTS[1]]);

        await tab(wrapper, 'review').trigger('click');
        expect(wrapper.find('[data-empty]').exists()).toBe(true);
    });

    it('plans a new sprint from the + at the top, for someone who may, and shows it', async () => {
        const viewer = await mountList({ slug: 'a' }, SPRINTS, false);
        expect(action(viewer, 'plan-a-new-sprint').exists()).toBe(false);

        const owner = await mountList({ slug: 'b' }, SPRINTS, true);
        await action(owner, 'plan-a-new-sprint').trigger('click');
        expect(useSprintsStore().dialog).toBe('new');
        const form = owner.findComponent({ name: 'SprintForm' });
        form.vm.$emit('saved', { slug: 'next', status: 'proposed' });
        await flushPromises();

        expect(owner.emitted('created')).toEqual([['next']]);
        expect(activeTab(owner).attributes('data-tab')).toBe('proposed');
        expect(owner.findComponent({ name: 'SprintForm' }).exists()).toBe(false);
    });
});

describe('SprintList.vue live updates', () => {
    afterEach(() => vi.restoreAllMocks());

    // The project layout reloads the sprints when a change is pushed (live.js);
    // the list follows the store.
    it('moves a sprint to its new tab when the sprints reload', async () => {
        const wrapper = await mountList();
        const moved = SPRINTS.map((s) => (s.slug === 'members' ? { ...s, status: 'review' } : s));
        global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: moved, meta: {} }) }));

        await useSprintsStore().load('kw', { silent: true });
        await flushPromises();

        expect(counts(wrapper)).toMatchObject({ review: 2, active: 0 });
    });
});

describe('SprintList.vue running indicator', () => {
    afterEach(() => vi.restoreAllMocks());

    it('shows a moving progress line on running sprint rows only', async () => {
        const wrapper = await mountList();
        const live = wrapper.findAll('[data-sprint] .progress--live');

        expect(live).toHaveLength(1);
        expect(live[0].attributes('aria-valuenow')).toBe(String(Math.round((2 / 7) * 100)));
        // The claimed work package shows as its own, pulsing part of the bar.
        expect(live[0].get('.progress__fill--claimed').attributes('style')).toContain(`width: ${Math.round((1 / 7) * 100)}%`);
        await tab(wrapper, 'proposed').trigger('click');
        expect(wrapper.find('[data-sprint] .progress--live').exists()).toBe(false);
    });
});

describe('SprintList.vue changed rows', () => {
    afterEach(() => vi.restoreAllMocks());

    it('tints a sprint whose work changed until its row is clicked', async () => {
        const wrapper = await mountList();

        useLiveEventsStore().receive({ project: 'kw', messages: ['x'], changes: [{ type: 'work_package', id: 9, sprint: 'members', story: null, deleted: false }] });
        await flushPromises();
        const row = () => wrapper.findAll('[data-sprint]').find((r) => r.text().includes('Members and Quick Fixes'));
        expect(row().classes()).toContain('row--changed');

        await row().trigger('click');
        expect(row().classes()).not.toContain('row--changed');
    });
});
