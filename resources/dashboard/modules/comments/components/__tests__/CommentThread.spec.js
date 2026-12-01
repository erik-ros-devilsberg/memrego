import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { setActivePinia, createPinia } from 'pinia';
import CommentThread from '../CommentThread.vue';
import ConfirmDialog from '../../../../shared/components/ConfirmDialog.vue';
import { useCommentsStore } from '../../stores/comments.js';
import { useProjectsStore } from '../../../projects/stores/projects.js';
import { ApiError } from '../../../../shared/api.js';

function comment(overrides = {}) {
    return {
        id: 1,
        body: 'A thought',
        author: { id: 7, name: 'Ada' },
        created_at: '2026-09-24T10:00:00.000000Z',
        edited: false,
        can: { update: false, delete: false },
        ...overrides,
    };
}

// Seed the store directly and stub load, so the panel renders a known list.
// The project says whether the viewer may comment (an archived one: no).
function seed(items, { comment: canComment = true } = {}) {
    useProjectsStore().apply({ id: 1, slug: 'kopplr-werkt', name: 'Kopplr Werkt', status: 'active', can: { comment: canComment } });
    const store = useCommentsStore();
    store.project = 'kopplr-werkt';
    store.type = 'story';
    store.key = '01-first';
    store.byId = Object.fromEntries(items.map((c) => [c.id, c]));
    store.loaded = true;
    vi.spyOn(store, 'load').mockResolvedValue();
    return store;
}

const mountOpts = { props: { slug: 'kopplr-werkt', type: 'story', owner: '01-first', version: '2026-10-01T10:00:00.000000Z' } };

// Comment actions are icon buttons named "Edit comment" / "Delete comment".
const buttonsLabelled = (w, label) => w.findAll('button')
    .filter((b) => b.text() === label || b.attributes('aria-label') === `${label} comment`);

describe('CommentThread.vue', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('renders comments oldest first, like a conversation, with the count in the heading', async () => {
        seed([comment({ id: 2, body: 'Newer', author: { id: 8, name: 'Bo' } }), comment({ id: 1, body: 'Older' })]);
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        const items = wrapper.findAll('li');
        expect(items).toHaveLength(2);
        expect(items[0].text()).toContain('Ada');
        expect(items[0].text()).toContain('Older');
        expect(items[1].text()).toContain('Bo');
        // The count is on the story page's Comments tab, not repeated here.
        expect(wrapper.find('h3').exists()).toBe(false);
    });

    it('puts the comment box after the comments', async () => {
        seed([comment()]);
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        const html = wrapper.html();
        expect(html.indexOf('<li')).toBeLessThan(html.indexOf('aria-label="Add a comment"'));
    });

    it('offers no comment box where the project takes no comments (an archived one)', async () => {
        seed([comment()], { comment: false });
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        expect(wrapper.find('textarea[name="body"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('A thought');
    });

    it('shows an empty state when there are no comments', async () => {
        seed([]);
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        expect(wrapper.text()).toContain('No comments yet');
    });

    it('labels an authorless comment as from a deleted user', async () => {
        seed([comment({ author: null })]);
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        expect(wrapper.find('li').text()).toContain('Deleted user');
    });

    it('names an agent with its person, as chat does', async () => {
        seed([comment({ agent: 'Builder' })]);
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        expect(wrapper.find('li').text()).toContain('Builder for Ada');
    });

    it('marks edited comments', async () => {
        seed([comment({ id: 2, edited: true }), comment({ id: 1, edited: false })]);
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        const items = wrapper.findAll('li');
        expect(items[1].text()).toContain('edited');
        expect(items[0].text()).not.toContain('edited');
    });

    it('offers edit and delete only where the comment allows it', async () => {
        seed([
            comment({ id: 3, can: { update: true, delete: true } }),
            comment({ id: 2, can: { update: false, delete: true } }),
            comment({ id: 1, can: { update: false, delete: false } }),
        ]);
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        const items = wrapper.findAll('li');
        const labels = (li) => li.findAll('button').map((b) => b.attributes('aria-label'));
        expect(labels(items[2])).toEqual(['Edit comment', 'Delete comment']);
        expect(labels(items[1])).toEqual(['Delete comment']);
        expect(labels(items[0])).toEqual([]);
    });

    it('adds a comment through the store and clears the box', async () => {
        const store = seed([]);
        const add = vi.spyOn(store, 'add').mockResolvedValue(comment());
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        await wrapper.find('textarea[name="body"]').setValue('Hello there');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(add).toHaveBeenCalledWith('Hello there');
        expect(wrapper.find('textarea[name="body"]').element.value).toBe('');
    });

    it('does not submit an empty comment', async () => {
        const store = seed([]);
        const add = vi.spyOn(store, 'add');
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        await wrapper.find('textarea[name="body"]').setValue('   ');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(add).not.toHaveBeenCalled();
    });

    it('shows the server validation message when adding fails', async () => {
        const store = seed([]);
        vi.spyOn(store, 'add').mockRejectedValue(new ApiError('x', 422, {
            errors: { body: ['The body field must not be greater than 2000 characters.'] },
        }));
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        await wrapper.find('textarea[name="body"]').setValue('Too long');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(wrapper.text()).toContain('must not be greater than 2000 characters');
    });

    it('edits a comment inline and saves through the store', async () => {
        const store = seed([comment({ id: 4, body: 'Old', can: { update: true, delete: true } })]);
        const edit = vi.spyOn(store, 'edit').mockResolvedValue(comment({ id: 4, body: 'New', edited: true }));
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        await buttonsLabelled(wrapper, 'Edit')[0].trigger('click');
        const box = wrapper.find('li textarea');
        expect(box.element.value).toBe('Old');
        await box.setValue('New');
        await buttonsLabelled(wrapper, 'Save')[0].trigger('click');
        await flushPromises();

        expect(edit).toHaveBeenCalledWith(4, 'New');
        expect(wrapper.find('li textarea').exists()).toBe(false);
    });

    it('renders markup in a body as literal text, never as HTML', async () => {
        seed([comment({ body: '<script>alert(1)</script><b>bold</b>' })]);
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        const li = wrapper.find('li');
        expect(li.find('script').exists()).toBe(false);
        expect(li.find('b').exists()).toBe(false);
        expect(li.text()).toContain('<script>alert(1)</script><b>bold</b>');
    });

    it('shows a loading state, then an error state when loading fails', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const wrapper = mount(CommentThread, mountOpts);
        expect(wrapper.text()).toContain('Loading comments');

        await flushPromises();

        expect(wrapper.text()).toContain('Could not load comments');
        expect(wrapper.find('li').exists()).toBe(false);
    });

    it('ignores a second submit while the first is still in flight', async () => {
        const store = seed([]);
        let release;
        const add = vi.spyOn(store, 'add').mockImplementation(() => new Promise((r) => { release = r; }));
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        await wrapper.find('textarea[name="body"]').setValue('Once');
        await wrapper.find('form').trigger('submit');
        await wrapper.find('form').trigger('submit');
        release(comment());
        await flushPromises();

        expect(add).toHaveBeenCalledTimes(1);
    });

    it('cancelling an edit restores the comment untouched', async () => {
        const store = seed([comment({ id: 4, body: 'Old', can: { update: true, delete: true } })]);
        const edit = vi.spyOn(store, 'edit');
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        await buttonsLabelled(wrapper, 'Edit')[0].trigger('click');
        await wrapper.find('li textarea').setValue('Discarded');
        await buttonsLabelled(wrapper, 'Cancel')[0].trigger('click');

        expect(edit).not.toHaveBeenCalled();
        expect(wrapper.find('li textarea').exists()).toBe(false);
        expect(wrapper.find('li').text()).toContain('Old');
    });

    it('does not save an edit emptied to whitespace', async () => {
        const store = seed([comment({ id: 4, body: 'Old', can: { update: true, delete: true } })]);
        const edit = vi.spyOn(store, 'edit');
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        await buttonsLabelled(wrapper, 'Edit')[0].trigger('click');
        await wrapper.find('li textarea').setValue('   ');
        await buttonsLabelled(wrapper, 'Save')[0].trigger('click');
        await flushPromises();

        expect(edit).not.toHaveBeenCalled();
    });

    it('keeps the editor open and shows the error when saving an edit fails', async () => {
        const store = seed([comment({ id: 4, body: 'Old', can: { update: true, delete: true } })]);
        vi.spyOn(store, 'edit').mockRejectedValue(new ApiError('x', 403, {}));
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        await buttonsLabelled(wrapper, 'Edit')[0].trigger('click');
        await wrapper.find('li textarea').setValue('New');
        await buttonsLabelled(wrapper, 'Save')[0].trigger('click');
        await flushPromises();

        expect(wrapper.text()).toContain('Could not save the comment');
        expect(wrapper.find('li textarea').element.value).toBe('New');
    });

    it('shows an error when deleting fails', async () => {
        const store = seed([comment({ id: 5, can: { update: false, delete: true } })]);
        vi.spyOn(store, 'remove').mockRejectedValue(new ApiError('x', 500, {}));
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        await buttonsLabelled(wrapper, 'Delete')[0].trigger('click');
        wrapper.findComponent(ConfirmDialog).vm.$emit('confirm');
        await flushPromises();

        expect(wrapper.text()).toContain('Could not delete the comment');
    });

    it('delete opens the confirm dialog and only removes on confirm', async () => {
        const store = seed([comment({ id: 5, can: { update: false, delete: true } })]);
        const remove = vi.spyOn(store, 'remove').mockResolvedValue();
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();

        await buttonsLabelled(wrapper, 'Delete')[0].trigger('click');
        expect(remove).not.toHaveBeenCalled();
        const dialog = wrapper.findComponent(ConfirmDialog);
        expect(dialog.exists()).toBe(true);

        dialog.vm.$emit('cancel');
        await flushPromises();
        expect(wrapper.findComponent(ConfirmDialog).exists()).toBe(false);
        expect(remove).not.toHaveBeenCalled();

        await buttonsLabelled(wrapper, 'Delete')[0].trigger('click');
        wrapper.findComponent(ConfirmDialog).vm.$emit('confirm');
        await flushPromises();

        expect(remove).toHaveBeenCalledWith(5);
        expect(wrapper.findComponent(ConfirmDialog).exists()).toBe(false);
    });

    it('reloads the comments when the owner changes under them (another member commented or edited one)', async () => {
        const store = seed([comment({ id: 1 })]);
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();
        store.load.mockClear();

        // An edit keeps the count; the owner's version still moves.
        await wrapper.setProps({ version: '2026-10-02T10:00:00.000000Z' });
        await flushPromises();

        expect(store.load).toHaveBeenCalledWith('kopplr-werkt', 'story', '01-first', { reload: true });
    });

    it('does not reload after its own write: the response is that version', async () => {
        const store = seed([comment({ id: 1 })]);
        const wrapper = mount(CommentThread, mountOpts);
        await flushPromises();
        store.load.mockClear();

        store.applyResponse(store.thread(), { data: comment({ id: 2 }), story: { id: 4, slug: '01-first', comment_count: 2, updated_at: '2026-10-02T10:00:00.000000Z' } });
        await wrapper.setProps({ version: '2026-10-02T10:00:00.000000Z' });
        await flushPromises();

        expect(store.load).not.toHaveBeenCalled();
    });
});
