// The audit store: the latest security events (tokens, members, users, the
// license), for the admin's audit log page, each held once, by id. Read only:
// rows come in one way, `apply` (the load). Events are not pushed: the page
// loads them when it opens.
import { defineStore } from 'pinia';
import { apiGet } from '../../../shared/api.js';

export const useAuditStore = defineStore('audit', {
    state: () => ({
        byId: {},
        loading: false,
        error: false,
        loaded: false,
    }),

    getters: {
        // Newest first, as the page shows them.
        items: (state) => Object.values(state.byId)
            .sort((a, b) => new Date(b.created_at) - new Date(a.created_at) || b.id - a.id),
    },

    actions: {
        apply(row) {
            this.byId[row.id] = row;
            return row;
        },

        // The latest events, fresh each time the page opens.
        async load() {
            this.loading = true;
            this.error = false;
            try {
                const payload = await apiGet('/api/audit-events');
                this.byId = {};
                (payload.data ?? []).forEach((row) => this.apply(row));
                this.loaded = true;
            } catch {
                this.error = true;
            } finally {
                this.loading = false;
            }
        },
    },
});
