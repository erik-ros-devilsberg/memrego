import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import SubmissionDetail from '../SubmissionDetail.vue';
import { useSubmissionsStore } from '../../stores/submissions.js';
import SubmissionForm from '../SubmissionForm.vue';
import { action, actionNames } from '../../../../test-find.js';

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
        can: { update: true, triage: true, vote: true },
        ...overrides,
    };
}

// The picker has its own spec; here it only needs to show up when asked for.
const StoryPickerStub = { name: 'StoryPicker', props: ['slug', 'submission'], emits: ['close'], template: '<div class="picker-stub" />' };
const MoveDialogStub = { name: 'MoveDialog', props: ['slug', 'submission'], emits: ['close'], template: '<div class="move-stub" />' };
const CommentThreadStub = { name: 'CommentThread', props: ['slug', 'type', 'owner', 'version'], template: '<div class="thread-stub" />' };

function mountDetail(overrides = {}) {
    return mount(SubmissionDetail, {
        props: { slug: 'kopplr-werkt', submission: submission(overrides) },
        global: {
            stubs: {
                'router-link': { props: ['to'], template: '<a :href="to"><slot /></a>' },
                StoryPicker: StoryPickerStub,
                MoveDialog: MoveDialogStub,
                CommentThread: CommentThreadStub,
            },
        },
    });
}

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
        // The number is on the row above; it is not repeated here.
        expect(wrapper.find('.row__slug').exists()).toBe(false);
        expect(wrapper.find('.row__meta').text()).toMatch(/^filed by Ada/);
        expect(wrapper.text()).toMatch(/24.*Sep|Sep.*24/);
        expect(wrapper.text()).toContain('Fields show raw text.');
    });

    it('names a deleted submitter as Deleted user', () => {
        const wrapper = mountDetail({ filed_by: null });

        expect(wrapper.find('.row__meta').text()).toMatch(/^filed by Deleted user/);
    });

    it('leaves voting to the row above it', () => {
        expect(mountDetail().find('.vote-control').exists()).toBe(false);
    });

    it('carries the request\'s comment thread, for every viewer', () => {
        const wrapper = mountDetail({ can: {}, updated_at: '2026-10-02T10:00:00.000000Z' });

        const thread = wrapper.findComponent({ name: 'CommentThread' });
        expect(thread.exists()).toBe(true);
        expect(thread.props()).toMatchObject({ slug: 'kopplr-werkt', type: 'request', owner: 24, version: '2026-10-02T10:00:00.000000Z' });
    });

    it('opens the edit form from the pen, only for someone who may edit', async () => {
        const wrapper = mountDetail();
        await wrapper.find('[data-action="edit-request"]').trigger('click');
        expect(wrapper.findComponent(SubmissionForm).exists()).toBe(true);

        const readOnly = mountDetail({ can: { update: false, triage: false } });
        expect(readOnly.find('[data-action="edit-request"]').exists()).toBe(false);
    });

    // The same two groups in every state: the story, then Edit and Move. The
    // status is decided in the form behind Edit.
    const groups = (wrapper) => wrapper.findAll('.action-group > .segmented');

    it('opens the story picker for a triager', async () => {
        const wrapper = mountDetail();

        await action(wrapper, 'story').trigger('click');
        expect(wrapper.findComponent(StoryPickerStub).exists()).toBe(true);
    });

    it.each(['new', 'promoted', 'declined'])('offers a triager the story, Edit and Move on a %s request', (status) => {
        const wrapper = mountDetail({ status, can: { update: true, triage: true, move: true } });

        expect(groups(wrapper).map(actionNames)).toEqual([['story'], ['edit-request', 'move-to-another-project']]);
    });

    it('lets a triager edit a done request, so its status can change back, but not its submitter', () => {
        const actions = (can) => actionNames(mountDetail({ status: 'done', can }));

        expect(actions({ update: true, triage: true, move: true })).toEqual(['story', 'edit-request']);
        expect(actions({ update: true, triage: false, move: true })).toEqual([]);
    });

    it('names the attached story on its button', async () => {
        const wrapper = mountDetail({ status: 'promoted', user_story_id: 12, user_story: { slug: '12-markdown', title: 'Render Markdown in the Dashboard', status: 'backlog' } });
        const button = action(wrapper, 'story');

        expect(button.attributes('title')).toContain('Render Markdown in the Dashboard');
        await button.trigger('click');
        expect(useSubmissionsStore().dialog).toBe('story');
    });

    it('shows a declined request with its reason', () => {
        expect(mountDetail({ status: 'declined', decline_reason: 'Out of scope for now' }).text()).toContain('Out of scope for now');
    });

    it('shows someone who cannot triage a done request as shipped with its story, and no actions', () => {
        const wrapper = mountDetail({
            status: 'done',
            user_story_id: 9,
            user_story: { slug: '9-sprint-board', title: 'Sprint Board', status: 'done' },
            can: { update: true, triage: false },
        });

        expect(wrapper.find('a[href="/projects/kopplr-werkt/stories/9-sprint-board"]').text()).toBe('Sprint Board');
        expect(wrapper.findAll('.action-group button')).toHaveLength(0);
    });

    it('shows someone who cannot triage where their request ended up, without triage actions', () => {
        const wrapper = mountDetail({
            status: 'promoted',
            user_story_id: 12,
            user_story: { slug: '12-markdown', title: 'Markdown', status: 'backlog' },
            can: { update: true, triage: false },
        });

        expect(wrapper.find('a[href="/projects/kopplr-werkt/stories/12-markdown"]').exists()).toBe(true);
        expect(action(wrapper, 'story').exists()).toBe(false);
    });

    it('lets a member read someone else\'s request with no actions at all', () => {
        const wrapper = mountDetail({ can: { update: false, triage: false } });

        expect(wrapper.text()).toContain('Ada');
        expect(wrapper.text()).toContain('Fields show raw text.');
        expect(wrapper.find('.action-group').exists()).toBe(false);
    });

    it('gives someone who cannot triage only Edit and Move, in the same order', () => {
        const wrapper = mountDetail({ can: { update: true, triage: false, move: true } });

        expect(groups(wrapper).map(actionNames)).toEqual([['edit-request', 'move-to-another-project']]);
    });

    it('offers Move to whoever may move it, opening the move dialog', async () => {
        const wrapper = mountDetail({ can: { update: true, triage: false, move: true } });

        await action(wrapper, 'move-to-another-project').trigger('click');

        expect(useSubmissionsStore().dialog).toBe('move');
        expect(wrapper.find('.move-stub').exists()).toBe(true);
        wrapper.findComponent(MoveDialogStub).vm.$emit('close');
        await flushPromises();
        expect(wrapper.find('.move-stub').exists()).toBe(false);
    });

    it('offers no Move when the server says not, nor on a done request', () => {
        expect(action(mountDetail({ can: { update: true, triage: true, move: false } }), 'move-to-another-project').exists()).toBe(false);
        expect(action(mountDetail({ status: 'done', can: { update: true, triage: true, move: true } }), 'move-to-another-project').exists()).toBe(false);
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
