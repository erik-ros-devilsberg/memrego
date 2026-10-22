// The live events store: every change pushed to the signed-in user (live.js)
// this session, newest first, for the header's event log; and which items
// changed and have not been interacted with yet, for the rows' tint and the
// project menu's counter pills. Kept in memory only: a reload or a new tab
// starts empty, and signing out forgets it all.
//
// A changed item is marked by project and key: `request:{id}`, `story:{slug}`,
// `sprint:{slug}` and `wp:{id}`. A work package change also marks its sprint
// (the sprints list tints it) and remembers its story, whose row on the sprint
// page is tinted while its fold is closed. A tab's pill counts its own kind;
// work packages count through their sprint. Interacting with a request also
// drops its lines from the log: they have been read.
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { eventLink, eventText } from '../eventText.js';

const TAB_PREFIX = { requests: 'request:', stories: 'story:', sprints: 'sprint:' };

export const useLiveEventsStore = defineStore('liveEvents', () => {
    const events = ref([]);
    // `${project}|${key}` -> the story slug of a work package, else true.
    const changed = ref({});

    function keyOf(event) {
        switch (event.kind) {
            case 'request': return `request:${event.id}`;
            case 'work_package': return `wp:${event.id}`;
            default: return `${event.kind}:${event.slug}`;
        }
    }

    function mark(project, key, value = true) {
        changed.value = { ...changed.value, [`${project}|${key}`]: value };
    }

    function receive(event) {
        events.value = [{ ...event, text: eventText(event), href: eventLink(event), at: Date.now() }, ...events.value];
        const key = keyOf(event);
        if (event.action === 'deleted') {
            unmark(event.project, key);
            return;
        }
        if (event.kind === 'work_package') {
            mark(event.project, key, event.story ?? true);
            mark(event.project, `sprint:${event.sprint}`);
            return;
        }
        mark(event.project, key);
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
        if (key.startsWith(TAB_PREFIX.requests) && events.value.some((e) => e.project === project && keyOf(e) === key)) {
            events.value = events.value.filter((e) => e.project !== project || keyOf(e) !== key);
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
