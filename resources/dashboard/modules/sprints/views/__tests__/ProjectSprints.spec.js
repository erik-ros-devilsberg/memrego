import { describe, it, expect, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import ProjectSprints from '../ProjectSprints.vue';
import { useSprintsStore } from '../../stores/sprints.js';

// A stand-in for the list (whose cards link to the sprint pages), so only the
// page's URL wiring is under test.
const { ListStub } = vi.hoisted(() => {
    const { defineComponent, h } = require('vue');
    return {
        ListStub: defineComponent({
            name: 'SprintList',
            props: { slug: String },
            emits: ['created'],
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
        routes: [
            { path: '/projects/:slug/sprints', component: ProjectSprints, props: true },
            { path: '/projects/:slug/sprints/:sprintSlug', name: 'sprint-detail', component: { template: '<div />' } },
        ],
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
    });

    it('sends an old ?sprint= link on to that sprint\'s page', async () => {
        const { router } = await mountAt('/projects/kw/sprints?sprint=review', SPRINTS);

        expect(router.currentRoute.value.path).toBe('/projects/kw/sprints/review');
    });

    it('opens a newly planned sprint on its page', async () => {
        const { wrapper, router } = await mountAt('/projects/kw/sprints', SPRINTS);

        list(wrapper).vm.$emit('created', 'next');
        await flushPromises();

        expect(router.currentRoute.value.path).toBe('/projects/kw/sprints/next');
    });
});
