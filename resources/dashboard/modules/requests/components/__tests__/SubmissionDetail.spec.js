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
        can: { update: true, triage: true, vote: true },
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

    describe('a promoted request, for a triager (mockup B)', () => {
        const promoted = (overrides = {}) => mountDetail({
            status: 'promoted',
            user_story_id: 12,
            user_story: { slug: '12-markdown', title: 'Render Markdown in the Dashboard', status: 'backlog' },
            ...overrides,
        });
        const groups = (wrapper) => wrapper.findAll('.action-group > .segmented');

        it('shows the story on its own button, which opens the story picker', async () => {
            const wrapper = promoted();
            const storyButton = button(wrapper, 'Story: Render Markdown in the Dashboard');

            expect(storyButton.attributes('title')).toBe('Story: Render Markdown in the Dashboard');
            await storyButton.trigger('click');

            expect(useSubmissionsStore().dialog).toBe('story');
            expect(wrapper.findComponent(StoryPickerStub).exists()).toBe(true);
        });

        it('puts the story, the status and Edit in three groups', () => {
            const wrapper = promoted();
            const labels = (group) => group.findAll('button').map((b) => b.attributes('aria-label') ?? b.text());

            expect(groups(wrapper).map(labels)).toEqual([
                ['Story: Render Markdown in the Dashboard'],
                ['Back to new', 'Decline', 'Done'],
                ['Edit request'],
            ]);
        });

        it('sets the status by hand, the story staying attached', async () => {
            const wrapper = promoted();

            await iconButton(wrapper, 'Back to new').trigger('click');
            await iconButton(wrapper, 'Done').trigger('click');
            await flushPromises();
            const posted = global.fetch.mock.calls.filter(([, opts]) => opts?.method === 'POST').map(([url]) => url);
            expect(posted).toContain('/api/projects/kopplr-werkt/submissions/24/reopen');
            expect(posted).toContain('/api/projects/kopplr-werkt/submissions/24/done');

            await iconButton(wrapper, 'Decline').trigger('click');
            expect(wrapper.findComponent(DeclineDialogStub).exists()).toBe(true);
        });

        it('offers each status but the one it has', () => {
            const statuses = (status) => groups(promoted({ status })).at(1).findAll('button').map((b) => b.attributes('aria-label'));

            expect(statuses('declined')).toEqual(['Back to new', 'Done']);
            expect(statuses('done')).toEqual(['Back to new', 'Decline']);
            expect(statuses('new')).toEqual(['Decline', 'Done']);
        });
    });

    it('shows a declined request with its reason and lets a triager reopen it', async () => {
        const wrapper = mountDetail({ status: 'declined', decline_reason: 'Out of scope for now' });

        expect(wrapper.text()).toContain('Out of scope for now');
        await iconButton(wrapper, 'Reopen').trigger('click');
        await flushPromises();

        const reopen = global.fetch.mock.calls.find(([url, opts]) => opts?.method === 'POST' && url.endsWith('/reopen'));
        expect(reopen[0]).toBe('/api/projects/kopplr-werkt/submissions/24/reopen');
    });

    it('shows someone who cannot triage a done request as shipped with its story, and no actions', () => {
        const wrapper = mountDetail({
            status: 'done',
            user_story_id: 9,
            user_story: { slug: '9-sprint-board', title: 'Sprint Board', status: 'done' },
            can: { update: true, triage: false },
        });

        expect(wrapper.text()).toContain('Shipped with');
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
