import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import StoryPicker from '../StoryPicker.vue';
import { useSubmissionsStore } from '../../stores/submissions.js';
import { useStoriesStore } from '../../../stories/stores/stories.js';

const stories = [
    { id: 12, slug: 'dark-mode', title: 'Dark mode', status: 'backlog' },
    { id: 13, slug: 'members', title: 'Members', status: 'in_sprint' },
    { id: 16, slug: 'ready-one', title: 'Ready one', status: 'ready' },
    { id: 14, slug: 'old', title: 'Old work', status: 'done' },
    { id: 15, slug: 'shelved', title: 'Shelved idea', status: 'archived' },
];

function submission(overrides = {}) {
    return {
        id: 24,
        type: 'feature',
        title: 'Render markdown',
        body: 'Fields show raw text.',
        status: 'new',
        user_story_id: null,
        user_story: null,
        can: { update: true, triage: true },
        ...overrides,
    };
}

// Stories index, story create (echoes the body with id 50) and the submission
// story endpoints (echo the request back). `fail` makes the writes 422.
function mockApi({ fail = false, list = stories } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        if (method === 'GET' && url.endsWith('/stories')) {
            return { ok: true, status: 200, json: async () => ({ data: list, meta: {} }) };
        }
        if (fail) return { ok: false, status: 422, json: async () => ({ message: 'nope', errors: { slug: ['The slug has already been taken.'] } }) };
        const body = opts.body ? JSON.parse(opts.body) : null;
        if (method === 'POST' && url.endsWith('/stories')) {
            return { ok: true, status: 201, json: async () => ({ data: { id: 50, ...body } }) };
        }
        return { ok: true, status: 200, json: async () => ({ data: submission({ status: 'promoted' }) }) };
    });
}

// The project's stories are loaded when the project is selected; the picker reads them.
function mountPicker(overrides = {}) {
    useStoriesStore().load('kopplr-werkt');
    return mount(StoryPicker, { props: { slug: 'kopplr-werkt', submission: submission(overrides) } });
}

const button = (wrapper, text) => wrapper.findAll('button').find((b) => b.text().includes(text));
const writes = () => global.fetch.mock.calls
    .filter(([url, opts]) => opts?.method && opts.method !== 'GET' && !url.includes('csrf'))
    .map(([url, opts]) => ({ method: opts.method, url, body: opts.body ? JSON.parse(opts.body) : null }));

// Many open stories, numbered so a page's first and last are easy to name.
const many = (count) => Array.from({ length: count }, (_, i) => ({
    id: 100 + i, slug: `story-${String(i + 1).padStart(2, '0')}`, title: `Story ${String(i + 1).padStart(2, '0')}`, status: 'backlog',
}));
const titles = (wrapper) => wrapper.findAll('.modal__list .row__title').map((t) => t.text()).filter((t) => t.startsWith('Story '));
const pageButton = (wrapper, label) => wrapper.find(`button[aria-label="${label}"]`);
const storyFetches = () => global.fetch.mock.calls.filter(([url, opts]) => (opts?.method ?? 'GET') === 'GET' && url.endsWith('/stories'));

describe('StoryPicker.vue', () => {
    beforeEach(() => {
        useSubmissionsStore().$patch({ project: 'kopplr-werkt' });
        document.cookie = 'XSRF-TOKEN=test-token';
        global.fetch = mockApi();
    });
    afterEach(() => vi.restoreAllMocks());

    it('lists only the open stories, and narrows them with the search', async () => {
        const wrapper = mountPicker();
        await flushPromises();

        expect(wrapper.text()).toContain('Dark mode');
        expect(wrapper.text()).toContain('Members');
        expect(wrapper.text()).not.toContain('Old work');
        expect(wrapper.text()).not.toContain('Shelved idea');

        await wrapper.find('input[type="search"]').setValue('memb');
        expect(wrapper.text()).not.toContain('Dark mode');
        expect(wrapper.text()).toContain('Members');
    });

    it('attaches the picked story and closes', async () => {
        const wrapper = mountPicker();
        await flushPromises();

        await button(wrapper, 'Dark mode').trigger('click');
        await flushPromises();

        expect(writes()).toEqual([{ method: 'PUT', url: '/api/projects/kopplr-werkt/submissions/24/story', body: { user_story_id: 12 } }]);
        expect(wrapper.emitted('close')).toHaveLength(1);
    });

    it('creates a new story prefilled from the request, then attaches it', async () => {
        const wrapper = mountPicker();
        await flushPromises();

        // A "new" button carries only its label.
        expect(button(wrapper, 'Create a new story').text()).toBe('Create a new story');

        await button(wrapper, 'Create a new story').trigger('click');
        expect(wrapper.find('input[name="title"]').element.value).toBe('Render markdown');
        expect(wrapper.find('textarea[name="description"]').element.value).toContain('Fields show raw text.');
        expect(wrapper.find('textarea[name="description"]').element.value).toContain('request #24');

        await button(wrapper, 'Add item').trigger('click');
        await wrapper.find('input[name="criterion"]').setValue('Markdown renders');
        await button(wrapper, 'Create and add').trigger('click');
        await flushPromises();

        const [create, attach] = writes();
        expect(create.method).toBe('POST');
        expect(create.url).toBe('/api/projects/kopplr-werkt/stories');
        expect(create.body).toMatchObject({ title: 'Render markdown', slug: 'render-markdown', acceptance_criteria: ['Markdown renders'] });
        expect(attach).toEqual({ method: 'PUT', url: '/api/projects/kopplr-werkt/submissions/24/story', body: { user_story_id: 50 } });
        expect(wrapper.emitted('close')).toHaveLength(1);
    });

    it('offers Remove from story only when a story is attached', async () => {
        const unattached = mountPicker();
        await flushPromises();
        expect(button(unattached, 'Remove from story')).toBeUndefined();

        const attached = mountPicker({ user_story_id: 12, user_story: { slug: 'dark-mode', title: 'Dark mode', status: 'backlog' } });
        await flushPromises();
        await button(attached, 'Remove from story').trigger('click');
        await flushPromises();

        expect(writes().at(-1)).toEqual({ method: 'DELETE', url: '/api/projects/kopplr-werkt/submissions/24/story', body: null });
        expect(attached.emitted('close')).toHaveLength(1);
    });

    it('stays open with the reason when a create fails', async () => {
        global.fetch = mockApi({ fail: true });
        const wrapper = mountPicker();
        await flushPromises();

        await button(wrapper, 'Create a new story').trigger('click');
        await button(wrapper, 'Create and add').trigger('click');
        await flushPromises();

        expect(wrapper.text()).toContain('The slug has already been taken.');
        expect(wrapper.emitted('close')).toBeUndefined();
    });

    it('closes on Cancel without writing', async () => {
        const wrapper = mountPicker();
        await flushPromises();

        await button(wrapper, 'Cancel').trigger('click');

        expect(writes()).toEqual([]);
        expect(wrapper.emitted('close')).toHaveLength(1);
    });

    it('shows ten stories a page, with previous and next and where it stands, without asking again', async () => {
        global.fetch = mockApi({ list: many(23) });
        const wrapper = mountPicker();
        await flushPromises();

        expect(titles(wrapper)).toHaveLength(10);
        expect(titles(wrapper)[0]).toBe('Story 01');
        expect(wrapper.text()).toContain('Page 1 of 3');
        expect(pageButton(wrapper, 'Previous page').exists()).toBe(false);

        await pageButton(wrapper, 'Next page').trigger('click');
        await pageButton(wrapper, 'Next page').trigger('click');
        expect(titles(wrapper)).toEqual(['Story 21', 'Story 22', 'Story 23']);
        // The slug leads each story's meta line, under the title.
        expect(wrapper.findAll('.modal__list .row__meta').map((n) => n.text())).toEqual(['story-21 · backlog', 'story-22 · backlog', 'story-23 · backlog']);
        expect(wrapper.text()).toContain('Page 3 of 3');
        expect(pageButton(wrapper, 'Next page').exists()).toBe(false);

        await pageButton(wrapper, 'Previous page').trigger('click');
        expect(titles(wrapper)[0]).toBe('Story 11');
        expect(storyFetches()).toHaveLength(1);
    });

    it('hides the paging when every story fits on one page', async () => {
        const wrapper = mountPicker();
        await flushPromises();

        expect(wrapper.text()).not.toContain('Page 1');
        expect(pageButton(wrapper, 'Next page').exists()).toBe(false);
        expect(pageButton(wrapper, 'Previous page').exists()).toBe(false);
    });

    it('searches across every story and goes back to page 1', async () => {
        global.fetch = mockApi({ list: many(23) });
        const wrapper = mountPicker();
        await flushPromises();
        await pageButton(wrapper, 'Next page').trigger('click');
        await pageButton(wrapper, 'Next page').trigger('click');

        await wrapper.find('input[type="search"]').setValue('Story 0');

        expect(titles(wrapper)).toHaveLength(9);
        expect(titles(wrapper)[0]).toBe('Story 01');
        expect(wrapper.text()).not.toContain('Page');
    });

    it('keeps Create a new story and Remove from story on every page', async () => {
        global.fetch = mockApi({ list: many(23) });
        const wrapper = mountPicker({ user_story_id: 100, user_story: { slug: 'story-01', title: 'Story 01', status: 'backlog' } });
        await flushPromises();

        for (let page = 1; page <= 3; page += 1) {
            expect(button(wrapper, 'Create a new story')).toBeDefined();
            expect(button(wrapper, 'Remove from story')).toBeDefined();
            if (page < 3) await pageButton(wrapper, 'Next page').trigger('click');
        }
    });
});
