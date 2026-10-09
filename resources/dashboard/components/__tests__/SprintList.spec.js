import { describe, it, expect, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SprintList from '../SprintList.vue';

function sprint(overrides = {}) {
    return {
        id: 1, slug: 's', name: 'Sprint', status: 'proposed', start_date: '2026-09-28', end_date: '2026-10-02',
        stories_count: 2, work_packages_count: 0, work_packages_done_count: 0, ...overrides,
    };
}

const SPRINTS = [
    sprint({ id: 1, slug: 'rework', name: 'Sprint Page Rework', status: 'proposed' }),
    sprint({ id: 2, slug: 'members', name: 'Members and Quick Fixes', status: 'in_progress', work_packages_count: 7, work_packages_done_count: 2 }),
    sprint({ id: 3, slug: 'weekly', name: 'Weekly Sprints', status: 'review', work_packages_count: 9, work_packages_done_count: 9 }),
    sprint({ id: 4, slug: 'triage', name: 'Request Triage', status: 'done', stories_count: 1 }),
];

async function mountList(props = {}, sprints = SPRINTS) {
    global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: sprints }) }));
    // The open sprint's body is SprintPanel; a stub shows which one is open.
    const wrapper = mount(SprintList, {
        props: { slug: 'kw', selected: null, ...props },
        global: { stubs: { SprintPanel: { props: ['slug', 'sprintSlug'], template: '<div class="panel-stub">{{ sprintSlug }}</div>' } } },
    });
    await flushPromises();
    return wrapper;
}

const rows = (wrapper) => wrapper.findAll('[data-sprint]');

describe('SprintList.vue', () => {
    afterEach(() => vi.restoreAllMocks());

    it('groups the sprints in display order', async () => {
        const wrapper = await mountList();

        expect(wrapper.findAll('h3').map((h) => h.text())).toEqual(['Proposed', 'Running', 'Ready for review', 'Recent']);
    });

    it('shows dates, a short count and the status pill on a row', async () => {
        const wrapper = await mountList();
        const [proposed, running, review, done] = rows(wrapper).map((r) => r.text());

        expect(proposed).toContain('2 stories');
        expect(proposed).toContain('Proposed');
        expect(running).toContain('2 of 7 done');
        expect(running).toContain('Running');
        expect(review).toContain('9 of 9 done');
        expect(done).toContain('1 story');
    });

    it('folds the open sprint out under its own row, and emits which to open', async () => {
        const wrapper = await mountList({ selected: 'members' });

        expect(rows(wrapper).map((r) => r.attributes('aria-expanded'))).toEqual(['false', 'true', 'false', 'false']);
        expect(wrapper.findAll('.panel-stub').map((p) => p.text())).toEqual(['members']);
        expect(rows(wrapper)[1].element.closest('li').classList.contains('fold--open')).toBe(true);

        await rows(wrapper)[3].trigger('click');
        await rows(wrapper)[1].trigger('click');
        expect(wrapper.emitted('select')).toEqual([['triage'], [null]]);
    });

    it('folds the open sprint closed on a click on its body', async () => {
        const wrapper = await mountList({ selected: 'members' });

        await wrapper.find('.panel-stub').trigger('click');
        expect(wrapper.emitted('select')).toEqual([[null]]);
    });

    it('searches by name and drops empty groups', async () => {
        const wrapper = await mountList();

        await wrapper.get('input[aria-label="Search sprints"]').setValue('weekly');
        expect(rows(wrapper).map((r) => r.text())).toHaveLength(1);
        expect(wrapper.findAll('h3').map((h) => h.text())).toEqual(['Ready for review']);
    });

    it('says when nothing matches or there are no sprints', async () => {
        const wrapper = await mountList();
        await wrapper.get('input[aria-label="Search sprints"]').setValue('zzz');
        expect(wrapper.text()).toContain('No sprints match.');

        const empty = await mountList({ slug: 'other' }, []);
        expect(empty.text()).toContain('No sprints yet.');
    });
});
