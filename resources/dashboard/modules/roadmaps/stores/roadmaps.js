// The roadmaps store: the open project's roadmaps, each held once, by id, with
// its milestones in order inside the row (the API's roadmap row). It loads
// once when the project is selected (ProjectDetail), for who may see roadmaps,
// and selecting another project replaces it. The Roadmaps page only reads it.
//
// Rows come in one way, `apply`, and leave one way, `remove`: from the load,
// from every write's response (a milestone write answers its roadmap row), and
// from the roadmap a notification names (`take`; a changed milestone fetches
// its roadmap). An older version of a row never overwrites a newer one.
//
// It also holds the Roadmaps page's state: the open roadmap (from the URL), the
// dialog open on the page and the last failed action. A dialog's draft stays
// in the dialog, so closing it discards the draft.
import { defineStore } from 'pinia';
import { apiGet, apiPost, apiPatch, apiPut, apiDelete, apiPath, under } from '../../../shared/api.js';

// The load in flight, so concurrent callers share one request.
let inflight = null;

export const useRoadmapsStore = defineStore('roadmaps', {
    state: () => ({
        project: null, // the slug the rows belong to
        byId: {},
        openId: null, // the roadmap open on the page (from its URL)
        // 'new' | 'edit' | 'delete' (the open roadmap) | { milestone: id | null } | null
        dialog: null,
        failure: null, // what the last action on the page could not do
        loading: false,
        error: false,
        loaded: false,
        canCreate: false,
    }),

    getters: {
        // The chosen one first, then oldest first, as the API lists them.
        items: (state) => Object.values(state.byId).sort((a, b) => Number(b.chosen) - Number(a.chosen) || a.id - b.id),

        chosen: (state) => Object.values(state.byId).find((r) => r.chosen) ?? null,

        find: (state) => (id) => state.byId[id] ?? null,

        findMilestone: (state) => (id) => {
            for (const roadmap of Object.values(state.byId)) {
                const found = roadmap.milestones.find((m) => m.id === id);
                if (found) return found;
            }
            return null;
        },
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

        // Opening another roadmap (or none) closes what belonged to the last one.
        open(id) {
            this.openId = id;
            this.dialog = null;
            this.failure = null;
        },

        show(dialog) {
            this.dialog = dialog;
            this.failure = null;
        },

        fail(message) {
            this.failure = message;
        },

        // Load the project's roadmaps; a no-op once they are held. Another slug
        // replaces the rows. `silent` reloads them all (a resync): it never
        // flags loading, and a failure keeps the rows as they were.
        async load(slug, { silent = false } = {}) {
            if (this.project !== slug) {
                this.$reset();
                this.project = slug;
                inflight = null;
            } else if (!silent && (this.loaded || inflight)) {
                return inflight ?? undefined;
            }
            if (!silent) {
                this.loading = true;
                this.error = false;
            }
            const request = (async () => {
                try {
                    const payload = await apiGet(apiPath`/api/projects/${slug}/roadmaps`);
                    if (this.project !== slug) return; // another project was selected meanwhile
                    const rows = Array.isArray(payload.data) ? payload.data : [];
                    const listed = new Set(rows.map((row) => row.id));
                    Object.keys(this.byId).filter((id) => !listed.has(Number(id))).forEach((id) => this.remove(id));
                    rows.forEach((row) => this.apply(row));
                    this.canCreate = payload.meta?.can_create ?? false;
                    this.loaded = true;
                    this.error = false;
                } catch {
                    if (!silent && this.project === slug) this.error = true;
                } finally {
                    if (!silent && this.project === slug) this.loading = false;
                    if (inflight === request) inflight = null;
                }
            })();
            if (!silent) inflight = request;
            return request;
        },

        // Send a write and apply what it returns: a roadmap row as `data` (plus
        // any it unmarked, as `roadmaps`), or a milestone's roadmap as
        // `roadmap`. Dropped when another project was selected meanwhile.
        async write(call) {
            const slug = this.project;
            const payload = await call(apiPath`/api/projects/${slug}`);
            if (slug !== this.project || !payload) return payload?.data;
            (payload.roadmaps ?? []).forEach((row) => this.apply(row));
            if (payload.roadmap) this.apply(payload.roadmap);
            return payload.roadmap ? payload.data : this.apply(payload.data);
        },

        fetchOne(id) {
            return this.write((base) => apiGet(under(base)`/roadmaps/${id}`));
        },

        // A roadmap or milestone a notification (live.js) lists as changed in
        // `project`: fetch the roadmap unless this version is held; a deleted
        // roadmap goes without a fetch. A failed fetch keeps the row.
        async take(project, change) {
            if (project !== this.project || !['roadmap', 'milestone'].includes(change.type)) return;
            const held = change.type === 'roadmap' ? this.find(change.id) : this.findMilestone(change.id);
            if (change.type === 'roadmap' && change.deleted) {
                this.remove(change.id);
                return;
            }
            if (change.deleted ? !held : held && held.updated_at === change.updated_at) return;
            try {
                await this.fetchOne(change.type === 'roadmap' ? change.id : change.roadmap);
            } catch {
                // The next change, or a resync, tries again.
            }
        },

        // Throws on failure so callers render the server's inline 422.
        create(body) {
            return this.write((base) => apiPost(under(base)`/roadmaps`, body));
        },

        update(id, body) {
            return this.write((base) => apiPatch(under(base)`/roadmaps/${id}`, body));
        },

        async destroy(id) {
            await apiDelete(apiPath`/api/projects/${this.project}/roadmaps/${id}`);
            this.remove(id);
        },

        choose(id) {
            return this.write((base) => apiPut(under(base)`/roadmaps/${id}/chosen`));
        },

        unchoose(id) {
            return this.write((base) => apiDelete(under(base)`/roadmaps/${id}/chosen`));
        },

        addMilestone(roadmapId, body) {
            return this.write((base) => apiPost(under(base)`/roadmaps/${roadmapId}/milestones`, body));
        },

        updateMilestone(id, body) {
            return this.write((base) => apiPatch(under(base)`/milestones/${id}`, body));
        },

        removeMilestone(id) {
            return this.write((base) => apiDelete(under(base)`/milestones/${id}`));
        },

        // One step up (-1) or down (+1): the whole new order goes to the API.
        moveMilestone(id, step) {
            const roadmap = this.items.find((r) => r.milestones.some((m) => m.id === id));
            const ids = roadmap.milestones.map((m) => m.id);
            const from = ids.indexOf(id);
            const to = from + step;
            if (to < 0 || to >= ids.length) return undefined;
            [ids[from], ids[to]] = [ids[to], ids[from]];
            return this.write((base) => apiPut(under(base)`/roadmaps/${roadmap.id}/milestones/order`, { ids }));
        },
    },
});
