// The live events store: every notification pushed to the signed-in user
// (live.js) this session, newest first, for the header's event log (one line
// per notification: the server's messages, linked to its first item); and
// which items changed and have not been interacted with yet, for the rows'
// tint and the project menu's counter pills. Kept in memory only: a reload or a new tab
// starts empty, and signing out forgets it all.
//
// A changed item is marked by project and key: `request:{id}`, `story:{slug}`,
// `sprint:{slug}`, `wp:{id}`, `roadmap:{id}` and `milestone:{id}`. A work
// package change also marks its sprint (the sprints list tints it) and
// remembers its story, whose row on the sprint page is tinted while its fold
// is closed; a milestone change marks its roadmap. A tab's pill counts its own kind,
// only the items its list shows; work packages count through their sprint. Interacting with a request also
// drops the lines about it (its notifications that led with it): they have been read.
//
// It also holds the live connection's state (live.js), so the feed can say
// when it is offline: its status, why it is offline, and when it last came
// back after a drop.
import { defineStore } from 'pinia';
import { eventLink } from '../eventText.js';

const CONNECTING = { status: 'connecting', reason: null, reconnectedAt: null };

const TAB_PREFIX = { requests: 'request:', stories: 'story:', sprints: 'sprint:', roadmaps: 'roadmap:' };

function keyOf(change) {
    switch (change.type) {
        case 'request': return `request:${change.id}`;
        case 'work_package': return `wp:${change.id}`;
        case 'roadmap':
        case 'milestone': return `${change.type}:${change.id}`;
        default: return `${change.type}:${change.slug}`;
    }
}

// The item a log line is about: its notification's first change.
const lead = (event) => keyOf(event.changes[0]);

export const useLiveEventsStore = defineStore('liveEvents', {
    state: () => ({
        events: [],
        // `${project}|${key}` -> the story slug of a work package, else true.
        changed: {},
        connection: { ...CONNECTING },
    }),

    getters: {
        // Inside a project its own changes; outside one (the Overview) all of them.
        forProject: (state) => (projectSlug) => (projectSlug ? state.events.filter((e) => e.project === projectSlug) : state.events),

        isChanged: (state) => (project, key) => `${project}|${key}` in state.changed,

        // `listed(idOrSlug)` says whether the tab's list shows the item; one it
        // hides (a story gone to done) can never be clicked, so it does not count.
        count: (state) => (project, tab, listed = () => true) => {
            const prefix = `${project}|${TAB_PREFIX[tab]}`;
            return Object.keys(state.changed).filter((key) => key.startsWith(prefix) && listed(key.slice(prefix.length))).length;
        },

        storyHasChangedWork: (state) => (project, storySlug) =>
            Object.entries(state.changed).some(([key, story]) => key.startsWith(`${project}|wp:`) && story === storySlug),
    },

    actions: {
        mark(project, key, value = true) {
            this.changed = { ...this.changed, [`${project}|${key}`]: value };
        },

        unmark(project, key) {
            if (!this.isChanged(project, key)) return;
            const { [`${project}|${key}`]: _gone, ...rest } = this.changed;
            this.changed = rest;
        },

        receive(notification) {
            const { project, changes } = notification;
            if (!changes?.length) return;
            this.events = [{
                ...notification,
                text: (notification.messages ?? []).join(' · '),
                href: eventLink(project, changes[0]),
                at: Date.now(),
            }, ...this.events];
            changes.forEach((change) => {
                const key = keyOf(change);
                if (change.deleted) {
                    this.unmark(project, key);
                } else if (change.type === 'work_package') {
                    this.mark(project, key, change.story ?? true);
                    this.mark(project, `sprint:${change.sprint}`);
                } else if (change.type === 'milestone') {
                    this.mark(project, key);
                    this.mark(project, `roadmap:${change.roadmap}`);
                } else {
                    this.mark(project, key);
                }
            });
        },

        // The item was interacted with (any click in its row, or its page opened).
        seen(project, key) {
            if (key.startsWith(TAB_PREFIX.requests) && this.events.some((e) => e.project === project && lead(e) === key && !e.changes[0].deleted)) {
                this.events = this.events.filter((e) => e.project !== project || lead(e) !== key || e.changes[0].deleted);
            }
            this.unmark(project, key);
        },

        connectionChanged({ status, reason, reconnected }) {
            this.connection = { status, reason, reconnectedAt: reconnected ? Date.now() : this.connection.reconnectedAt };
        },

        clear() {
            this.events = [];
            this.changed = {};
            this.connection = { ...CONNECTING };
        },
    },
});
