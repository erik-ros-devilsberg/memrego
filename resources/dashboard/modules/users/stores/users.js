// The users store: every account, for the admin's users page, each held once,
// by id. Rows come in one way, `apply` (the load), and leave one way, `remove`
// (a delete). Accounts are not pushed: the page loads the list when it opens.
import { defineStore } from 'pinia';
import { apiDelete, apiGet, apiPath } from '../../../shared/api.js';

export const useUsersStore = defineStore('users', {
    state: () => ({
        byId: {},
        loading: false,
        error: false,
        loaded: false,
    }),

    getters: {
        // By name, as the page shows them.
        items: (state) => Object.values(state.byId).sort((a, b) => a.name.localeCompare(b.name)),
    },

    actions: {
        apply(row) {
            this.byId[row.id] = row;
            return row;
        },

        remove(id) {
            delete this.byId[id];
        },

        // Every account, fresh each time the page opens.
        async load() {
            this.loading = true;
            this.error = false;
            try {
                const payload = await apiGet('/api/users');
                this.byId = {};
                (payload.data ?? []).forEach((row) => this.apply(row));
                this.loaded = true;
            } catch {
                this.error = true;
            } finally {
                this.loading = false;
            }
        },

        // Delete an account; it leaves the list. Throws on a refusal (the last
        // admin) so the page shows it.
        async destroy(id) {
            await apiDelete(apiPath`/api/users/${id}`);
            this.remove(id);
        },
    },
});
