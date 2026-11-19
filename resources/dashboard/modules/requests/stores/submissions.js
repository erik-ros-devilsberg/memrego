// The requests store: the open project's requests (submissions), each held
// once, by id. It loads once when the project is selected (ProjectDetail), and
// selecting another project replaces it. Everything shown about requests
// anywhere (the requests page, a story's requests, the request picker, the
// dashboard's numbers) is a getter over these rows, never a copy or a fetch of
// its own; filtering, search and paging happen in the components.
//
// Rows come in one way, `apply`, and leave one way, `remove`: from the load,
// from every write's response, and from the request a notification names
// (`take`). An older version of a row never overwrites a newer one.
//
// It also holds the requests page's state: the open request (from the URL),
// the dialog open on the page, the image open in the lightbox, the bulk-delete
// selection and the last failed action. A dialog's draft (what is typed in it)
// stays in the dialog, so closing it discards the draft.
import { defineStore } from 'pinia';
import { apiGet, apiPost, apiPatch, apiPut, apiDelete, apiPath, under } from '../../../shared/api.js';

const WEEK = 7 * 24 * 60 * 60 * 1000;

// The load in flight, so concurrent callers share one request.
let inflight = null;

export const useSubmissionsStore = defineStore('submissions', {
    state: () => ({
        project: null, // the slug the rows belong to
        byId: {},
        openId: null, // the request open on the requests page (from its URL)
        dialog: null, // 'new' | 'edit' | 'story' | 'decline' | 'move' | 'delete' | null
        viewing: null, // the index of the open request's image in the lightbox
        selecting: false, // bulk delete: rows are checkboxes
        chosen: [], // the ids picked for bulk delete
        failure: null, // what the last list or detail action could not do
        loading: false,
        error: false,
        loaded: false,
        canCreate: false,
        canDelete: false,
    }),

    getters: {
        // Newest first, as the API lists them.
        items: (state) => Object.values(state.byId).sort((a, b) =>
            (b.created_at ?? '').localeCompare(a.created_at ?? '') || b.id - a.id),

        newRequests() {
            return this.items.filter((s) => s.status === 'new');
        },

        // Each story's requests, grouped once, so a story list counts them cheaply.
        byStory() {
            const groups = {};
            this.items.forEach((s) => {
                if (s.user_story_id != null) (groups[s.user_story_id] ??= []).push(s);
            });
            return groups;
        },

        // The dashboard's request tiles. There is no done-at stamp: a done
        // request's last update is when its story was accepted (as the API counts it).
        numbers() {
            const open = this.newRequests;
            const bugs = open.filter((s) => s.type === 'bug').length;
            const since = Date.now() - WEEK;
            return {
                to_decide: open.length,
                bugs,
                features: open.length - bugs,
                oldest_at: open.map((s) => s.created_at).sort()[0] ?? null,
                in_progress: this.items.filter((s) => s.status === 'promoted').length,
                done_this_week: this.items.filter((s) => s.status === 'done' && Date.parse(s.updated_at) >= since).length,
            };
        },

        find: (state) => (id) => state.byId[id] ?? null,

        forStory() {
            return (storyId) => this.byStory[storyId] ?? [];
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

        // Opening another request (or none) closes what belonged to the last one.
        open(id) {
            this.openId = id;
            this.dialog = null;
            this.viewing = null;
            this.failure = null;
        },

        show(dialog) {
            this.dialog = dialog;
            this.failure = null;
        },

        // The lightbox shows the open request's image at this index (null closes it).
        view(index) {
            this.viewing = index;
        },

        fail(message) {
            this.failure = message;
        },

        startSelecting() {
            this.chosen = [];
            this.failure = null;
            this.selecting = true;
        },

        stopSelecting() {
            this.selecting = false;
            this.chosen = [];
            this.dialog = null;
        },

        choose(id, on) {
            this.chosen = on ? [...this.chosen, id] : this.chosen.filter((chosen) => chosen !== id);
        },

        async deleteChosen() {
            this.dialog = null;
            try {
                await this.removeMany(this.chosen);
                this.stopSelecting();
            } catch {
                this.fail('Could not delete the requests. Please try again.');
            }
        },

        // Load the project's requests; a no-op once they are held. Another slug
        // replaces the rows. `silent` reloads them all (a cascade from a story or
        // sprint change, or a resync): it never flags loading, and a failure keeps
        // the rows as they were.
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
                    const payload = await apiGet(apiPath`/api/projects/${slug}/submissions`);
                    if (this.project !== slug) return; // another project was selected meanwhile
                    const rows = Array.isArray(payload.data) ? payload.data : [];
                    const listed = new Set(rows.map((row) => row.id));
                    Object.keys(this.byId).filter((id) => !listed.has(Number(id))).forEach((id) => this.remove(id));
                    rows.forEach((row) => this.apply(row));
                    this.canCreate = payload.meta?.can_create ?? false;
                    this.canDelete = payload.meta?.can_delete === true;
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

        // Send a write and apply the request it returns; a response for a project
        // that is no longer selected is dropped.
        async write(call) {
            const slug = this.project;
            const payload = await call(apiPath`/api/projects/${slug}/submissions`);
            return slug === this.project ? this.apply(payload.data) : payload.data;
        },

        fetchOne(id) {
            return this.write((base) => apiGet(under(base)`/${id}`));
        },

        // A request a notification (live.js) lists as changed in `project`:
        // fetch it, unless this version is already held; a deleted one goes
        // without a fetch. A failed fetch keeps the row.
        async take(project, change) {
            if (change.type !== 'request' || project !== this.project) return;
            if (change.deleted) {
                this.remove(change.id);
                return;
            }
            if (change.updated_at && this.find(change.id)?.updated_at === change.updated_at) return;
            try {
                await this.fetchOne(change.id);
            } catch {
                // The next change, or a resync, tries again.
            }
        },

        create(body) {
            return this.write((base) => apiPost(base, body));
        },

        update(id, body) {
            return this.write((base) => apiPatch(under(base)`/${id}`, body));
        },

        attachStory(id, storyId) {
            return this.write((base) => apiPut(under(base)`/${id}/story`, { user_story_id: storyId }));
        },

        detachStory(id) {
            return this.write((base) => apiDelete(under(base)`/${id}/story`));
        },

        // The reason is optional; the requester sees it.
        decline(id, reason = '') {
            return this.write((base) => apiPost(under(base)`/${id}/decline`, reason ? { reason } : undefined));
        },

        reopen(id) {
            return this.write((base) => apiPost(under(base)`/${id}/reopen`));
        },

        // Done by hand; an attached story stays, and reopen takes it back to new.
        markDone(id) {
            return this.write((base) => apiPost(under(base)`/${id}/done`));
        },

        // Up or down on an open request; the request comes back with its tally.
        vote(id, direction) {
            return this.write((base) => apiPut(under(base)`/${id}/vote`, { direction }));
        },

        withdrawVote(id) {
            return this.write((base) => apiDelete(under(base)`/${id}/vote`));
        },

        // Move a request to another project. It is this project's no more, so the
        // row goes (and closes if it was open); the moved request is returned for
        // whoever wants to follow it.
        async move(id, projectSlug) {
            const slug = this.project;
            const payload = await apiPut(apiPath`/api/projects/${slug}/submissions/${id}/project`, { project: projectSlug });
            if (slug === this.project) {
                this.remove(id);
                if (this.openId === id) this.open(null);
            }
            return payload.data;
        },

        addImage(id, file) {
            const form = new FormData();
            form.append('image', file);
            return this.write((base) => apiPost(under(base)`/${id}/images`, form));
        },

        removeImage(id, imageId) {
            return this.write((base) => apiDelete(under(base)`/${id}/images/${imageId}`));
        },

        // Delete several requests in one call (a product owner clearing a batch).
        async removeMany(ids) {
            const slug = this.project;
            await apiPost(apiPath`/api/projects/${slug}/submissions/delete`, { ids });
            if (slug === this.project) ids.forEach((id) => this.remove(id));
        },
    },
});
