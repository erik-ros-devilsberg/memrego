import { describe, it, expect, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import ProjectDetail from '../ProjectDetail.vue';

const mountOpts = {
    props: { slug: 'kopplr-werkt' },
    global: {
        stubs: {
            'router-link': {
                props: ['to'],
                template: '<a :href="to"><slot /></a>',
            },
        },
    },
};

function mockFetch(payload, { ok = true, status = 200 } = {}) {
    // The detail view loads the project; the StoryList and SubmissionList
    // children load their own nested collections. Answer those with empty sets
    // so these tests stay focused on the detail view's own behaviour.
    return vi.fn((url) => {
        if (typeof url === 'string' && (url.endsWith('/stories') || url.endsWith('/submissions'))) {
            return Promise.resolve({
                ok: true,
                status: 200,
                json: () => Promise.resolve({ data: [], meta: { can_create: false } }),
            });
        }
        return Promise.resolve({ ok, status, json: () => Promise.resolve(payload) });
    });
}

function project(overrides = {}) {
    return {
        data: {
            id: 1,
            slug: 'kopplr-werkt',
            name: 'Kopplr Werkt',
            description: 'A brand.',
            status: 'active',
            repo_url: 'https://example.com/repo',
            config: [],
            ...overrides,
        },
    };
}

describe('ProjectDetail.vue', () => {
    afterEach(() => vi.restoreAllMocks());

    it('renders project metadata after a successful fetch', async () => {
        global.fetch = mockFetch(project());
        const wrapper = mount(ProjectDetail, mountOpts);
        await flushPromises();

        expect(wrapper.text()).toContain('Kopplr Werkt');
        expect(wrapper.text()).toContain('A brand.');
        // The kind badge is gone (story 21 removed the kind enum).
        expect(wrapper.find('.badge').exists()).toBe(false);
        expect(wrapper.find('.status-dot--active').exists()).toBe(true);
        expect(wrapper.find('.project-detail__repo').attributes('href')).toBe('https://example.com/repo');
    });

    it('shows a no-access page on a 404', async () => {
        global.fetch = mockFetch({}, { ok: false, status: 404 });
        const wrapper = mount(ProjectDetail, mountOpts);
        await flushPromises();

        expect(wrapper.text()).toContain("don't have access");
        expect(wrapper.findAll('.project-detail__section')).toHaveLength(0);
    });
});
