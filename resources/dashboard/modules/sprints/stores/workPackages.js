// The work packages store: the open project's work packages, each held once,
// by id. Unlike sprints and stories they are not loaded with the project: a
// sprint's work packages load once, when a page first needs them (the sprint
// page, or a story page whose story is in a running sprint), and nothing
// reloads them afterwards. A sprint's work packages are a getter.
//
// Rows come in one way, `apply`, and leave one way, `remove`: from a sprint's
// load, from every write's response, and from the work package a notification
// names (`take`). An older version of a row never overwrites a newer one. A
// work package response also carries its sprint row (its counts moved), which
// goes to the sprints store through its own `apply`.
//
// It also holds the sprint page's open work package dialog (`dialog`): one
// work package to read and edit (`{ id }`), or a new one (`{ id: null, story }`,
// the story slug it starts linked to, or null).
import { defineStore } from 'pinia';
import { apiDelete, apiGet, apiPatch, apiPost, apiPut, apiPath, under } from '../../../shared/api.js';
import { useSprintsStore } from './sprints.js';

// The loads in flight, by sprint slug, so concurrent callers share one request.
let inflight = {};

export const useWorkPackagesStore = defineStore('workPackages', {
    state: () => ({
        project: null, // the slug the rows belong to
        byId: {},
        loads: {}, // by sprint slug: 'loading' | 'loaded' | 'failed'
        canCreate: {}, // by sprint slug: whether the viewer may add one
        dialog: null, // { id } to edit one, { id: null, story } to add one
    }),

    getters: {
        find: (state) => (id) => state.byId[id] ?? null,

        // A sprint's work packages, in their order.
        forSprint: (state) => (sprintId) => Object.values(state.byId)
            .filter((w) => w.sprint_id === sprintId)
            .sort((a, b) => a.position - b.position),

        loaded: (state) => (sprintSlug) => state.loads[sprintSlug] === 'loaded',
    },

    actions: {
        // Open the work package dialog, or close it with null.
        show(dialog) {
            this.dialog = dialog;
        },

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

        // Load a sprint's work packages; a no-op once they are held. Another
        // project replaces every row. `silent` reloads them (a resync): it never
        // marks loading, and a failure keeps the rows as they were.
        async load(projectSlug, sprintSlug, { silent = false } = {}) {
            if (this.project !== projectSlug) {
                this.$reset();
                this.project = projectSlug;
                inflight = {};
            } else if (!silent && (this.loads[sprintSlug] === 'loaded' || inflight[sprintSlug])) {
                return inflight[sprintSlug];
            }
            if (!silent) this.loads[sprintSlug] = 'loading';
            const request = (async () => {
                try {
                    const payload = await apiGet(apiPath`/api/projects/${projectSlug}/sprints/${sprintSlug}/work-packages`);
                    if (this.project !== projectSlug) return; // another project was selected meanwhile
                    const rows = Array.isArray(payload.data) ? payload.data : [];
                    const sprintId = useSprintsStore().findBySlug(sprintSlug)?.id ?? rows[0]?.sprint_id;
                    const listed = new Set(rows.map((row) => row.id));
                    this.forSprint(sprintId).filter((w) => !listed.has(w.id)).forEach((w) => this.remove(w.id));
                    rows.forEach((row) => this.apply(row));
                    this.canCreate[sprintSlug] = payload.meta?.can_create === true;
                    this.loads[sprintSlug] = 'loaded';
                } catch {
                    if (!silent && this.project === projectSlug) this.loads[sprintSlug] = 'failed';
                } finally {
                    if (inflight[sprintSlug] === request) delete inflight[sprintSlug];
                }
            })();
            if (!silent) inflight[sprintSlug] = request;
            return request;
        },

        // A work package response: the work package (none once deleted) and
        // its sprint row. Dropped when another project was selected meanwhile.
        applyResponse(slug, payload) {
            if (slug !== this.project) return payload.data ?? null;
            const sprints = useSprintsStore();
            if (payload.sprint && sprints.project === slug) sprints.apply(payload.sprint);
            return payload.data ? this.apply(payload.data) : null;
        },

        // Send a write and apply what it returns. Throws on failure so the caller shows the error.
        async write(sprintSlug, call) {
            const slug = this.project;
            return this.applyResponse(slug, await call(apiPath`/api/projects/${slug}/sprints/${sprintSlug}/work-packages`));
        },

        fetchOne(sprintSlug, id) {
            return this.write(sprintSlug, (base) => apiGet(under(base)`/${id}`));
        },

        // A work package a notification (live.js) lists as changed in
        // `project`: fetch it (its sprint row comes along) when its sprint's
        // work packages are held and this version is not; a deleted one goes
        // without a fetch. A failed fetch keeps the row.
        async take(project, change) {
            if (change.type !== 'work_package' || project !== this.project) return;
            if (change.deleted) {
                this.remove(change.id);
                return;
            }
            if (!this.loaded(change.sprint)) return;
            if (change.updated_at && this.find(change.id)?.updated_at === change.updated_at) return;
            try {
                await this.fetchOne(change.sprint, change.id);
            } catch {
                // The next change, or a resync, tries again.
            }
        },

        // A new one at the end of the sprint: `title`, `description`, `checklist`,
        // `module` and `story` (a sprint story slug, or null).
        create(sprintSlug, body) {
            return this.write(sprintSlug, (base) => apiPost(base, body));
        },

        // The details, the status or the story link (`story`: a sprint story slug, or null).
        update(sprintSlug, id, body) {
            return this.write(sprintSlug, (base) => apiPatch(under(base)`/${id}`, body));
        },

        // The assignee: a user id to claim or hand over, null to release.
        assign(sprintSlug, id, userId) {
            return this.write(sprintSlug, (base) => apiPut(under(base)`/${id}/assignee`, { user_id: userId }));
        },

        // Delete it: the response carries only the sprint row.
        async destroy(sprintSlug, id) {
            await this.write(sprintSlug, (base) => apiDelete(under(base)`/${id}`));
            this.remove(id);
        },
    },
});
