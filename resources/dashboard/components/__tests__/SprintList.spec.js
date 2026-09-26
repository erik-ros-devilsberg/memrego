import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SprintList from '../SprintList.vue';

const routerLinkStub = {
    'router-link': {
        props: ['to'],
        template: '<a :href="to"><slot /></a>',
    },
};

function sprint(overrides = {}) {
    return {
        id: 1,
        slug: '01-first-sprint',
        name: 'First sprint',
        status: 'proposed',
        stories_count: 2,
        shaped_by_name: 'Ada Agent',
        created_at: '2026-05-29T10:00:00.000000Z',
        ...overrides,
    };
}

// A fetch mock that answers the sprints index with the given list.
function mockApi({ index = [] } = {}) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/sprints')) {
            return { ok: true, status: 200, json: async () => ({ data: index }) };
        }
        throw new Error(`unexpected ${method} ${url}`);
    });
}

const mountOpts = (props = {}) => ({
    props: { slug: 'kopplr-werkt', ...props },
    global: { stubs: routerLinkStub },
});

describe('SprintList.vue', () => {
    afterEach(() => vi.restoreAllMocks());

    it('puts review sprints in their own group between active and recent', async () => {
        global.fetch = mockApi({
            index: [
                sprint({ id: 1, slug: '01-a', name: 'Prog A', status: 'in_progress' }),
                sprint({ id: 2, slug: '02-b', name: 'Review B', status: 'review' }),
                sprint({ id: 3, slug: '03-c', name: 'Done C', status: 'done' }),
            ],
        });
        const wrapper = mount(SprintList, mountOpts());
        await flushPromises();

        const titles = wrapper.findAll('.sprint-group').map((g) => g.find('h2, h3').text());
        expect(titles).toEqual(['Approved / In progress', 'In review', 'Recent']);
        expect(wrapper.findAll('.sprint-group')[1].text()).toContain('Review B');
        expect(wrapper.findAll('.sprint-group')[1].text()).toContain('in review');
    });

    it('groups sprints into Proposed, Approved/In progress, and Recent', async () => {
        global.fetch = mockApi({
            index: [
                sprint({ id: 1, slug: '01-a', name: 'Prop A', status: 'proposed' }),
                sprint({ id: 2, slug: '02-b', name: 'Appr B', status: 'approved' }),
                sprint({ id: 3, slug: '03-c', name: 'Prog C', status: 'in_progress' }),
                sprint({ id: 4, slug: '04-d', name: 'Done D', status: 'done' }),
                sprint({ id: 5, slug: '05-e', name: 'Cancel E', status: 'cancelled' }),
            ],
        });
        const wrapper = mount(SprintList, mountOpts());
        await flushPromises();

        const groups = wrapper.findAll('.sprint-group');
        expect(groups).toHaveLength(3);
        expect(groups[0].text()).toContain('Proposed');
        expect(groups[0].findAll('.row')).toHaveLength(1);
        expect(groups[1].text()).toContain('Approved');
        // approved + in_progress land in the same group
        expect(groups[1].findAll('.row')).toHaveLength(2);
        expect(groups[2].text()).toContain('Recent');
        expect(groups[2].findAll('.row')).toHaveLength(2);
    });

    it('hides empty groups', async () => {
        global.fetch = mockApi({ index: [sprint({ status: 'proposed' })] });
        const wrapper = mount(SprintList, mountOpts());
        await flushPromises();

        expect(wrapper.findAll('.sprint-group')).toHaveLength(1);
    });

    it('shows name, story count, status, shaper and an Open link per row', async () => {
        global.fetch = mockApi({
            index: [sprint({ slug: '07-build', name: 'Build it', stories_count: 3, shaped_by_name: 'Ada Agent' })],
        });
        const wrapper = mount(SprintList, mountOpts());
        await flushPromises();

        const row = wrapper.find('.row');
        expect(row.text()).toContain('Build it');
        expect(row.text()).toContain('3');
        expect(row.text()).toContain('Ada Agent');
        expect(row.find('a').attributes('href'))
            .toBe('/projects/kopplr-werkt/sprints/07-build');
    });

    it('shows the date range of a dated sprint, and the creation date of an undated one', async () => {
        global.fetch = mockApi({
            index: [
                sprint({ slug: 'dated', name: 'Dated', start_date: '2026-09-28', end_date: '2026-10-02' }),
                sprint({ slug: 'undated', name: 'Undated', start_date: null, end_date: null }),
            ],
        });
        const wrapper = mount(SprintList, mountOpts());
        await flushPromises();

        const [dated, undated] = wrapper.findAll('.row');
        expect(dated.text()).toContain('2026-09-28 – 2026-10-02');
        expect(undated.text()).toContain('2026-05-29');
        expect(undated.text()).not.toContain('–');
    });

    it('renders an empty message when there are no sprints', async () => {
        global.fetch = mockApi({ index: [] });
        const wrapper = mount(SprintList, mountOpts());
        await flushPromises();
        expect(wrapper.find('.sprint-list__empty').exists()).toBe(true);
    });
});
