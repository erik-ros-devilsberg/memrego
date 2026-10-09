import { describe, it, expect, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import ProjectSprints from '../ProjectSprints.vue';
import { useSprintsStore } from '../../stores/sprints.js';

// A stand-in for the list (which folds the open sprint out itself), so only the
// page's URL wiring is under test.
const { ListStub } = vi.hoisted(() => {
    const { defineComponent, h } = require('vue');
    return {
        ListStub: defineComponent({
            name: 'SprintList',
            props: { slug: String, selected: String },
            emits: ['select'],
            setup: () => () => h('div'),
        }),
    };
});

vi.mock('../../components/SprintList.vue', () => ({ default: ListStub }));

async function mountAt(path, sprints) {
    global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: sprints }) }));
    const bucket = useSprintsStore().for('kw');
    bucket.sprints = sprints;
    bucket.loaded = true;
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [{ path: '/projects/:slug/sprints', component: ProjectSprints, props: true }],
    });
    router.push(path);
    await router.isReady();
    const wrapper = mount(ProjectSprints, { props: { slug: 'kw' }, global: { plugins: [router] } });
    await flushPromises();
    return { wrapper, router };
}

const SPRINTS = [
    { id: 1, slug: 'proposed', status: 'proposed' },
    { id: 2, slug: 'review', status: 'review' },
    { id: 3, slug: 'running', status: 'in_progress' },
];

describe('ProjectSprints', () => {
    const list = (wrapper) => wrapper.findComponent(ListStub);

    it('is one centred list, with no side panel', async () => {
        const { wrapper } = await mountAt('/projects/kw/sprints', SPRINTS);

        expect(wrapper.classes()).toContain('list-page');
        expect(wrapper.find('.sticky').exists()).toBe(false);
    });

    it('opens nothing by default', async () => {
        const { wrapper } = await mountAt('/projects/kw/sprints', SPRINTS);

        expect(list(wrapper).props('selected')).toBeNull();
    });

    it('keeps the open sprint in the URL and hands it to the list', async () => {
        const { wrapper, router } = await mountAt('/projects/kw/sprints?sprint=review', SPRINTS);
        expect(list(wrapper).props('selected')).toBe('review');

        list(wrapper).vm.$emit('select', 'proposed');
        await flushPromises();
        expect(router.currentRoute.value.query).toEqual({ sprint: 'proposed' });
        expect(list(wrapper).props('selected')).toBe('proposed');
    });

    it('folds the open sprint closed when the list asks for none', async () => {
        const { wrapper, router } = await mountAt('/projects/kw/sprints?sprint=review', SPRINTS);

        list(wrapper).vm.$emit('select', null);
        await flushPromises();
        expect(router.currentRoute.value.query).toEqual({});
        expect(list(wrapper).props('selected')).toBeNull();
    });
});
