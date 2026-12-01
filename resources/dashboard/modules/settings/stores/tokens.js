// The agent tokens store: the open project's tokens (metadata only), each held
// once, by id, plus the index's `can_create` meta. Loading another project
// replaces it. The Settings tokens tab reads it.
//
// Rows come in one way, `apply`, and leave one way, `remove`: from the load and
// every write's response. There is no push for tokens (a token is its owner's).
//
// One-time secret: the plaintext token is returned only once, on create. The
// store never keeps it: it applies the metadata and hands the plaintext back to
// the caller for a single reveal, so a reload can never resurrect it.
import { defineStore } from 'pinia';
import { apiGet, apiPost, apiPatch, apiDelete, apiPath, under } from '../../../shared/api.js';

// The load in flight per store, so concurrent callers share one request.
const inflight = new WeakMap();

export const useTokensStore = defineStore('tokens', {
    state: () => ({
        project: null, // the slug the tokens belong to
        byId: {},
        loading: false,
        error: false,
        loaded: false,
        canCreate: false,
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
                    this.canCreate = payload.meta?.can_create ?? false;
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

        // Send a write and apply the token it returns; a response for a project
        // that is no longer selected is dropped.
        async write(call) {
            const slug = this.project;
            const payload = await call(apiPath`/api/projects/${slug}/tokens`);
            return slug === this.project ? this.apply(payload.data) : payload.data;
        },

        // Returns { token, plainText }: the metadata is applied, the plaintext
        // handed back for its one reveal and never kept.
        async create(body) {
            const slug = this.project;
            const payload = await apiPost(apiPath`/api/projects/${slug}/tokens`, body);
            const { plain_text_token: plainText, ...token } = payload.data;
            if (slug === this.project) this.apply(token);
            return { token, plainText };
        },

        // A token's name (the agent's) or its owner's settings (`human_sends_to_review`).
        update(id, body) {
            return this.write((base) => apiPatch(under(base)`/${id}`, body));
        },

        async revoke(id) {
            const slug = this.project;
            await apiDelete(apiPath`/api/projects/${slug}/tokens/${id}`);
            if (slug === this.project) this.remove(id);
        },
    },
});
