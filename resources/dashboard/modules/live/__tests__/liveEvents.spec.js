import { describe, it, expect } from 'vitest';
import { eventText, eventLink } from '../eventText.js';
import { useLiveEventsStore } from '../stores/liveEvents.js';

const change = (overrides) => ({ project: 'kw', action: 'updated', status_changed: false, id: 1, slug: null, sprint: null, story: null, ...overrides });

describe('eventText', () => {
    it('says what happened, in the words the pages use', () => {
        expect(eventText(change({ kind: 'request', action: 'created', title: 'Request 3' }))).toBe('New request: Request 3');
        expect(eventText(change({ kind: 'story', action: 'created', title: 'A short one' }))).toBe('New story "A short one"');
        expect(eventText(change({ kind: 'sprint', status_changed: true, status: 'review', title: 'Calm' }))).toBe('Sprint "Calm" moved to ready for review');
        expect(eventText(change({ kind: 'story', status_changed: true, status: 'in_sprint', title: 'Votes' }))).toBe('Story "Votes" moved to in sprint');
        expect(eventText(change({ kind: 'work_package', status_changed: true, status: 'done', title: 'Work package 1.1' }))).toBe('Work package "Work package 1.1" done');
        expect(eventText(change({ kind: 'request', status_changed: true, status: 'declined', title: 'Old idea' }))).toBe('Request "Old idea" declined');
        expect(eventText(change({ kind: 'story', title: 'Votes' }))).toBe('Story "Votes" edited');
        expect(eventText(change({ kind: 'sprint', action: 'deleted', title: 'Calm' }))).toBe('Sprint "Calm" deleted');
    });
});

describe('eventLink', () => {
    it('leads to the page that shows the item', () => {
        expect(eventLink(change({ kind: 'sprint', slug: 's1', sprint: 's1' }))).toBe('/projects/kw/sprints/s1');
        expect(eventLink(change({ kind: 'work_package', sprint: 's1' }))).toBe('/projects/kw/sprints/s1');
        expect(eventLink(change({ kind: 'story', slug: '01-votes' }))).toBe('/projects/kw/stories/01-votes');
        expect(eventLink(change({ kind: 'request', id: 6 }))).toBe('/projects/kw/requests?request=6');
    });

    it('leads to the list for something deleted', () => {
        expect(eventLink(change({ kind: 'story', action: 'deleted', slug: '01-votes' }))).toBe('/projects/kw/stories');
        expect(eventLink(change({ kind: 'request', action: 'deleted', id: 6 }))).toBe('/projects/kw/requests');
    });
});

describe('the live events store', () => {
    it('keeps every change, newest first, with its text, link and time', () => {
        const store = useLiveEventsStore();
        store.receive(change({ kind: 'request', action: 'created', title: 'First', id: 1 }));
        store.receive(change({ kind: 'request', action: 'created', title: 'Second', id: 2 }));

        expect(store.events.map((e) => e.text)).toEqual(['New request: Second', 'New request: First']);
        expect(store.events[0].href).toBe('/projects/kw/requests?request=2');
        expect(typeof store.events[0].at).toBe('number');
    });

    it('lists one project\'s changes, or all of them outside a project', () => {
        const store = useLiveEventsStore();
        store.receive(change({ kind: 'request', action: 'created', title: 'Here' }));
        store.receive(change({ project: 'other', kind: 'request', action: 'created', title: 'There' }));

        expect(store.forProject('kw').map((e) => e.text)).toEqual(['New request: Here']);
        expect(store.forProject(null)).toHaveLength(2);
    });
});

describe('changed items (tints and tab pills)', () => {
    it('marks a changed item until it is interacted with, and counts it on its tab', () => {
        const store = useLiveEventsStore();
        store.receive(change({ kind: 'request', id: 6 }));
        store.receive(change({ kind: 'request', id: 7 }));
        store.receive(change({ kind: 'story', slug: '01-votes' }));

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
        store.receive(change({ kind: 'sprint', slug: 's1' }));
        store.receive(change({ kind: 'sprint', slug: 's1' }));

        expect(store.count('kw', 'sprints')).toBe(1);
    });

    it('marks a work package change on its sprint and on its story in that sprint', () => {
        const store = useLiveEventsStore();
        store.receive(change({ kind: 'work_package', id: 9, sprint: 's1', story: '01-votes' }));

        expect(store.isChanged('kw', 'sprint:s1')).toBe(true);
        expect(store.isChanged('kw', 'wp:9')).toBe(true);
        expect(store.storyHasChangedWork('kw', '01-votes')).toBe(true);
        expect(store.count('kw', 'sprints')).toBe(1);

        store.seen('kw', 'wp:9');
        expect(store.storyHasChangedWork('kw', '01-votes')).toBe(false);
    });

    it('drops the mark of something deleted', () => {
        const store = useLiveEventsStore();
        store.receive(change({ kind: 'story', slug: '01-votes' }));
        store.receive(change({ kind: 'story', slug: '01-votes', action: 'deleted' }));

        expect(store.count('kw', 'stories')).toBe(0);
    });

    it('drops a request\'s lines from the log once it is interacted with, and no others', () => {
        const store = useLiveEventsStore();
        store.receive(change({ kind: 'request', action: 'created', id: 6, title: 'Six' }));
        store.receive(change({ kind: 'request', id: 7, title: 'Seven' }));
        store.receive(change({ kind: 'request', id: 6, title: 'Six' }));
        store.receive(change({ project: 'other', kind: 'request', id: 6, title: 'Elsewhere' }));
        store.receive(change({ kind: 'story', slug: '01-votes', title: 'Votes' }));

        store.seen('kw', 'request:6');

        expect(store.events.map((e) => e.text)).toEqual([
            'Story "Votes" edited',
            'Request "Elsewhere" edited',
            'Request "Seven" edited',
        ]);
        expect(store.count('kw', 'requests')).toBe(1);
    });

    it('keeps the line of a deleted request, which has nothing left to open', () => {
        const store = useLiveEventsStore();
        store.receive(change({ kind: 'request', id: 6, action: 'deleted', title: 'Six' }));

        expect(store.events).toHaveLength(1);
        expect(store.count('kw', 'requests')).toBe(0);
    });

    it('forgets everything on sign out', () => {
        const store = useLiveEventsStore();
        store.receive(change({ kind: 'request', id: 6 }));

        store.clear();

        expect(store.events).toHaveLength(0);
        expect(store.count('kw', 'requests')).toBe(0);
    });
});
