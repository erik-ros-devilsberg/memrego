// The stories store: the open project's stories, each held once, by id. It
// loads once when the project is selected (ProjectDetail), and selecting
// another project replaces it. Everything shown about stories anywhere (the
// stories list, a story page, the story pickers, a new sprint's backlog) is a
// getter over these rows, never a copy or a fetch of its own; filtering,
// search and paging happen in the components.
//
// Rows come in one way, `apply`, and leave one way, `remove`: from the load,
// from every write's response, and from the story a notification names
// (`take`). An older version of a row never overwrites a newer one. A story
// response also carries the story's requests, complete (a status move makes
// them follow); they go to the requests store through its own `apply`. A plan
// also returns every sprint the story left or joined, for the sprints store, and
// a rename the work packages that carry the title, for the work packages store.
//
// It also holds the story pages' state: the open story (from the URL), the
// dialog open on the page and the last failed action. A dialog's draft (what is
// typed in it) stays in the dialog, so closing it discards the draft. And the
// trail: the slugs of the list a story was opened from (its filters, search and
// order; every page), and the one the user is at, so the story page offers the
// previous and the next. Only the list and the page's controls set it: a story
// opened any other way is not `at`, and shows no controls.
import { defineStore } from 'pinia';
import { apiGet, apiPost, apiPatch, apiPut, apiDelete, apiPath, under } from '../../../shared/api.js';
import { useSubmissionsStore } from '../../requests/stores/submissions.js';
import { useSprintsStore } from '../../sprints/stores/sprints.js';
import { useWorkPackagesStore } from '../../sprints/stores/workPackages.js';

// The load in flight, so concurrent callers share one request.
let inflight = null;

export const useStoriesStore = defineStore('stories', {
    state: () => ({
        project: null, // the slug the rows belong to
        byId: {},
        openSlug: null, // the story open on its page (from its URL)
        trail: null, // { project, slugs, at }: the list a story was opened from
        dialog: null, // 'new' | 'edit' | 'sprint' | 'archive' | null
        failure: null, // what the last action on a story page could not do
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

        // On the trail at this story: { previous, next } slugs, each null at
        // that end. Undefined when the story was not opened from a list.
        aroundOnTrail: (state) => (project, slug) => {
            const { trail } = state;
            if (!trail || trail.project !== project || trail.at !== slug) return undefined;
            const i = trail.slugs.indexOf(slug);
            return { previous: trail.slugs[i - 1] ?? null, next: trail.slugs[i + 1] ?? null };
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

        // Opening another story (or none) closes what belonged to the last one.
        open(slug) {
            this.openSlug = slug;
            this.dialog = null;
            this.failure = null;
        },

        show(dialog) {
            this.dialog = dialog;
            this.failure = null;
        },

        follow(project, slugs, at) {
            this.trail = { project, slugs, at };
        },

        fail(message) {
            this.failure = message;
        },

        // Load the project's stories; a no-op once they are held. Another slug
        // replaces the rows. `silent` reloads them all (a cascade from a sprint
        // change, or a resync): it never flags loading, and a failure keeps the
        // rows as they were.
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
                    const payload = await apiGet(apiPath`/api/projects/${slug}/stories`);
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

        // A story response: the story row, plus its requests and the sprints and
        // work packages it changed when the endpoint sends them. Dropped when another project was
        // selected meanwhile.
        applyResponse(slug, payload) {
            if (slug !== this.project) return payload.data;
            const requests = useSubmissionsStore();
            if (requests.project === slug) (payload.requests ?? []).forEach((row) => requests.apply(row));
            const sprints = useSprintsStore();
            if (sprints.project === slug) (payload.sprints ?? []).forEach((row) => sprints.apply(row));
            const workPackages = useWorkPackagesStore();
            if (workPackages.project === slug) (payload.work_packages ?? []).forEach((row) => workPackages.apply(row));
            return this.apply(payload.data);
        },

        // Send a write and apply what it returns.
        async write(call) {
            const slug = this.project;
            return this.applyResponse(slug, await call(apiPath`/api/projects/${slug}/stories`));
        },

        fetchOne(storySlug) {
            return this.write((base) => apiGet(under(base)`/${storySlug}`));
        },

        // A story a notification (live.js) lists as changed in `project`: fetch
        // it (its requests come along), unless this version is already held; a
        // deleted one goes without a fetch. A failed fetch keeps the row.
        async take(project, change) {
            if (change.type !== 'story' || project !== this.project) return;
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

        create(body) {
            return this.write((base) => apiPost(base, body));
        },

        // A status-only change or a full edit (which may carry `reopen`). Throws
        // on failure so callers render the server's inline 422.
        update(storySlug, body) {
            return this.write((base) => apiPatch(under(base)`/${storySlug}`, body));
        },

        // The product owner's acceptance: the story becomes done, its requests
        // follow. `ticks` ({ criteria, definition_of_done }, by position) is
        // what was checked; the server records it and never refuses on it.
        accept(storySlug, ticks) {
            return this.write((base) => apiPatch(under(base)`/${storySlug}/accept`, ticks));
        },

        // Archiving is the API's delete; it returns the archived story.
        archive(storySlug) {
            return this.write((base) => apiDelete(under(base)`/${storySlug}`));
        },

        // Into an open sprint (slug), or back to the backlog (null).
        // `move` confirms taking it out of the proposed sprint it is in (sprints/moves.js).
        plan(storySlug, sprintSlug, move = false) {
            return this.write((base) => apiPut(under(base)`/${storySlug}/sprint`, { sprint: sprintSlug, ...(move ? { move: true } : {}) }));
        },
    },
});
