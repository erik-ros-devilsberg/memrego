// The sprints store: the open project's sprints, each held once, by id. It
// loads once when the project is selected (ProjectDetail, for who sees
// sprints), and selecting another project replaces it. Everything shown about
// sprints anywhere (the sprints list, a sprint page, a story's sprint picker)
// is a getter over these rows, never a copy or a fetch of its own; tabs and
// search happen in the components.
//
// Rows come in one way, `apply`, and leave one way, `remove`: from the load,
// from every write's response, and from the sprint a notification names
// (`take`). An older version of a row never overwrites a newer one. A row names
// its stories by id; the stories themselves are the stories store's. A sprint
// response also carries the stories it holds or moved and their requests,
// complete; they go to the stories and requests stores through their own `apply`.
//
// It also holds the sprint pages' state: the dialog open on the page and the
// last failed action. A dialog's draft (what is
// typed in it) stays in the dialog, so closing it discards the draft.
//
// The approve and close gates stay server-side: these actions just call the
// API, which enforces the human-only policy.
import { defineStore } from 'pinia';
import { apiGet, apiPatch, apiPost, apiPath, under } from '../../../shared/api.js';
import { useStoriesStore } from '../../stories/stores/stories.js';
import { useSubmissionsStore } from '../../requests/stores/submissions.js';

// The load in flight, so concurrent callers share one request.
let inflight = null;

export const useSprintsStore = defineStore('sprints', {
    state: () => ({
        project: null, // the slug the rows belong to
        byId: {},
        dialog: null, // 'new' | 'header' | 'goal' | 'risks' | 'unapprove' | 'cancel' | 'close' | null
        failure: null, // what the last action on a sprint page could not do
        loading: false,
        error: false,
        loaded: false,
        canCreate: false,
    }),

    getters: {
        // By slug, as the API lists them.
        items: (state) => Object.values(state.byId).sort((a, b) => a.slug.localeCompare(b.slug)),

        find: (state) => (id) => state.byId[id] ?? null,

        findBySlug() {
            return (slug) => this.items.find((s) => s.slug === slug) ?? null;
        },

        // The sprint being worked on: one in progress, else one in review, the
        // earliest first. The dashboard's panel; null when there is none.
        running() {
            const rank = { in_progress: 0, review: 1 };
            return this.items
                .filter((s) => s.status in rank)
                .sort((a, b) => rank[a.status] - rank[b.status] || (a.start_date ?? '').localeCompare(b.start_date ?? ''))[0] ?? null;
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

        // Opening a sprint page closes what belonged to the last one.
        open() {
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

        // Load the project's sprints; a no-op once they are held. Another slug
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
                    const payload = await apiGet(apiPath`/api/projects/${slug}/sprints`);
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

        // A sprint response: the sprint row, plus the stories it holds or moved
        // and their requests. Dropped when another project was selected meanwhile.
        applyResponse(slug, payload) {
            if (slug !== this.project) return payload.data;
            const stories = useStoriesStore();
            if (stories.project === slug) (payload.stories ?? []).forEach((row) => stories.apply(row));
            const requests = useSubmissionsStore();
            if (requests.project === slug) (payload.requests ?? []).forEach((row) => requests.apply(row));
            return this.apply(payload.data);
        },

        // Send a write and apply what it returns.
        async write(call) {
            const slug = this.project;
            return this.applyResponse(slug, await call(apiPath`/api/projects/${slug}/sprints`));
        },

        fetchOne(sprintSlug) {
            return this.write((base) => apiGet(under(base)`/${sprintSlug}`));
        },

        // A sprint a notification (live.js) lists as changed in `project`: fetch
        // it (its stories and requests come along), unless this version is
        // already held; a deleted one goes without a fetch. A failed fetch keeps
        // the row.
        async take(project, change) {
            if (change.type !== 'sprint' || project !== this.project) return;
            if (change.deleted) {
                this.remove(change.id);
                return;
            }
            if (change.updated_at && this.find(change.id)?.updated_at === change.updated_at) return;
            try {
                await this.fetchOne(change.slug);
            } catch {
                // The next change, or a resync, tries again.
            }
        },

        // Propose a sprint. Throws on failure so callers render the server's inline 422.
        create(body) {
            return this.write((base) => apiPost(base, body));
        },

        // A field edit, a plain status move (review back to running) or a change of its stories.
        update(sprintSlug, body) {
            return this.write((base) => apiPatch(under(base)`/${sprintSlug}`, body));
        },

        // The product owner approves the plan, which starts the sprint.
        approve(sprintSlug) {
            return this.write((base) => apiPatch(under(base)`/${sprintSlug}/approve`));
        },

        // Taking back an approval made by mistake: the sprint is proposed again
        // and its stories go back to shaping.
        unapprove(sprintSlug) {
            return this.write((base) => apiPatch(under(base)`/${sprintSlug}/unapprove`));
        },

        // Cancelling empties the sprint: each story goes back to the backlog or
        // is archived, as `stories` says (story slug to `backlog` or `archive`).
        cancel(sprintSlug, stories = {}) {
            return this.write((base) => apiPatch(under(base)`/${sprintSlug}/cancel`, { stories }));
        },

        // Closing takes no decisions: accepted stories stay done, the others go back.
        close(sprintSlug) {
            return this.write((base) => apiPatch(under(base)`/${sprintSlug}/close`));
        },
    },
});
