import { describe, it, expect, afterEach, vi } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';
import { nextTick } from 'vue';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import EventFeed from '../components/EventFeed.vue';
import { useLiveEventsStore } from '../stores/liveEvents.js';
import { action } from '../../../test-find.js';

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
    it('shows no event yet, with both steps off', () => {
        const wrapper = mountFeed();

        expect(line(wrapper).findComponent(RouterLinkStub).exists()).toBe(false);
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

        expect(line(wrapper).findComponent(RouterLinkStub).exists()).toBe(false);
    });

    it('lists the latest five behind the bell, with a way to the older ones', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed();
        for (let n = 1; n <= 7; n += 1) store.receive(change(n));
        await nextTick();

        await action(wrapper, 'events').trigger('click');
        const panel = wrapper.get('.event-feed__panel');
        expect(panel.findAll('.event-feed__item')).toHaveLength(5);
        expect(panel.text()).toMatch(/1–5\D+7/);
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
        await action(wrapper, 'events').trigger('click');
        await wrapper.get('.event-feed__panel [data-feed="older"]').trigger('click');

        store.seen('kw', 'request:1');
        await nextTick();

        const panel = wrapper.get('.event-feed__panel');
        expect(panel.findAll('.event-feed__item')).toHaveLength(5);
        expect(panel.findAll('.event-feed__item')[0].text()).toContain('Request 6');
    });
});

// The rules of one selector in the app's stylesheet.
function rule(selector) {
    const css = readFileSync(resolve(__dirname, '../../../../css/app.css'), 'utf8');
    const match = css.match(new RegExp(`\\n${selector.replace('.', '\\.')} \\{([^}]*)\\}`));
    return match ? match[1] : '';
}

const status = (wrapper) => line(wrapper).find('.event-feed__status');

describe('EventFeed.vue: readable lines and the connection', () => {
    afterEach(() => vi.useRealTimers());

    it('shows a long line in full: no truncation in the markup or the stylesheet', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed();
        const long = `Request #12 "${'A very long request title '.repeat(8).trim()}" moved to done`;
        store.receive({ ...change(12), messages: [long] });
        await nextTick();

        expect(line(wrapper).get('.event-feed__text').text()).toContain(long);
        expect(rule('.event-feed__text')).toContain('white-space: normal');
        expect(rule('.event-feed__text')).not.toContain('ellipsis');
        expect(rule('.event-feed__item')).toContain('overflow-wrap: anywhere');
    });

    it('says nothing about the connection while it first connects or is up', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed();
        expect(status(wrapper).exists()).toBe(false);

        store.connectionChanged({ status: 'connected', reason: null, reconnected: false });
        await nextTick();

        expect(status(wrapper).exists()).toBe(false);
    });

    it('says it is offline, and why, in the line and in the bell\'s list', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed();
        store.connectionChanged({ status: 'offline', reason: 'unconfigured', reconnected: false });
        await nextTick();

        expect(status(wrapper).attributes('data-connection')).toBe('offline');
        expect(status(wrapper).attributes('title')).toBe('Live updates are offline: this build is not set up for them.');

        await action(wrapper, 'events').trigger('click');
        expect(wrapper.get('.event-feed__panel').text()).toContain('Live updates are offline: this build is not set up for them.');
    });

    it('tells each reason it can be offline', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed();

        store.connectionChanged({ status: 'offline', reason: 'unavailable', reconnected: false });
        await nextTick();
        expect(status(wrapper).attributes('title')).toBe('Live updates are offline: the live server cannot be reached.');

        store.connectionChanged({ status: 'offline', reason: 'dropped', reconnected: false });
        await nextTick();
        expect(status(wrapper).attributes('title')).toBe('Live updates are offline: the connection dropped.');
    });

    it('says it is reconnecting after a drop', async () => {
        const store = useLiveEventsStore();
        const wrapper = mountFeed();
        store.connectionChanged({ status: 'connecting', reason: 'dropped', reconnected: false });
        await nextTick();

        expect(status(wrapper).attributes('data-connection')).toBe('reconnecting');
    });

    it('says it reconnected, in the line and in the bell\'s list, for a few seconds', async () => {
        vi.useFakeTimers();
        const store = useLiveEventsStore();
        const wrapper = mountFeed();
        store.connectionChanged({ status: 'offline', reason: 'dropped', reconnected: false });
        await nextTick();

        store.connectionChanged({ status: 'connected', reason: null, reconnected: true });
        await nextTick();
        expect(status(wrapper).attributes('data-connection')).toBe('reconnected');
        await action(wrapper, 'events').trigger('click');
        expect(wrapper.get('.event-feed__panel').text()).toContain('Live updates reconnected.');

        vi.advanceTimersByTime(5000);
        await nextTick();
        expect(status(wrapper).exists()).toBe(false);
    });
});

