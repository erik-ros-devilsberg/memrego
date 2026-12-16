// The agent tokens store: the open project's tokens (metadata only), each held
// once, by id, plus the index's `can_link` meta. Loading another project
// replaces it. The Settings tokens tab reads it.
//
// Rows come in one way, `apply`, and leave one way, `remove`: from the load and
// every write's response. There is no push for tokens (a token is its owner's).
import { defineStore } from 'pinia';
import { apiGet, apiPut, apiDelete, apiPath } from '../../../shared/api.js';

// The load in flight per store, so concurrent callers share one request.
const inflight = new WeakMap();

export const useTokensStore = defineStore('tokens', {
    state: () => ({
        project: null, // the slug the tokens belong to
        byId: {},
        loading: false,
        error: false,
        loaded: false,
        canLink: false,
    }),

    getters: {
        // In create order, as the tab lists them.
        items: (state) => Object.values(state.byId).sort((a, b) => a.id - b.id),

        find: (state) => (id) => state.byId[id] ?? null,
    },

    actions: {
        apply(row) {
            this.byId[row.id] = row;
            return row;
        },

        remove(id) {
            delete this.byId[id];
        },

        // Load the project's tokens; a no-op once they are held. Another slug
        // replaces the rows, and a load for a project no longer selected is dropped.
        async load(slug) {
            if (this.project !== slug) {
                this.$reset();
                this.project = slug;
                inflight.delete(this);
            } else if (this.loaded || inflight.has(this)) {
                return inflight.get(this);
            }
            this.loading = true;
            this.error = false;
            const request = (async () => {
                try {
                    const payload = await apiGet(apiPath`/api/projects/${slug}/tokens`);
                    if (this.project !== slug) return;
                    this.byId = {};
                    (Array.isArray(payload.data) ? payload.data : []).forEach((row) => this.apply(row));
                    this.canLink = payload.meta?.can_link ?? false;
                    this.loaded = true;
                } catch {
                    if (this.project === slug) this.error = true;
                } finally {
                    if (this.project === slug) this.loading = false;
                    if (inflight.get(this) === request) inflight.delete(this);
                }
            })();
            inflight.set(this, request);
            return request;
        },

        // Put one of your own tokens on the project.
        async link(id) {
            const slug = this.project;
            const { data } = await apiPut(apiPath`/api/projects/${slug}/tokens/${id}`, null);
            if (slug === this.project) this.apply(data);
        },

        // Take the token off this project; it keeps its other projects.
        async unlink(id) {
            const slug = this.project;
            await apiDelete(apiPath`/api/projects/${slug}/tokens/${id}`);
            if (slug === this.project) this.remove(id);
        },

        // Revoke the token as a whole, on every project.
        async revoke(id) {
            const slug = this.project;
            await apiDelete(apiPath`/api/tokens/${id}`);
            if (slug === this.project) this.remove(id);
        },
    },
});
