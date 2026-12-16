// The chat store: the open project's one chat, shared by its members and their
// agents. The header's chat icon reads `unread` (how many messages are new to
// the viewer: not their own; their agents' count); the chat page reads
// `timeline`.
//
// A chat change is pushed on its own event (live.js `onChat`), never into the
// event feed: `take` reads the chat again while it is open, else recounts.
// Opening the chat reads it (the server moves the viewer's read mark), so the
// count drops to 0.
import { defineStore } from 'pinia';
import { apiDelete, apiGet, apiPost, apiPath, under } from '../../../shared/api.js';

export const useChatStore = defineStore('chat', {
    state: () => ({
        project: null, // the slug the chat belongs to
        unread: 0, // messages new to the viewer
        isOpen: false, // the chat page shows it
        byId: {}, // the chat's messages, while open
        loaded: false,
    }),

    getters: {
        // Oldest first, as a conversation reads.
        timeline: (state) => Object.values(state.byId).sort((a, b) => a.id - b.id),

        base: (state) => apiPath`/api/projects/${state.project}/chat`,
    },

    actions: {
        // The viewer's count for the project; another project starts afresh.
        async load(project) {
            if (project !== this.project) {
                this.$reset();
                this.project = project;
            }
            try {
                const payload = await apiGet(under(this.base)`/unread`);
                if (project !== this.project) return;
                this.unread = payload.data?.unread ?? 0;
                this.loaded = true;
            } catch {
                // The next change, or a resync, tries again.
            }
        },

        async open() {
            this.isOpen = true;
            await this.read();
        },

        // The whole chat; reading it counts it read.
        async read() {
            const project = this.project;
            try {
                const payload = await apiGet(this.base);
                if (project !== this.project || !this.isOpen) return;
                this.byId = Object.fromEntries((payload.data ?? []).map((m) => [m.id, m]));
                this.unread = 0;
            } catch {
                // The next change, or a resync, tries again.
            }
        },

        // Throws on failure (a 422 for an over-long body) so the page shows it.
        async send(body) {
            const payload = await apiPost(this.base, { body });
            if (this.isOpen) this.byId[payload.data.id] = payload.data;
            return payload.data;
        },

        // Remove every message up to and including this one, for everyone.
        async clear(through) {
            const project = this.project;
            await apiDelete(this.base, { through });
            if (project !== this.project) return;
            this.byId = Object.fromEntries(Object.entries(this.byId).filter(([id]) => Number(id) > through));
        },

        // A pushed chat change, or `{ resync: true }` after a dropped connection.
        async take(event) {
            if (!this.project) return;
            if (!event.resync && event.project !== this.project) return;
            await (this.isOpen ? this.read() : this.load(this.project));
        },

        close() {
            this.isOpen = false;
            this.byId = {};
        },
    },
});
