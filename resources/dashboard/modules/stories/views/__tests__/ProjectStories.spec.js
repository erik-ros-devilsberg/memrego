import { describe, it, expect, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import ProjectStories from '../ProjectStories.vue';

// A stand-in for the list, so only the page's URL wiring is under test.
const { StoryListStub } = vi.hoisted(() => {
    const { defineComponent, h } = require('vue');
    const StoryListStub = defineComponent({
        name: 'StoryList',
        props: { slug: String, filters: Object, selected: String },
        emits: ['update:filters', 'update:page', 'created', 'select'],
        setup: () => () => h('div'),
    });
    return { StoryListStub };
});

vi.mock('../../components/StoryList.vue', () => ({ default: StoryListStub }));

async function mountAt(path) {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/projects/:slug/stories', component: ProjectStories, props: true },
            { path: '/projects/:slug/stories/:storySlug', component: { render: () => null } },
        ],
    });
    router.push(path);
    await router.isReady();
    const wrapper = mount(ProjectStories, { props: { slug: 'kw' }, global: { plugins: [router] } });
    await flushPromises();
    return { wrapper, router, list: () => wrapper.findComponent(StoryListStub) };
}

describe('ProjectStories', () => {
    it('reads the filters from the URL, Active by default', async () => {
        const { list } = await mountAt('/projects/kw/stories');
        expect(list().props('filters')).toEqual({ status: 'active', q: '', page: 1 });

        const other = await mountAt('/projects/kw/stories?status=done&q=board&page=3');
        expect(other.list().props('filters')).toEqual({ status: 'done', q: 'board', page: 3 });
    });

    it('a filter change writes the URL, leaves out the default and goes back to page 1', async () => {
        const { list, router } = await mountAt('/projects/kw/stories?page=2');

        list().vm.$emit('update:filters', { status: 'archived', q: 'x' });
        await flushPromises();
        expect(router.currentRoute.value.query).toEqual({ status: 'archived', q: 'x' });

        list().vm.$emit('update:filters', { status: 'active', q: '' });
        await flushPromises();
        expect(router.currentRoute.value.query).toEqual({});
    });

    it('paging keeps the filters', async () => {
        const { list, router } = await mountAt('/projects/kw/stories?status=done');

        list().vm.$emit('update:page', 2);
        await flushPromises();
        expect(router.currentRoute.value.query).toEqual({ status: 'done', page: '2' });
    });

    it('opens a created story on its page', async () => {
        const { list, router } = await mountAt('/projects/kw/stories');

        list().vm.$emit('created', { slug: '07-new' });
        await flushPromises();
        expect(router.currentRoute.value.path).toBe('/projects/kw/stories/07-new');
    });

    it('is one centred list', async () => {
        const { wrapper } = await mountAt('/projects/kw/stories');

        expect(wrapper.classes()).toContain('list-page');
    });

    it('keeps the open story in the URL and hands it to the list; nothing is open by default', async () => {
        const { router, list } = await mountAt('/projects/kw/stories?status=done');
        expect(list().props('selected')).toBeNull();

        list().vm.$emit('select', '03-third');
        await flushPromises();

        expect(router.currentRoute.value.query).toEqual({ status: 'done', story: '03-third' });
        expect(list().props('selected')).toBe('03-third');
    });

    it('folds the open story closed when the list asks for none', async () => {
        const { router, list } = await mountAt('/projects/kw/stories?story=03-third');

        list().vm.$emit('select', null);
        await flushPromises();

        expect(router.currentRoute.value.query).toEqual({});
    });
});
