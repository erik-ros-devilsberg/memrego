import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import AcceptanceChecklist from '../AcceptanceChecklist.vue';
import { action } from '../../../../test-find.js';

const last = (wrapper) => wrapper.emitted('update:complete')?.at(-1)?.[0];

describe('AcceptanceChecklist.vue', () => {
    it('ticks the criteria, then the Definition of Done, and is complete once every box is ticked', async () => {
        const wrapper = mount(AcceptanceChecklist, { props: { criteria: ['A form', 'An error'], items: ['Tests pass'] } });

        const boxes = wrapper.findAll('input[type="checkbox"]');
        expect(boxes).toHaveLength(3);
        expect(wrapper.findAll('fieldset')[0].text()).toContain('A form');
        expect(wrapper.findAll('fieldset')[1].text()).toContain('Tests pass');
        expect(last(wrapper)).toBe(false);

        await boxes[2].setValue(true);
        await boxes[0].setValue(true);
        expect(last(wrapper)).toBe(false);

        await boxes[1].setValue(true);
        expect(last(wrapper)).toBe(true);

        await boxes[1].setValue(false);
        expect(last(wrapper)).toBe(false);
    });

    it('tells which boxes are ticked, criteria and Definition of Done apart', async () => {
        const wrapper = mount(AcceptanceChecklist, { props: { criteria: ['A form', 'An error'], items: ['Tests pass'] } });
        const ticks = () => wrapper.emitted('update:ticks')?.at(-1)?.[0];

        expect(ticks()).toEqual({ criteria: [false, false], definition_of_done: [false] });
        const boxes = wrapper.findAll('input[type="checkbox"]');
        await boxes[1].setValue(true);
        await boxes[2].setValue(true);

        expect(ticks()).toEqual({ criteria: [false, true], definition_of_done: [true] });
    });

    it('ticks every box of both lists at once, and each can still be unticked', async () => {
        const wrapper = mount(AcceptanceChecklist, { props: { criteria: ['A form', 'An error'], items: ['Tests pass'] } });
        const tickAll = () => action(wrapper, 'tick-all');
        // It covers both lists, so it stands in neither.
        expect(wrapper.find('fieldset [data-action="tick-all"]').exists()).toBe(false);

        await tickAll().trigger('click');
        expect(wrapper.findAll('input[type="checkbox"]').map((b) => b.element.checked)).toEqual([true, true, true]);
        expect(last(wrapper)).toBe(true);
        expect(tickAll().attributes('disabled')).toBeDefined();

        await wrapper.findAll('input[type="checkbox"]')[0].setValue(false);
        expect(last(wrapper)).toBe(false);
        expect(tickAll().attributes('disabled')).toBeUndefined();
    });

    it('offers no Tick all for a single box', () => {
        const wrapper = mount(AcceptanceChecklist, { props: { criteria: [], items: ['Tests pass'] } });

        expect(wrapper.find('button').exists()).toBe(false);
    });

    it('shows one list alone when the other is empty', () => {
        const wrapper = mount(AcceptanceChecklist, { props: { criteria: [], items: ['Tests pass'] } });

        expect(wrapper.findAll('fieldset')).toHaveLength(1);
        expect(last(wrapper)).toBe(false);
    });

    it('is complete at once, and renders nothing, with neither list', () => {
        const wrapper = mount(AcceptanceChecklist, { props: { criteria: [], items: [] } });

        expect(wrapper.findAll('input[type="checkbox"]')).toHaveLength(0);
        expect(wrapper.find('fieldset').exists()).toBe(false);
        expect(last(wrapper)).toBe(true);
    });
});
