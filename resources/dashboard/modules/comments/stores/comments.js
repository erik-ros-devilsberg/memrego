// The comments store: the comments of the thread open on its page, newest
// first, as the API lists them. A thread is a story's (the story page), a
// sprint's (the sprint page), a request's (the request detail), a roadmap's or a milestone's (the Roadmaps
// page), or a work package's (its dialog); opening another replaces them. A write returns the thread's owner too
// (its comment count moved; a milestone's comes inside its roadmap row), which
// goes to its own store through that store's `apply`, so no
// count is kept by hand; that version of the owner is remembered, so this tab
// does not reload for its own write.
import { defineStore } from 'pinia';
import { apiGet, apiPost, apiPatch, apiDelete, apiPath, under } from '../../../shared/api.js';
import { useStoriesStore } from '../../stories/stores/stories.js';
import { useSubmissionsStore } from '../../requests/stores/submissions.js';
import { useRoadmapsStore } from '../../roadmaps/stores/roadmaps.js';
import { useSprintsStore } from '../../sprints/stores/sprints.js';
import { useWorkPackagesStore } from '../../sprints/stores/workPackages.js';

// The load in flight, so concurrent callers share one request.
let inflight = null;

const inProject = (path) => (project, key) => `${apiPath`/api/projects/${project}`}/${path}/${apiPath`${key}`}/comments`;

// Each kind of thread: where it lives, the store its owner goes to, under which
// key a write returns the owner, and the owner's version in it.
const THREADS = {
    story: { url: inProject('stories'), owner: useStoriesStore, field: 'story' },
    request: { url: inProject('submissions'), owner: useSubmissionsStore, field: 'request' },
    sprint: { url: inProject('sprints'), owner: useSprintsStore, field: 'sprint' },
    roadmap: { url: inProject('roadmaps'), owner: useRoadmapsStore, field: 'roadmap' },
    milestone: {
        url: inProject('milestones'),
        owner: useRoadmapsStore,
        field: 'roadmap',
        version: (roadmap, id) => roadmap.milestones?.find((m) => m.id === id)?.updated_at,
    },
    work_package: {
        // A work package is addressed within its sprint: the key is "<sprint slug>/<id>".
        url: (project, key) => {
            const [sprint, id] = key.split('/');
            return apiPath`/api/projects/${project}/sprints/${sprint}/work-packages/${id}/comments`;
        },
        owner: useWorkPackagesStore,
        field: 'work_package',
    },
};

export const useCommentsStore = defineStore('comments', {
    state: () => ({
        project: null,
        type: null, // one of THREADS
        key: null, // the story's or sprint's slug, "<sprint>/<id>" for a work package, else the owner's id
        version: null, // the owner's updated_at a write of this tab returned
        byId: {},
        loading: false,
        error: false,
        loaded: false,
    }),

    getters: {
        items: (state) => Object.values(state.byId).sort((a, b) => b.id - a.id),

        url: (state) => THREADS[state.type]?.url(state.project, state.key) ?? null,
    },

    actions: {
        // Load a thread's comments; a no-op once they are held. Another thread
        // replaces them. `reload` fetches again (another member commented): it
        // never flags loading, and a failure keeps the comments as they were.
        async load(project, type, key, { reload = false } = {}) {
            if (this.project !== project || this.type !== type || this.key !== key) {
                this.$reset();
                this.project = project;
                this.type = type;
                this.key = key;
                inflight = null;
            } else if (!reload && (this.loaded || inflight)) {
                return inflight ?? undefined;
            }
            if (!reload) {
                this.loading = true;
                this.error = false;
            }
            const url = this.url;
            const request = (async () => {
                try {
                    const payload = await apiGet(url);
                    if (url !== this.url) return; // another thread was opened meanwhile
                    this.byId = Object.fromEntries((payload.data ?? []).map((c) => [c.id, c]));
                    this.loaded = true;
                    this.error = false;
                } catch {
                    if (!reload && url === this.url) this.error = true;
                } finally {
                    if (!reload && url === this.url) this.loading = false;
                    if (inflight === request) inflight = null;
                }
            })();
            if (!reload) inflight = request;
            return request;
        },

        // Apply a write's answer for the thread it was sent to (`url`, `type`,
        // `key`): the owner to its store, and the comment (unless it was deleted)
        // for the thread still open.
        applyResponse({ url, type, key }, payload, removedId = null) {
            const thread = THREADS[type];
            const owner = payload?.[thread.field];
            if (owner) {
                this.version = thread.version ? thread.version(owner, key) : owner.updated_at;
                const store = thread.owner();
                if (store.project === this.project) store.apply(owner);
            }
            if (url !== this.url) return payload?.data;
            if (removedId !== null) delete this.byId[removedId];
            else this.byId[payload.data.id] = payload.data;
            return payload.data;
        },

        // The thread a write is for, taken before it is sent.
        thread() {
            return { url: this.url, type: this.type, key: this.key };
        },

        // Throws on failure (a 422 for an over-long body) so the panel shows it.
        async add(body) {
            const thread = this.thread();
            return this.applyResponse(thread, await apiPost(thread.url, { body }));
        },

        // Edit the body of one of the viewer's own comments.
        async edit(id, body) {
            const thread = this.thread();
            return this.applyResponse(thread, await apiPatch(under(thread.url)`/${id}`, { body }));
        },

        async remove(id) {
            const thread = this.thread();
            this.applyResponse(thread, await apiDelete(under(thread.url)`/${id}`), id);
        },
    },
});
