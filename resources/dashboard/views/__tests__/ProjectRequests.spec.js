import { describe, it, expect, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import ProjectRequests from '../ProjectRequests.vue';
import { useSubmissionsStore } from '../../stores/submissions.js';

// Stand-ins for the list and the detail panel: they record what they are given
// and let a test emit, so only ProjectRequests' URL and selection wiring is
// under test. vi.mock is hoisted, so the stubs are built in vi.hoisted.
const { listProps, detailProps, SubmissionListStub, SubmissionDetailStub } = vi.hoisted(() => {
    const { defineComponent, h } = require('vue');
    const listProps = [];
    const detailProps = [];
    const SubmissionListStub = defineComponent({
        name: 'SubmissionList',
        props: { slug: String, filters: Object, selectedId: Number },
        emits: ['update:filters', 'update:page', 'select'],
        setup(props) {
            return () => {
                listProps.push({ filters: props.filters, selectedId: props.selectedId });
                return h('div');
            };
        },
    });
    const SubmissionDetailStub = defineComponent({
        name: 'SubmissionDetail',
        props: { slug: String, submission: Object },
        setup(props) {
            return () => {
                detailProps.push(props.submission);
                return h('div');
            };
        },
    });
    return { listProps, detailProps, SubmissionListStub, SubmissionDetailStub };
});

vi.mock('../../components/SubmissionList.vue', () => ({ default: SubmissionListStub }));
vi.mock('../../components/SubmissionDetail.vue', () => ({ default: SubmissionDetailStub }));

async function mountAt(path, { items = [], one = null } = {}) {
    global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: one }) }));
    useSubmissionsStore().for('kopplr-werkt').items = items;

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
        detailProps.length = 0;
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

    it('keeps the selection in the URL and shows that request on the right', async () => {
        const items = [{ id: 1, title: 'First' }, { id: 2, title: 'Second' }];
        const { wrapper, router } = await mountAt('/projects/kopplr-werkt/requests', { items });

        list(wrapper).vm.$emit('select', 2);
        await flushPromises();

        expect(router.currentRoute.value.query).toEqual({ request: '2' });
        expect(listProps.at(-1).selectedId).toBe(2);
        expect(detailProps.at(-1)).toEqual({ id: 2, title: 'Second' });
    });

    it('shows the first request when none is selected', async () => {
        await mountAt('/projects/kopplr-werkt/requests', { items: [{ id: 5, title: 'Top' }, { id: 6, title: 'Next' }] });

        expect(detailProps.at(-1)).toEqual({ id: 5, title: 'Top' });
        expect(listProps.at(-1).selectedId).toBe(5);
    });

    it('fetches a deep-linked request that is not on the current page', async () => {
        await mountAt('/projects/kopplr-werkt/requests?request=42', {
            items: [{ id: 1, title: 'On the page' }],
            one: { id: 42, title: 'Linked' },
        });

        expect(global.fetch.mock.calls[0][0]).toBe('/api/projects/kopplr-werkt/submissions/42');
        expect(detailProps.at(-1)).toEqual({ id: 42, title: 'Linked' });
    });
});
