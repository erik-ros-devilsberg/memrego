import { describe, it, expect, beforeEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import SubmissionVote from '../SubmissionVote.vue';
import { useSubmissionsStore } from '../../stores/submissions.js';
import { action } from '../../../../test-find.js';

const submission = (overrides = {}) => ({ id: 24, status: 'new', up_votes: 0, down_votes: 0, my_vote: null, can: { vote: true }, ...overrides });
const mountVote = (overrides) => mount(SubmissionVote, { props: { submission: submission(overrides) } });
const upButton = (wrapper) => action(wrapper, 'vote-up');

describe('SubmissionVote.vue', () => {
    beforeEach(() => { setActivePinia(createPinia()); });

    it('shows the tally and the viewer\'s own vote', () => {
        const wrapper = mountVote({ up_votes: 3, down_votes: 1, my_vote: 'up' });

        expect(wrapper.findAll('.vote-control__count').map((c) => c.text())).toEqual(['3', '1']);
        expect(upButton(wrapper).attributes('aria-pressed')).toBe('true');
    });

    it('votes on an open request through the store', async () => {
        const store = useSubmissionsStore();
        const vote = vi.spyOn(store, 'vote').mockResolvedValue(submission());
        const withdraw = vi.spyOn(store, 'withdrawVote').mockResolvedValue(submission());

        await upButton(mountVote({ status: 'promoted', my_vote: null })).trigger('click');
        await upButton(mountVote({ status: 'new', my_vote: 'up' })).trigger('click');
        await flushPromises();

        expect(vote).toHaveBeenCalledWith(24, 'up');
        expect(withdraw).toHaveBeenCalledWith(24);
    });

    it('locks the tally of a done or declined request', () => {
        expect(upButton(mountVote({ status: 'done' })).attributes('disabled')).toBeDefined();
        expect(upButton(mountVote({ status: 'declined' })).attributes('disabled')).toBeDefined();
        expect(upButton(mountVote({ status: 'new' })).attributes('disabled')).toBeUndefined();
    });

    it('locks the tally where the viewer may not vote (an archived project)', () => {
        expect(upButton(mountVote({ status: 'new', can: { vote: false } })).attributes('disabled')).toBeDefined();
    });

    it('locks the tally while a vote is saving, and frees it after a failure', async () => {
        const store = useSubmissionsStore();
        let fail;
        vi.spyOn(store, 'vote').mockReturnValue(new Promise((_, reject) => { fail = reject; }));
        const wrapper = mountVote();

        await upButton(wrapper).trigger('click');
        expect(upButton(wrapper).attributes('disabled')).toBeDefined();

        fail(new Error('nope'));
        await flushPromises();
        expect(upButton(wrapper).attributes('disabled')).toBeUndefined();
    });
});
