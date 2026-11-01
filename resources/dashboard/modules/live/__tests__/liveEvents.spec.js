import { describe, it, expect } from 'vitest';
import { eventLink } from '../eventText.js';
import { useLiveEventsStore } from '../stores/liveEvents.js';

// One notification: what one call changed, as the server tells it.
const notification = (changes, { project = 'kw', messages = ['Something changed'] } = {}) => ({ project, messages, changes });
const change = (overrides) => ({ id: 1, deleted: false, updated_at: '2026-10-01T10:00:00.000000Z', ...overrides });

describe('eventLink', () => {
    it('leads to the page that shows the item', () => {
        expect(eventLink('kw', change({ type: 'sprint', slug: 's1' }))).toBe('/projects/kw/sprints/s1');
        expect(eventLink('kw', change({ type: 'work_package', sprint: 's1' }))).toBe('/projects/kw/sprints/s1');
        expect(eventLink('kw', change({ type: 'story', slug: '01-votes' }))).toBe('/projects/kw/stories/01-votes');
        expect(eventLink('kw', change({ type: 'request', id: 6 }))).toBe('/projects/kw/requests?request=6');
        expect(eventLink('kw', change({ type: 'roadmap', id: 4 }))).toBe('/projects/kw/roadmaps?roadmap=4');
        expect(eventLink('kw', change({ type: 'milestone', id: 9, roadmap: 4 }))).toBe('/projects/kw/roadmaps?roadmap=4');
    });

    it('leads to the list for something deleted', () => {
        expect(eventLink('kw', change({ type: 'story', deleted: true, slug: '01-votes' }))).toBe('/projects/kw/stories');
        expect(eventLink('kw', change({ type: 'request', deleted: true, id: 6 }))).toBe('/projects/kw/requests');
        expect(eventLink('kw', change({ type: 'roadmap', deleted: true, id: 4 }))).toBe('/projects/kw/roadmaps');
    });
});

describe('the live events store', () => {
    it('keeps one line per notification, newest first: the server\'s messages, a link to its first item, the time', () => {
        const store = useLiveEventsStore();
        store.receive(notification([change({ type: 'request', id: 1 })], { messages: ['New request: First'] }));
        store.receive(notification(
            [change({ type: 'story', slug: '01-login' }), change({ type: 'request', id: 2 }), change({ type: 'request', id: 3 })],
            { messages: ['Story "Login" moved to done', '2 requests moved to done'] },
        ));

        expect(store.events.map((e) => e.text)).toEqual(['Story "Login" moved to done · 2 requests moved to done', 'New request: First']);
        expect(store.events[0].href).toBe('/projects/kw/stories/01-login');
        expect(typeof store.events[0].at).toBe('number');
    });

    it('lists one project\'s notifications, or all of them outside a project', () => {
        const store = useLiveEventsStore();
        store.receive(notification([change({ type: 'request' })], { messages: ['Here'] }));
        store.receive(notification([change({ type: 'request' })], { project: 'other', messages: ['There'] }));

        expect(store.forProject('kw').map((e) => e.text)).toEqual(['Here']);
        expect(store.forProject(null)).toHaveLength(2);
    });
});

describe('changed items (tints and tab pills)', () => {
    it('marks every changed item until it is interacted with, and counts it on its tab', () => {
        const store = useLiveEventsStore();
        store.receive(notification([change({ type: 'story', slug: '01-votes' }), change({ type: 'request', id: 6 }), change({ type: 'request', id: 7 })]));

        expect(store.isChanged('kw', 'request:6')).toBe(true);
        expect(store.count('kw', 'requests')).toBe(2);
        expect(store.count('kw', 'stories')).toBe(1);
        expect(store.count('other', 'requests')).toBe(0);

        store.seen('kw', 'request:6');

        expect(store.isChanged('kw', 'request:6')).toBe(false);
        expect(store.count('kw', 'requests')).toBe(1);
    });

    it('counts a changed item once, however often it changes', () => {
        const store = useLiveEventsStore();
        store.receive(notification([change({ type: 'sprint', slug: 's1' })]));
        store.receive(notification([change({ type: 'sprint', slug: 's1' })]));

        expect(store.count('kw', 'sprints')).toBe(1);
    });

    it('marks a work package change on its sprint and on its story in that sprint', () => {
        const store = useLiveEventsStore();
        store.receive(notification([change({ type: 'work_package', id: 9, sprint: 's1', story: '01-votes' })]));

        expect(store.isChanged('kw', 'sprint:s1')).toBe(true);
        expect(store.isChanged('kw', 'wp:9')).toBe(true);
        expect(store.storyHasChangedWork('kw', '01-votes')).toBe(true);
        expect(store.count('kw', 'sprints')).toBe(1);

        store.seen('kw', 'wp:9');
        expect(store.storyHasChangedWork('kw', '01-votes')).toBe(false);
    });

    it('marks a roadmap, and a milestone change on its roadmap, and counts them on the Roadmaps tab', () => {
        const store = useLiveEventsStore();
        store.receive(notification([change({ type: 'roadmap', id: 4 })]));
        store.receive(notification([change({ type: 'milestone', id: 9, roadmap: 5 })]));

        expect(store.isChanged('kw', 'roadmap:4')).toBe(true);
        expect(store.isChanged('kw', 'roadmap:5')).toBe(true);
        expect(store.count('kw', 'roadmaps')).toBe(2);

        store.seen('kw', 'roadmap:5');
        expect(store.count('kw', 'roadmaps')).toBe(1);
    });

    it('drops the marks of what was deleted', () => {
        const store = useLiveEventsStore();
        store.receive(notification([change({ type: 'request', id: 6 }), change({ type: 'request', id: 7 })]));
        store.receive(notification([change({ type: 'request', id: 6, deleted: true }), change({ type: 'request', id: 7, deleted: true })]));

        expect(store.count('kw', 'requests')).toBe(0);
    });

    it('drops the lines about a request once it is interacted with, and no others', () => {
        const store = useLiveEventsStore();
        store.receive(notification([change({ type: 'request', id: 6 })], { messages: ['Six'] }));
        store.receive(notification([change({ type: 'request', id: 7 })], { messages: ['Seven'] }));
        store.receive(notification([change({ type: 'request', id: 6 })], { project: 'other', messages: ['Elsewhere'] }));
        store.receive(notification([change({ type: 'story', slug: '01-votes' }), change({ type: 'request', id: 6 })], { messages: ['Votes'] }));

        store.seen('kw', 'request:6');

        expect(store.events.map((e) => e.text)).toEqual(['Votes', 'Elsewhere', 'Seven']);
        expect(store.count('kw', 'requests')).toBe(1);
    });

    it('keeps the line of a deleted request, which has nothing left to open', () => {
        const store = useLiveEventsStore();
        store.receive(notification([change({ type: 'request', id: 6, deleted: true })]));

        expect(store.events).toHaveLength(1);
        expect(store.count('kw', 'requests')).toBe(0);
    });

    it('forgets everything on sign out', () => {
        const store = useLiveEventsStore();
        store.receive(notification([change({ type: 'request', id: 6 })]));

        store.clear();

        expect(store.events).toHaveLength(0);
        expect(store.count('kw', 'requests')).toBe(0);
    });
});

describe('the live connection in the store', () => {
    it('holds the live connection\'s state, connecting until told otherwise', () => {
        const store = useLiveEventsStore();
        expect(store.connection).toEqual({ status: 'connecting', reason: null, reconnectedAt: null });

        store.connectionChanged({ status: 'offline', reason: 'dropped', reconnected: false });

        expect(store.connection).toEqual({ status: 'offline', reason: 'dropped', reconnectedAt: null });
    });

    it('remembers when the connection came back', () => {
        const store = useLiveEventsStore();
        store.connectionChanged({ status: 'connected', reason: null, reconnected: true });

        expect(store.connection.status).toBe('connected');
        expect(store.connection.reconnectedAt).toBeTypeOf('number');
    });

    it('forgets the connection on sign out', () => {
        const store = useLiveEventsStore();
        store.connectionChanged({ status: 'offline', reason: 'unavailable', reconnected: false });

        store.clear();

        expect(store.connection.status).toBe('connecting');
    });
});
