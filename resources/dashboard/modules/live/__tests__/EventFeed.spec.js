import { describe, it, expect } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import { nextTick } from 'vue';
import EventFeed from '../components/EventFeed.vue';
import { useLiveEventsStore } from '../stores/liveEvents.js';

// A notification about one new request, as the server sends it.
const change = (n, { project = 'kw' } = {}) => ({
    project,
    messages: [`New request: Request ${n}`],
    changes: [{ type: 'request', id: n, deleted: false, updated_at: '2026-10-01T10:00:00.000000Z' }],
});

function mountFeed(project = 'kw') {
    return mount(EventFeed, { props: { project }, global: { stubs: { RouterLink: RouterLinkStub } } });
}

const line = (wrapper) => wrapper.get('.event-feed__line');
const step = (wrapper, dir) => line(wrapper).get(`[data-feed="${dir}"]`);

describe('EventFeed.vue (the header\'s event log)', () => {
    it('says there are no events yet, with both steps off', () => {
        const wrapper = mountFeed();

        expect(line(wrapper).text()).toContain('No events yet');
        expect(step(wrapper, 'newer').attributes('disabled')).toBeDefined();
        expect(step(wrapper, 'older').attributes('disabled')).toBeDefined();
    });

    it('shows the latest event, linked to its page, and where it stands', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed();
        store.receive(change(1));
        store.receive(change(2));
        await nextTick();

        expect(line(wrapper).get('.event-feed__text').text()).toContain('New request: Request 2');
        expect(line(wrapper).getComponent(RouterLinkStub).props('to')).toBe('/projects/kw/requests?request=2');
        expect(line(wrapper).get('.event-feed__position').text()).toBe('1/2');
    });

    it('steps back to older events and forward again', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed();
        store.receive(change(1));
        store.receive(change(2));
        await nextTick();

        await step(wrapper, 'older').trigger('click');
        expect(line(wrapper).text()).toContain('Request 1');
        expect(line(wrapper).get('.event-feed__position').text()).toBe('2/2');
        expect(step(wrapper, 'older').attributes('disabled')).toBeDefined();

        await step(wrapper, 'newer').trigger('click');
        expect(line(wrapper).text()).toContain('Request 2');
    });

    it('jumps to a new event when it arrives, and flashes once', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed();
        store.receive(change(1));
        store.receive(change(2));
        await nextTick();
        await step(wrapper, 'older').trigger('click');

        store.receive(change(3));
        await flushPromises();

        expect(line(wrapper).text()).toContain('Request 3');
        expect(line(wrapper).classes()).toContain('event-feed--flash');
    });

    it('shows only the current project\'s events', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed('kw');
        store.receive(change(1, { project: 'elsewhere' }));
        await nextTick();

        expect(line(wrapper).text()).toContain('No events yet');
    });

    it('lists the latest five behind the bell, with a way to the older ones', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed();
        for (let n = 1; n <= 7; n += 1) store.receive(change(n));
        await nextTick();

        await wrapper.get('button[aria-label="Events"]').trigger('click');
        const panel = wrapper.get('.event-feed__panel');
        expect(panel.findAll('.event-feed__item')).toHaveLength(5);
        expect(panel.text()).toContain('1–5 of 7');
        expect(panel.findAll('.event-feed__item')[0].text()).toContain('Request 7');

        await panel.get('[data-feed="older"]').trigger('click');
        expect(wrapper.get('.event-feed__panel').findAll('.event-feed__item')).toHaveLength(2);
    });

    it('keeps showing the same event when lines about another request leave', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed();
        store.receive(change(1));
        store.receive(change(2));
        store.receive(change(3));
        await nextTick();
        await step(wrapper, 'older').trigger('click');
        expect(line(wrapper).get('.event-feed__position').text()).toBe('2/3');

        store.seen('kw', 'request:3');
        await nextTick();

        expect(line(wrapper).text()).toContain('Request 2');
        expect(line(wrapper).get('.event-feed__position').text()).toBe('1/2');
    });

    it('moves to the nearest remaining event when the shown one leaves', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed();
        store.receive(change(1));
        store.receive(change(2));
        await nextTick();
        await step(wrapper, 'older').trigger('click');

        store.seen('kw', 'request:1');
        await nextTick();

        expect(line(wrapper).text()).toContain('Request 2');
        expect(line(wrapper).get('.event-feed__position').text()).toBe('1/1');
    });

    it('steps the bell\'s list back a page when its page empties', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed();
        for (let n = 1; n <= 6; n += 1) store.receive(change(n));
        await nextTick();
        await wrapper.get('button[aria-label="Events"]').trigger('click');
        await wrapper.get('.event-feed__panel [data-feed="older"]').trigger('click');

        store.seen('kw', 'request:1');
        await nextTick();

        const panel = wrapper.get('.event-feed__panel');
        expect(panel.findAll('.event-feed__item')).toHaveLength(5);
        expect(panel.findAll('.event-feed__item')[0].text()).toContain('Request 6');
    });
});
