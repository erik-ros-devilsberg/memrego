import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import SprintForm from '../SprintForm.vue';
import { useSprintsStore } from '../../stores/sprints.js';
import { useStoriesStore } from '../../../stories/stores/stories.js';

const STORIES = [
    { id: 1, slug: '01-login', title: 'Login', status: 'backlog' },
    { id: 2, slug: '02-signup', title: 'Signup', status: 'shaping' },
    { id: 3, slug: '03-old', title: 'Old', status: 'done' },
    { id: 4, slug: '04-busy', title: 'Busy', status: 'in_sprint' },
    { id: 5, slug: '05-ready', title: 'Ready', status: 'ready' },
];

// Stories GET answers STORIES; the sprint POST answers `respond(body)`.
function mockApi(respond) {
    const posts = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        if ((opts.method ?? 'GET') === 'GET') return { ok: true, status: 200, json: async () => ({ data: STORIES }) };
        const body = JSON.parse(opts.body);
        posts.push({ url, body });
        return respond(body);
    });
    return posts;
}

// The project's stories are loaded when the project is selected; the form reads
// them, and plans the sprint in the sprints store's project.
async function mountForm() {
    useStoriesStore().load('kw');
    useSprintsStore().project = 'kw';
    useSprintsStore().show('new');
    const wrapper = mount(SprintForm);
    await flushPromises();
    return wrapper;
}

describe('SprintForm.vue', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('starts both dates on today, the viewer\'s local day', async () => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date(2026, 11, 14, 23, 30));
        mockApi(() => null);
        const wrapper = await mountForm();
        vi.useRealTimers();

        expect(wrapper.find('input[name="start_date"]').element.value).toBe('2026-12-14');
        expect(wrapper.find('input[name="end_date"]').element.value).toBe('2026-12-14');
    });

    it('offers the backlog stories to plan into the new sprint', async () => {
        mockApi(() => null);
        const wrapper = await mountForm();

        const offered = wrapper.findAll('input[type="checkbox"]').map((c) => c.element.value);
        expect(offered).toEqual(['01-login', '02-signup', '05-ready']);
        // Each offered story shows its slug under its title.
        expect(wrapper.findAll('.checklist__item .row__slug').map((n) => n.text())).toEqual(['01-login', '02-signup', '05-ready']);
    });

    it('shows each offered story\'s status, so the ready ones stand out', async () => {
        mockApi(() => null);
        const wrapper = await mountForm();

        expect(wrapper.findAll('.checklist__item .badge').map((n) => n.text())).toEqual(['Backlog', 'Shaping', 'Ready for implementation']);
    });

    it('proposes the sprint with its slug from the name and the picked stories', async () => {
        const posts = mockApi((body) => ({ ok: true, status: 201, json: async () => ({ data: { id: 9, ...body, status: 'proposed' }, stories: [], requests: [] }) }));
        const wrapper = await mountForm();

        await wrapper.find('input[name="name"]').setValue('Work the Sprint');
        await wrapper.find('textarea[name="goal"]').setValue('Ship it');
        await wrapper.find('input[name="start_date"]').setValue('2026-11-23');
        await wrapper.find('input[name="end_date"]').setValue('2026-12-04');
        await wrapper.find('input[value="02-signup"]').setValue(true);
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(posts).toEqual([{
            url: '/api/projects/kw/sprints',
            body: {
                name: 'Work the Sprint', slug: 'work-the-sprint', goal: 'Ship it',
                start_date: '2026-11-23', end_date: '2026-12-04', stories: ['02-signup'],
            },
        }]);
        expect(wrapper.emitted('created')[0][0]).toMatchObject({ slug: 'work-the-sprint' });
        expect(useSprintsStore().findBySlug('work-the-sprint')).not.toBeNull();
        expect(useSprintsStore().dialog).toBeNull();
    });

    it('warns before taking a story out of its proposed sprint, and Continue proposes with the move', async () => {
        const posts = mockApi((body) => (body.move
            ? { ok: true, status: 201, json: async () => ({ data: { id: 9, ...body, status: 'proposed' }, stories: [], requests: [] }) }
            : { ok: false, status: 422, json: async () => ({ message: 'x', errors: { move: ['Story 02-signup is in the proposed sprint "Other"; moving it takes it out of that sprint.'] } }) }));
        const wrapper = await mountForm();

        await wrapper.find('input[name="name"]').setValue('Next');
        await wrapper.find('input[value="02-signup"]').setValue(true);
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        const warning = wrapper.find('[role="alertdialog"]');
        expect(warning.text()).toContain('in the proposed sprint "Other"');

        await warning.findAll('button').find((b) => b.text() === 'Continue').trigger('click');
        await flushPromises();

        expect(posts.at(-1).body).toMatchObject({ stories: ['02-signup'], move: true });
        expect(wrapper.emitted('created')[0][0]).toMatchObject({ slug: 'next' });
    });

    it('shows the first validation error and stays open', async () => {
        mockApi(() => ({ ok: false, status: 422, json: async () => ({ message: 'x', errors: { end_date: ['The end must be after the start.'] } }) }));
        const wrapper = await mountForm();

        await wrapper.find('input[name="name"]').setValue('X');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(wrapper.find('[role="alert"]').text()).toBe('The end must be after the start.');
        expect(wrapper.emitted('created')).toBeUndefined();
        expect(useSprintsStore().dialog).toBe('new');
    });
});
