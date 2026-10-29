import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import VoteControl from '../VoteControl.vue';

const control = (props = {}) => mount(VoteControl, { props: { up: 0, down: 0, mine: null, ...props } });

// The two vote buttons in DOM order: [up, down].
const upBtn = (w) => w.findAll('button')[0];
const downBtn = (w) => w.findAll('button')[1];

describe('VoteControl.vue', () => {
    it('shows both counts between the arrows', () => {
        const wrapper = control({ up: 3, down: 1 });

        expect(wrapper.findAll('.vote-control__count').map((c) => c.text())).toEqual(['3', '1']);
    });

    it('asks to vote in the clicked direction when the viewer has no vote', async () => {
        const wrapper = control();

        await upBtn(wrapper).trigger('click');
        await downBtn(wrapper).trigger('click');

        expect(wrapper.emitted('vote')).toEqual([['up'], ['down']]);
        expect(wrapper.emitted('withdraw')).toBeUndefined();
    });

    it('asks to withdraw when the viewer clicks their own direction again', async () => {
        const wrapper = control({ up: 1, mine: 'up' });

        await upBtn(wrapper).trigger('click');

        expect(wrapper.emitted('withdraw')).toHaveLength(1);
        expect(wrapper.emitted('vote')).toBeUndefined();
    });

    it('switches when the viewer clicks the other direction', async () => {
        const wrapper = control({ up: 1, mine: 'up' });

        await downBtn(wrapper).trigger('click');

        expect(wrapper.emitted('vote')).toEqual([['down']]);
    });

    it('marks the viewer\'s own direction as pressed', () => {
        const wrapper = control({ mine: 'down' });

        expect(upBtn(wrapper).attributes('aria-pressed')).toBe('false');
        expect(downBtn(wrapper).attributes('aria-pressed')).toBe('true');
        expect(downBtn(wrapper).classes()).toContain('vote-control__btn--active');
    });

    it('takes no click while disabled', async () => {
        const wrapper = control({ disabled: true });

        expect(upBtn(wrapper).attributes('disabled')).toBeDefined();
        await upBtn(wrapper).trigger('click');
        expect(wrapper.emitted('vote')).toBeUndefined();
    });
});
