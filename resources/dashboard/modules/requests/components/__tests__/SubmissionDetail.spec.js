import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SubmissionDetail from '../SubmissionDetail.vue';
import { useSubmissionsStore } from '../../stores/submissions.js';
import SubmissionForm from '../SubmissionForm.vue';

function submission(overrides = {}) {
    return {
        id: 24,
        type: 'feature',
        title: 'Render markdown',
        body: 'Fields show raw text.',
        status: 'new',
        user_story_id: null,
        user_story: null,
        decline_reason: null,
        filed_by: { id: 3, name: 'Ada' },
        created_at: '2026-09-24T10:00:00Z',
        can: { update: true, triage: true },
        ...overrides,
    };
}

// The picker and the decline dialog have their own specs; here they only need
// to show up when asked for.
const StoryPickerStub = { name: 'StoryPicker', props: ['slug', 'submission'], emits: ['close'], template: '<div class="picker-stub" />' };
const DeclineDialogStub = { name: 'DeclineDialog', props: ['slug', 'submission'], emits: ['close'], template: '<div class="decline-stub" />' };
const MoveDialogStub = { name: 'MoveDialog', props: ['slug', 'submission'], emits: ['close'], template: '<div class="move-stub" />' };
const CommentThreadStub = { name: 'CommentThread', props: ['slug', 'type', 'owner', 'version'], template: '<div class="thread-stub" />' };

function mountDetail(overrides = {}) {
    return mount(SubmissionDetail, {
        props: { slug: 'kopplr-werkt', submission: submission(overrides) },
        global: {
            stubs: {
                'router-link': { props: ['to'], template: '<a :href="to"><slot /></a>' },
                StoryPicker: StoryPickerStub,
                DeclineDialog: DeclineDialogStub,
                MoveDialog: MoveDialogStub,
                CommentThread: CommentThreadStub,
            },
        },
    });
}

const button = (wrapper, text) => wrapper.findAll('button').find((b) => b.text() === text);
const iconButton = (wrapper, label) => wrapper.find(`button[aria-label="${label}"]`);

describe('SubmissionDetail.vue', () => {
    beforeEach(() => {
        useSubmissionsStore().$patch({ project: 'kopplr-werkt' });
        document.cookie = 'XSRF-TOKEN=test-token';
        global.fetch = vi.fn(async (url) => {
            if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
            return { ok: true, status: 200, json: async () => ({ data: submission({ status: 'new' }) }) };
        });
    });
    afterEach(() => vi.restoreAllMocks());

    it('shows who filed the request and when, and the body, without repeating the row', () => {
        // Folded out under its row, which already carries the title and pill.
        const wrapper = mountDetail();

        expect(wrapper.find('h2').exists()).toBe(false);
        expect(wrapper.find('.card').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('Render markdown');
        expect(wrapper.find('.row__meta .row__slug').text()).toBe('#24');
        expect(wrapper.find('.row__meta').text()).toMatch(/^#24 · filed by Ada/);
        expect(wrapper.text()).toMatch(/24.*Sep|Sep.*24/);
        expect(wrapper.text()).toContain('Fields show raw text.');
    });

    it('names a deleted submitter as Deleted user', () => {
        const wrapper = mountDetail({ filed_by: null });

        expect(wrapper.find('.row__meta').text()).toMatch(/^#24 · filed by Deleted user/);
    });

    describe('votes', () => {
        const votes = (wrapper) => wrapper.find('.vote-control');
        const upButton = (wrapper) => wrapper.get('button[aria-label="Vote up"]');

        it('shows the tally at the end of the line under the title', () => {
            const wrapper = mountDetail({ status: 'new', up_votes: 3, down_votes: 1, my_vote: 'up' });

            expect(votes(wrapper).findAll('.vote-control__count').map((c) => c.text())).toEqual(['3', '1']);
            expect(votes(wrapper).classes()).toContain('page-bar__end');
            expect(upButton(wrapper).attributes('aria-pressed')).toBe('true');
        });

        it('votes on an open request through the store', async () => {
            const store = useSubmissionsStore();
            const vote = vi.spyOn(store, 'vote').mockResolvedValue(submission());
            const withdraw = vi.spyOn(store, 'withdrawVote').mockResolvedValue(submission());

            await upButton(mountDetail({ status: 'promoted', my_vote: null })).trigger('click');
            await upButton(mountDetail({ status: 'new', my_vote: 'up' })).trigger('click');
            await flushPromises();

            expect(vote).toHaveBeenCalledWith(24, 'up');
            expect(withdraw).toHaveBeenCalledWith(24);
        });

        it('locks the tally of a done or declined request', () => {
            expect(upButton(mountDetail({ status: 'done' })).attributes('disabled')).toBeDefined();
            expect(upButton(mountDetail({ status: 'declined' })).attributes('disabled')).toBeDefined();
            expect(upButton(mountDetail({ status: 'new' })).attributes('disabled')).toBeUndefined();
        });
    });

    it('carries the request\'s comment thread, for every viewer', () => {
        const wrapper = mountDetail({ can: {}, updated_at: '2026-10-02T10:00:00.000000Z' });

        const thread = wrapper.findComponent({ name: 'CommentThread' });
        expect(thread.exists()).toBe(true);
        expect(thread.props()).toMatchObject({ slug: 'kopplr-werkt', type: 'request', owner: 24, version: '2026-10-02T10:00:00.000000Z' });
    });

    it('opens the edit form from the pen, only for someone who may edit', async () => {
        const wrapper = mountDetail();
        await wrapper.find('[aria-label="Edit request"]').trigger('click');
        expect(wrapper.findComponent(SubmissionForm).exists()).toBe(true);

        const readOnly = mountDetail({ can: { update: false, triage: false } });
        expect(readOnly.find('[aria-label="Edit request"]').exists()).toBe(false);
    });

    it('offers a triager Decline and Add to story on a new request', async () => {
        const wrapper = mountDetail();

        await iconButton(wrapper, 'Decline').trigger('click');
        expect(wrapper.findComponent(DeclineDialogStub).exists()).toBe(true);

        await iconButton(wrapper, 'Add to story').trigger('click');
        expect(wrapper.findComponent(StoryPickerStub).exists()).toBe(true);
    });

    it('puts Decline, Add to story and Edit as icons in one centred group', () => {
        const wrapper = mountDetail();
        const group = wrapper.find('.action-group');

        for (const label of ['Decline', 'Add to story', 'Edit request']) {
            const b = group.find(`button[aria-label="${label}"]`);
            expect(b.exists()).toBe(true);
            expect(b.text()).toBe('');
            expect(b.find('svg').exists()).toBe(true);
        }
        expect(wrapper.find('.title-row [aria-label="Edit request"]').exists()).toBe(false);
    });

    it('shows the attached story on the story button, with no Decline', () => {
        const wrapper = mountDetail({
            status: 'promoted',
            user_story_id: 12,
            user_story: { slug: '12-markdown', title: 'Render Markdown in the Dashboard', status: 'backlog' },
        });

        const storyButton = button(wrapper, 'Story: Render Markdown in the Dashboard');
        expect(storyButton.exists()).toBe(true);
        expect(storyButton.attributes('title')).toBe('Story: Render Markdown in the Dashboard');
        expect(iconButton(wrapper, 'Decline').exists()).toBe(false);
    });

    it('shows a declined request with its reason and lets a triager reopen it', async () => {
        const wrapper = mountDetail({ status: 'declined', decline_reason: 'Out of scope for now' });

        expect(wrapper.text()).toContain('Out of scope for now');
        await iconButton(wrapper, 'Reopen').trigger('click');
        await flushPromises();

        const reopen = global.fetch.mock.calls.find(([url, opts]) => opts?.method === 'POST' && url.endsWith('/reopen'));
        expect(reopen[0]).toBe('/api/projects/kopplr-werkt/submissions/24/reopen');
    });

    it('shows a done request as shipped with its story, and no actions', () => {
        const wrapper = mountDetail({
            status: 'done',
            user_story_id: 9,
            user_story: { slug: '9-sprint-board', title: 'Sprint Board', status: 'done' },
        });

        expect(wrapper.text()).toContain('Shipped with');
        expect(wrapper.find('a[href="/projects/kopplr-werkt/stories/9-sprint-board"]').text()).toBe('Sprint Board');
        expect(wrapper.findAll('.action-group button')).toHaveLength(0);
        expect(iconButton(wrapper, 'Decline').exists()).toBe(false);
    });

    it('shows someone who cannot triage where their request ended up, without triage actions', () => {
        const wrapper = mountDetail({
            status: 'promoted',
            user_story_id: 12,
            user_story: { slug: '12-markdown', title: 'Markdown', status: 'backlog' },
            can: { update: true, triage: false },
        });

        expect(wrapper.text()).toContain('Covered by');
        expect(iconButton(wrapper, 'Decline').exists()).toBe(false);
        expect(button(wrapper, 'Story: Markdown')).toBeUndefined();
    });

    it('lets a member read someone else\'s request with no actions at all', () => {
        const wrapper = mountDetail({ can: { update: false, triage: false } });

        expect(wrapper.text()).toContain('filed by Ada');
        expect(wrapper.text()).toContain('Fields show raw text.');
        expect(wrapper.find('.action-group').exists()).toBe(false);
    });

    it('offers Move to whoever may move it, opening the move dialog', async () => {
        const wrapper = mountDetail({ can: { update: true, triage: false, move: true } });

        await iconButton(wrapper, 'Move to another project').trigger('click');

        expect(useSubmissionsStore().dialog).toBe('move');
        expect(wrapper.find('.move-stub').exists()).toBe(true);
        wrapper.findComponent(MoveDialogStub).vm.$emit('close');
        await flushPromises();
        expect(wrapper.find('.move-stub').exists()).toBe(false);
    });

    it('offers no Move when the server says not, nor on a done request', () => {
        expect(iconButton(mountDetail({ can: { update: true, triage: true, move: false } }), 'Move to another project').exists()).toBe(false);
        expect(iconButton(mountDetail({ status: 'done', can: { update: true, triage: true, move: true } }), 'Move to another project').exists()).toBe(false);
    });

    it('shows its images as thumbnails under the body, each opening large in the lightbox', async () => {
        const wrapper = mountDetail({ images: [{ id: 1, url: '/api/projects/kopplr-werkt/submissions/24/images/1' }, { id: 2, url: '/api/projects/kopplr-werkt/submissions/24/images/2' }] });

        const thumbs = wrapper.findAll('button[data-image]');
        expect(thumbs).toHaveLength(2);
        expect(thumbs[0].find('img').attributes('src')).toBe('/api/projects/kopplr-werkt/submissions/24/images/1');
        expect(wrapper.findComponent({ name: 'ImageLightbox' }).exists()).toBe(false);

        await thumbs[1].trigger('click');

        const lightbox = wrapper.findComponent({ name: 'ImageLightbox' });
        expect(lightbox.props('index')).toBe(1);
        expect(useSubmissionsStore().viewing).toBe(1);
        expect(lightbox.props('images')).toHaveLength(2);

        lightbox.vm.$emit('view', 0);
        await flushPromises();
        expect(wrapper.findComponent({ name: 'ImageLightbox' }).props('index')).toBe(0);

        lightbox.vm.$emit('close');
        await flushPromises();
        expect(wrapper.findComponent({ name: 'ImageLightbox' }).exists()).toBe(false);
    });
});
