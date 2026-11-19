// The chats store: the viewer's chats with their agents in the open project,
// one per agent token of theirs scoped to it, each with how many of the agent's
// messages they have not read, and the timeline of the chat open on the chat
// page. The header's chat icon reads `unread` and `hasAgent`; the chat page
// reads `chats`, `openId` and `timeline`.
//
// A chat change is pushed on its own event (live.js `onChat`), never into the
// event feed; `take` fetches the list again, and the open chat when it is the
// one that changed. Opening a chat reads it (the server marks the agent's
// messages read), so its unread count drops to 0.
import { defineStore } from 'pinia';
import { apiGet, apiPost, apiPath, under } from '../../../shared/api.js';

export const useChatsStore = defineStore('chats', {
    state: () => ({
        project: null, // the slug the chats belong to
        chats: [], // [{ token_id, name, unread }], in the order the tokens were made
        openId: null, // the token whose chat is open on the chat page
        byId: {}, // the open chat's messages
        loading: false,
        error: false,
        loaded: false,
        failure: null, // what the last send could not do
    }),

    getters: {
        unread: (state) => state.chats.reduce((sum, chat) => sum + chat.unread, 0),

        hasAgent: (state) => state.chats.length > 0,

        // Oldest first, as a conversation reads.
        timeline: (state) => Object.values(state.byId).sort((a, b) => a.id - b.id),

        base: (state) => apiPath`/api/projects/${state.project}/chats`,
    },

    actions: {
        // The project's chats; another project replaces them. `silent` never
        // flags loading and keeps the chats on failure (a pushed change).
        async load(project, { silent = false } = {}) {
            if (project !== this.project) {
                this.$reset();
                this.project = project;
            }
            if (!silent) {
                this.loading = true;
                this.error = false;
            }
            try {
                const payload = await apiGet(this.base);
                if (project !== this.project) return;
                this.chats = payload.data ?? [];
                this.loaded = true;
                this.error = false;
            } catch {
                if (!silent && project === this.project) this.error = true;
            } finally {
                if (!silent && project === this.project) this.loading = false;
            }
        },

        // Open a chat (the first when none is named) and read it.
        async open(tokenId = null) {
            const id = tokenId ?? this.chats[0]?.token_id ?? null;
            if (id !== this.openId) {
                this.openId = id;
                this.byId = {};
                this.failure = null;
            }
            if (id === null) return;
            await this.read();
        },

        // The open chat's timeline; reading it counts it read.
        async read() {
            const id = this.openId;
            const url = under(this.base)`/${id}/messages`;
            try {
                const payload = await apiGet(url);
                if (id !== this.openId) return;
                this.byId = Object.fromEntries((payload.data ?? []).map((m) => [m.id, m]));
                const chat = this.chats.find((c) => c.token_id === id);
                if (chat) chat.unread = 0;
            } catch {
                // The next change, or a resync, tries again.
            }
        },

        // Throws on failure (a 422 for an over-long body) so the page shows it.
        async send(body) {
            const id = this.openId;
            const payload = await apiPost(under(this.base)`/${id}/messages`, { body });
            if (id === this.openId) this.byId[payload.data.id] = payload.data;
            return payload.data;
        },

        // A pushed chat change, or `{ resync: true }` after a dropped connection.
        async take(event) {
            if (!this.project) return;
            if (!event.resync && event.project !== this.project) return;
            await this.load(this.project, { silent: true });
            if (this.openId !== null && (event.resync || event.token_id === this.openId)) {
                await this.read();
            }
        },

        close() {
            this.openId = null;
            this.byId = {};
            this.failure = null;
        },
    },
});
