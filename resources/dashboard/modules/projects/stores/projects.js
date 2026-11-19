// The projects store: every project the user may see, each held once, by id,
// loaded once at sign-in (App). The Overview, the header's switcher, the
// project layout and Settings all read it, so a change shows everywhere.
//
// Rows come in one way, `apply`, and leave one way, `remove`: from the load,
// every write's response and the project a notification names (`take`). An
// older version of a row never overwrites a newer one. A notification about a
// project reaches this store whatever project is open: a deleted one (the
// viewer was removed from it) leaves the list, any other is fetched unless
// that version is held (one the viewer was just added to is fetched too).
import { defineStore } from 'pinia';
import { apiDelete, apiGet, apiPatch, apiPost, apiPut, apiPath } from '../../../shared/api.js';

// The load in flight per store, so the callers mounting at once share one
// request (keyed by store, so a new Pinia never inherits an old load).
const inflight = new WeakMap();

export const useProjectsStore = defineStore('projects', {
    state: () => ({
        byId: {},
        loading: false,
        error: false,
        loaded: false,
    }),

    getters: {
        // By name, as every list of projects shows them.
        items: (state) => Object.values(state.byId).sort((a, b) => a.name.localeCompare(b.name)),

        // Archived projects stay out of the way: the Overview and the switcher
        // show the others, the archived page these.
        active() {
            return this.items.filter((p) => p.status !== 'archived');
        },

        archived() {
            return this.items.filter((p) => p.status === 'archived');
        },

        find: (state) => (slug) => Object.values(state.byId).find((p) => p.slug === slug) ?? null,

        findById: (state) => (id) => state.byId[id] ?? null,
    },

    actions: {
        apply(row) {
            const held = this.byId[row.id];
            if (held && (held.updated_at ?? '') > (row.updated_at ?? '')) {
                return held;
            }
            this.byId[row.id] = row;
            return row;
        },

        remove(id) {
            delete this.byId[id];
        },

        // All of the user's projects; a no-op once loaded, unless forced (Retry).
        async load({ force = false } = {}) {
            if (!force && this.loaded) return undefined;
            if (inflight.has(this)) return inflight.get(this);
            this.loading = true;
            this.error = false;
            const request = (async () => {
                try {
                    const payload = await apiGet('/api/projects');
                    const rows = payload.data ?? [];
                    const listed = new Set(rows.map((row) => row.id));
                    Object.keys(this.byId).filter((id) => !listed.has(Number(id))).forEach((id) => this.remove(id));
                    rows.forEach((row) => this.apply(row));
                    this.loaded = true;
                } catch {
                    this.error = true;
                } finally {
                    this.loading = false;
                    inflight.delete(this);
                }
            })();
            inflight.set(this, request);
            return request;
        },

        // One project by slug, for a deep link before the list has loaded.
        async fetchOne(slug) {
            return this.apply((await apiGet(apiPath`/api/projects/${slug}`)).data);
        },

        // A change a notification (live.js) names: only projects; see the top.
        async take(change) {
            if (change.type !== 'project') return;
            if (change.deleted) {
                this.remove(change.id);
                return;
            }
            if (change.updated_at && this.findById(change.id)?.updated_at === change.updated_at) return;
            try {
                await this.fetchOne(change.slug);
            } catch {
                // The next change, or a reload, tries again.
            }
        },

        async create(body) {
            return this.apply((await apiPost('/api/projects', body)).data);
        },

        async update(slug, body) {
            return this.apply((await apiPatch(apiPath`/api/projects/${slug}`, body)).data);
        },

        // Replace the project's Definition of Done (product owner); the project comes back.
        async saveDefinitionOfDone(slug, items) {
            return this.apply((await apiPut(apiPath`/api/projects/${slug}/definition-of-done`, { items })).data);
        },

        async saveModuleTags(slug, items) {
            return this.apply((await apiPut(apiPath`/api/projects/${slug}/module-tags`, { items })).data);
        },

        // The project's repositories (product owner); each write answers with the project.
        async addRepository(slug, repository) {
            return this.apply((await apiPost(apiPath`/api/projects/${slug}/repositories`, repository)).data);
        },

        async updateRepository(slug, id, repository) {
            return this.apply((await apiPatch(apiPath`/api/projects/${slug}/repositories/${id}`, repository)).data);
        },

        async removeRepository(slug, id) {
            return this.apply((await apiDelete(apiPath`/api/projects/${slug}/repositories/${id}`)).data);
        },
    },
});
