import { describe, it, expect, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import ProjectSection from '../ProjectSection.vue';

// Stand-in for SubmissionList: records the filters it is given and lets the
// test emit a change, so only ProjectSection's URL wiring is under test.
// vi.mock is hoisted, so the stub is built in vi.hoisted.
const { received, SubmissionListStub } = vi.hoisted(() => {
    const { defineComponent, h } = require('vue');
    const received = [];
    const SubmissionListStub = defineComponent({
        name: 'SubmissionList',
        props: { slug: String, filters: Object },
        emits: ['update:filters'],
        setup(props) {
            return () => {
                received.push(props.filters);
                return h('div', { class: 'stub' });
            };
        },
    });
    return { received, SubmissionListStub };
});

vi.mock('../../components/SubmissionList.vue', () => ({ default: SubmissionListStub }));

async function mountAt(path) {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [{ path: '/projects/:slug/requests', component: ProjectSection, props: (route) => ({ slug: route.params.slug, section: 'submissions' }) }],
    });
    router.push(path);
    await router.isReady();
    const wrapper = mount(ProjectSection, {
        props: { slug: 'kopplr-werkt', section: 'submissions' },
        global: { plugins: [router] },
    });
    await flushPromises();
    return { wrapper, router };
}

describe('ProjectSection.vue (requests)', () => {
    afterEach(() => { received.length = 0; });

    it('passes the URL query to the request list as filters', async () => {
        await mountAt('/projects/kopplr-werkt/requests?status=new&q=login&other=x');

        expect(received.at(-1)).toEqual({ status: 'new', type: '', q: 'login' });
    });

    it('writes filter changes back to the URL, dropping empty values', async () => {
        const { wrapper, router } = await mountAt('/projects/kopplr-werkt/requests');

        wrapper.findComponent(SubmissionListStub).vm.$emit('update:filters', { status: '', type: 'bug', q: 'dark mode' });
        await flushPromises();

        expect(router.currentRoute.value.query).toEqual({ type: 'bug', q: 'dark mode' });
        expect(received.at(-1)).toEqual({ status: '', type: 'bug', q: 'dark mode' });
    });
});
