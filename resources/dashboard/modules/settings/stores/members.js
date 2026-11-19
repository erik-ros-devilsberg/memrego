// The members store: the open project's roster (each user with their role on
// the project), each held once, by id, plus the index's `can_manage` and
// `assignable_roles` meta. Loading another project replaces it. The Settings
// roster and the work package dialog's assignee list read it.
//
// Rows come in one way, `apply`, and leave one way, `remove`: from the load and
// every write's response. Members are part of their project, so a member change
// someone else makes arrives as a change to the project; the project layout
// then reloads the roster silently (ProjectDetail).
import { defineStore } from 'pinia';
import { apiDelete, apiGet, apiPost, apiPath } from '../../../shared/api.js';

// The load in flight per store, so concurrent callers share one request.
const inflight = new WeakMap();

export const useMembersStore = defineStore('members', {
    state: () => ({
        project: null, // the slug the roster belongs to
        byId: {},
        loading: false,
        error: false,
        loaded: false,
        canManage: false,
        assignableRoles: [],
    }),

    getters: {
        // By name, as the roster shows them.
        items: (state) => Object.values(state.byId).sort((a, b) => a.name.localeCompare(b.name)),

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

        // The project's roster; a no-op once held. Another project replaces it.
        // `silent` reloads it (a pushed project change, a resync): it never flags
        // loading, and a failure keeps the roster as it was.
        async load(projectSlug, { silent = false } = {}) {
            if (this.project !== projectSlug) {
                this.$reset();
                this.project = projectSlug;
                inflight.delete(this);
            } else if (!silent && (this.loaded || inflight.has(this))) {
                return inflight.get(this);
            }
            if (!silent) {
                this.loading = true;
                this.error = false;
            }
            const request = (async () => {
                try {
                    const payload = await apiGet(apiPath`/api/projects/${projectSlug}/members`);
                    if (this.project !== projectSlug) return; // another project was selected meanwhile
                    this.byId = {};
                    (payload.data ?? []).forEach((row) => this.apply(row));
                    this.canManage = payload.meta?.can_manage ?? false;
                    this.assignableRoles = payload.meta?.assignable_roles ?? [];
                    this.loaded = true;
                } catch {
                    if (!silent && this.project === projectSlug) this.error = true;
                } finally {
                    if (!silent && this.project === projectSlug) this.loading = false;
                    if (inflight.get(this) === request) inflight.delete(this);
                }
            })();
            if (!silent) inflight.set(this, request);
            return request;
        },

        // Invite by email (find-or-create, then attach); the new member joins the
        // roster. Throws on failure (already a member) so the form shows it.
        async invite(body) {
            return this.apply((await apiPost(apiPath`/api/projects/${this.project}/members`, body)).data);
        },

        // Remove a member. Throws on the last-product-owner 422 so it shows inline.
        async destroy(id) {
            await apiDelete(apiPath`/api/projects/${this.project}/members/${id}`);
            this.remove(id);
        },
    },
});
