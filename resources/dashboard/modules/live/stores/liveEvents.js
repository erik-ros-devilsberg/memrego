// The live events store: every notification pushed to the signed-in user
// (live.js) this session, newest first, for the header's event log (one line
// per notification: the server's messages, linked to its first item); and
// which items changed and have not been interacted with yet, for the rows'
// tint and the project menu's counter pills. Kept in memory only: a reload or a new tab
// starts empty, and signing out forgets it all.
//
// A changed item is marked by project and key: `request:{id}`, `story:{slug}`,
// `sprint:{slug}` and `wp:{id}`. A work package change also marks its sprint
// (the sprints list tints it) and remembers its story, whose row on the sprint
// page is tinted while its fold is closed. A tab's pill counts its own kind;
// work packages count through their sprint. Interacting with a request also
// drops the lines about it (its notifications that led with it): they have been read.
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { eventLink } from '../eventText.js';

const TAB_PREFIX = { requests: 'request:', stories: 'story:', sprints: 'sprint:' };

export const useLiveEventsStore = defineStore('liveEvents', () => {
    const events = ref([]);
    // `${project}|${key}` -> the story slug of a work package, else true.
    const changed = ref({});

    function keyOf(change) {
        switch (change.type) {
            case 'request': return `request:${change.id}`;
            case 'work_package': return `wp:${change.id}`;
            default: return `${change.type}:${change.slug}`;
        }
    }

    // The item a log line is about: its notification's first change.
    const lead = (event) => keyOf(event.changes[0]);

    function mark(project, key, value = true) {
        changed.value = { ...changed.value, [`${project}|${key}`]: value };
    }

    function receive(notification) {
        const { project, changes } = notification;
        if (!changes?.length) return;
        events.value = [{
            ...notification,
            text: (notification.messages ?? []).join(' · '),
            href: eventLink(project, changes[0]),
            at: Date.now(),
        }, ...events.value];
        changes.forEach((change) => {
            const key = keyOf(change);
            if (change.deleted) {
                unmark(project, key);
            } else if (change.type === 'work_package') {
                mark(project, key, change.story ?? true);
                mark(project, `sprint:${change.sprint}`);
            } else {
                mark(project, key);
            }
        });
    }

    // Inside a project its own changes; outside one (the Overview) all of them.
    function forProject(projectSlug) {
        return projectSlug ? events.value.filter((e) => e.project === projectSlug) : events.value;
    }

    function isChanged(project, key) {
        return `${project}|${key}` in changed.value;
    }

    // The item was interacted with (any click in its row, or its page opened).
    function seen(project, key) {
        if (key.startsWith(TAB_PREFIX.requests) && events.value.some((e) => e.project === project && lead(e) === key && !e.changes[0].deleted)) {
            events.value = events.value.filter((e) => e.project !== project || lead(e) !== key || e.changes[0].deleted);
        }
        unmark(project, key);
    }

    function unmark(project, key) {
        if (!isChanged(project, key)) return;
        const { [`${project}|${key}`]: _gone, ...rest } = changed.value;
        changed.value = rest;
    }

    function count(project, tab) {
        const prefix = `${project}|${TAB_PREFIX[tab]}`;
        return Object.keys(changed.value).filter((key) => key.startsWith(prefix)).length;
    }

    function storyHasChangedWork(project, storySlug) {
        return Object.entries(changed.value).some(([key, story]) => key.startsWith(`${project}|wp:`) && story === storySlug);
    }

    function clear() {
        events.value = [];
        changed.value = {};
    }

    return { events, receive, forProject, isChanged, seen, count, storyHasChangedWork, clear };
});
