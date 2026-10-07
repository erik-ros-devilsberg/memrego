import { describe, it, expect, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import ProjectSprints from '../ProjectSprints.vue';
import { useSprintsStore } from '../../stores/sprints.js';

// Stand-ins for the list and the panel, so only the page's selection wiring is
// under test.
const { ListStub, PanelStub } = vi.hoisted(() => {
    const { defineComponent, h } = require('vue');
    return {
        ListStub: defineComponent({
            name: 'SprintList',
            props: { slug: String, selected: String },
            emits: ['select'],
            setup: () => () => h('div'),
        }),
        PanelStub: defineComponent({
            name: 'SprintPanel',
            props: { slug: String, sprintSlug: String },
            setup: () => () => h('div'),
        }),
    };
});

vi.mock('../../components/SprintList.vue', () => ({ default: ListStub }));
vi.mock('../../components/SprintPanel.vue', () => ({ default: PanelStub }));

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
    it('selects the running sprint on open', async () => {
        const { wrapper } = await mountAt('/projects/kw/sprints', SPRINTS);

        expect(wrapper.findComponent(ListStub).props('selected')).toBe('running');
        expect(wrapper.findComponent(PanelStub).props('sprintSlug')).toBe('running');
    });

    it('falls back to the first sprint when none is running', async () => {
        const { wrapper } = await mountAt('/projects/kw/sprints', SPRINTS.slice(0, 1));
        expect(wrapper.findComponent(PanelStub).props('sprintSlug')).toBe('proposed');
    });

    it('keeps the selection in the URL', async () => {
        const { wrapper, router } = await mountAt('/projects/kw/sprints?sprint=review', SPRINTS);
        expect(wrapper.findComponent(PanelStub).props('sprintSlug')).toBe('review');

        wrapper.findComponent(ListStub).vm.$emit('select', 'proposed');
        await flushPromises();
        expect(router.currentRoute.value.query).toEqual({ sprint: 'proposed' });
        expect(wrapper.findComponent(PanelStub).props('sprintSlug')).toBe('proposed');
    });

    it('shows no panel without sprints', async () => {
        const { wrapper } = await mountAt('/projects/kw/sprints', []);
        expect(wrapper.findComponent(PanelStub).exists()).toBe(false);
    });
});
