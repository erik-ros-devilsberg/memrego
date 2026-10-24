import { describe, it, expect, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import ProjectRequests from '../ProjectRequests.vue';
import { useSubmissionsStore } from '../../stores/submissions.js';
import { useLiveEventsStore } from '../../../live/stores/liveEvents.js';

// A stand-in for the list: it records what it is given and lets a test emit,
// so only ProjectRequests' URL and open-request wiring is under test (the list
// folds the open request out itself). vi.mock is hoisted, so the stub is built
// in vi.hoisted.
const { listProps, SubmissionListStub } = vi.hoisted(() => {
    const { defineComponent, h } = require('vue');
    const listProps = [];
    const SubmissionListStub = defineComponent({
        name: 'SubmissionList',
        props: { slug: String, filters: Object },
        emits: ['update:filters', 'update:page', 'select'],
        setup(props) {
            return () => {
                listProps.push({ filters: props.filters });
                return h('div');
            };
        },
    });
    return { listProps, SubmissionListStub };
});

vi.mock('../../components/SubmissionList.vue', () => ({ default: SubmissionListStub }));

async function mountAt(path, { items = [] } = {}) {
    global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: null }) }));
    const store = useSubmissionsStore();
    store.$patch({ project: 'kopplr-werkt', loaded: true });
    items.forEach((row) => store.apply(row));

    const router = createRouter({
        history: createMemoryHistory(),
        routes: [{ path: '/projects/:slug/requests', component: ProjectRequests, props: true }],
    });
    router.push(path);
    await router.isReady();
    const wrapper = mount(ProjectRequests, {
        props: { slug: 'kopplr-werkt' },
        global: { plugins: [router] },
    });
    await flushPromises();
    return { wrapper, router };
}

const list = (wrapper) => wrapper.findComponent(SubmissionListStub);

describe('ProjectRequests.vue', () => {
    afterEach(() => {
        listProps.length = 0;
        vi.restoreAllMocks();
    });

    it('passes the URL filters and page to the list, with Active as the default status', async () => {
        await mountAt('/projects/kopplr-werkt/requests?q=login&page=2&other=x');
        expect(listProps.at(-1).filters).toEqual({ status: 'active', type: '', q: 'login', page: 2 });

        await mountAt('/projects/kopplr-werkt/requests?status=all&type=bug');
        expect(listProps.at(-1).filters).toEqual({ status: 'all', type: 'bug', q: '', page: 1 });
    });

    it('writes filter changes to the URL, back on page 1, leaving the default status out', async () => {
        const { wrapper, router } = await mountAt('/projects/kopplr-werkt/requests?page=3&request=4');

        list(wrapper).vm.$emit('update:filters', { status: 'active', type: 'bug', q: 'dark mode' });
        await flushPromises();

        expect(router.currentRoute.value.query).toEqual({ type: 'bug', q: 'dark mode', request: '4' });
    });

    it('writes the page to the URL, keeping the filters', async () => {
        const { wrapper, router } = await mountAt('/projects/kopplr-werkt/requests?status=declined');

        list(wrapper).vm.$emit('update:page', 2);
        await flushPromises();

        expect(router.currentRoute.value.query).toEqual({ status: 'declined', page: '2' });
    });

    it('is one centred list, with no side panel', async () => {
        const { wrapper } = await mountAt('/projects/kopplr-werkt/requests');

        expect(wrapper.classes()).toContain('list-page');
    });

    it('keeps the open request in the URL and opens it in the store', async () => {
        const items = [{ id: 1, title: 'First' }, { id: 2, title: 'Second' }];
        const { wrapper, router } = await mountAt('/projects/kopplr-werkt/requests', { items });

        list(wrapper).vm.$emit('select', 2);
        await flushPromises();

        expect(router.currentRoute.value.query).toEqual({ request: '2' });
        expect(useSubmissionsStore().openId).toBe(2);
    });

    it('folds the open request closed when the list asks for none', async () => {
        const items = [{ id: 2, title: 'Second' }];
        const { wrapper, router } = await mountAt('/projects/kopplr-werkt/requests?request=2&type=bug', { items });

        list(wrapper).vm.$emit('select', null);
        await flushPromises();

        expect(router.currentRoute.value.query).toEqual({ type: 'bug' });
        expect(useSubmissionsStore().openId).toBeNull();
    });

    it('opens nothing by default', async () => {
        await mountAt('/projects/kopplr-werkt/requests', { items: [{ id: 5, title: 'Top' }, { id: 6, title: 'Next' }] });

        expect(useSubmissionsStore().openId).toBeNull();
    });

    it('opens a deep-linked request through the store, without a fetch', async () => {
        await mountAt('/projects/kopplr-werkt/requests?request=42', { items: [{ id: 1, title: 'On the page' }] });

        expect(global.fetch).not.toHaveBeenCalled();
        expect(useSubmissionsStore().openId).toBe(42);
    });

    it('counts opening a request, from a link or the list, as interacting with it', async () => {
        const live = useLiveEventsStore();
        live.receive({ project: 'kopplr-werkt', messages: ['x'], changes: [{ type: 'request', id: 4, deleted: false }] });
        live.receive({ project: 'kopplr-werkt', messages: ['x'], changes: [{ type: 'request', id: 5, deleted: false }] });

        const { wrapper } = await mountAt('/projects/kopplr-werkt/requests?request=4', { items: [{ id: 4 }, { id: 5 }] });
        expect(live.isChanged('kopplr-werkt', 'request:4')).toBe(false);
        expect(live.events.map((e) => e.changes[0].id)).toEqual([5]);

        list(wrapper).vm.$emit('select', 5);
        await flushPromises();
        expect(live.isChanged('kopplr-werkt', 'request:5')).toBe(false);
        expect(live.events).toHaveLength(0);
    });
});
