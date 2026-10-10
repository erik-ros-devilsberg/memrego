import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { setActivePinia, createPinia } from 'pinia';
import VoteControl from '../VoteControl.vue';
import { useStoriesStore } from '../../stores/stories.js';

function story(overrides = {}) {
    return {
        id: 1,
        slug: '01-first',
        up_votes: 0,
        down_votes: 0,
        my_vote: null,
        ...overrides,
    };
}

const mountOpts = (storyProps = {}) => ({
    props: { slug: 'kopplr-werkt', story: story(storyProps) },
});

// The two vote buttons in DOM order: [up, down].
const upBtn = (w) => w.findAll('button')[0];
const downBtn = (w) => w.findAll('button')[1];

describe('VoteControl.vue', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('votes up when up is clicked and the viewer has no vote', async () => {
        const store = useStoriesStore();
        const vote = vi.spyOn(store, 'vote').mockResolvedValue(story({ up_votes: 1, my_vote: 'up' }));

        const wrapper = mount(VoteControl, mountOpts());
        await upBtn(wrapper).trigger('click');
        await flushPromises();

        expect(vote).toHaveBeenCalledWith('kopplr-werkt', '01-first', 'up');
    });

    it('votes down when down is clicked and the viewer has no vote', async () => {
        const store = useStoriesStore();
        const vote = vi.spyOn(store, 'vote').mockResolvedValue(story({ down_votes: 1, my_vote: 'down' }));

        const wrapper = mount(VoteControl, mountOpts());
        await downBtn(wrapper).trigger('click');
        await flushPromises();

        expect(vote).toHaveBeenCalledWith('kopplr-werkt', '01-first', 'down');
    });

    it('withdraws when the already-active direction is clicked again', async () => {
        const store = useStoriesStore();
        const withdraw = vi.spyOn(store, 'withdrawVote').mockResolvedValue(story());
        const vote = vi.spyOn(store, 'vote');

        const wrapper = mount(VoteControl, mountOpts({ up_votes: 1, my_vote: 'up' }));
        await upBtn(wrapper).trigger('click');
        await flushPromises();

        expect(withdraw).toHaveBeenCalledWith('kopplr-werkt', '01-first');
        expect(vote).not.toHaveBeenCalled();
    });

    it('switches the vote when the opposite direction is clicked', async () => {
        const store = useStoriesStore();
        const vote = vi.spyOn(store, 'vote').mockResolvedValue(story({ down_votes: 1, my_vote: 'down' }));
        const withdraw = vi.spyOn(store, 'withdrawVote');

        const wrapper = mount(VoteControl, mountOpts({ up_votes: 1, my_vote: 'up' }));
        await downBtn(wrapper).trigger('click');
        await flushPromises();

        expect(vote).toHaveBeenCalledWith('kopplr-werkt', '01-first', 'down');
        expect(withdraw).not.toHaveBeenCalled();
    });

    it('emits the fresh story so a parent holding a local copy can re-hydrate', async () => {
        const store = useStoriesStore();
        const fresh = story({ up_votes: 1, my_vote: 'up' });
        vi.spyOn(store, 'vote').mockResolvedValue(fresh);

        const wrapper = mount(VoteControl, mountOpts());
        await upBtn(wrapper).trigger('click');
        await flushPromises();

        expect(wrapper.emitted('updated')?.[0]?.[0]).toEqual(fresh);
    });
});
