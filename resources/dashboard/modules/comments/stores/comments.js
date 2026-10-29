// The comments store: the comments of the thread open on its page, newest
// first, as the API lists them. A thread is a story's (the story page) or a
// request's (the request detail); opening another replaces them. A write
// returns the thread's owner too (its comment count moved), which goes to the
// stories or submissions store through its `apply`, so no count is kept by
// hand; that version of the owner is remembered, so this tab does not reload
// for its own write.
import { defineStore } from 'pinia';
import { apiGet, apiPost, apiPatch, apiDelete } from '../../../shared/api.js';
import { useStoriesStore } from '../../stories/stores/stories.js';
import { useSubmissionsStore } from '../../requests/stores/submissions.js';

// The load in flight, so concurrent callers share one request.
let inflight = null;

// Where each kind of thread lives under its project, and the store its owner goes to.
const THREADS = {
    story: { path: 'stories', owner: useStoriesStore },
    request: { path: 'submissions', owner: useSubmissionsStore },
};

export const useCommentsStore = defineStore('comments', {
    state: () => ({
        project: null,
        type: null, // 'story' or 'request'
        key: null, // the story's slug or the request's id
        version: null, // the owner's updated_at a write of this tab returned
        byId: {},
        loading: false,
        error: false,
        loaded: false,
    }),

    getters: {
        items: (state) => Object.values(state.byId).sort((a, b) => b.id - a.id),

        url: (state) => `/api/projects/${state.project}/${THREADS[state.type]?.path}/${state.key}/comments`,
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

        // Apply a write's answer: the owner (`story` or `request`) to its store,
        // and the comment (unless it was deleted) for the thread still open.
        applyResponse(url, payload, removedId = null) {
            const owner = payload?.story ?? payload?.request;
            if (owner) {
                this.version = owner.updated_at;
                const store = THREADS[payload.story ? 'story' : 'request'].owner();
                if (store.project === this.project) store.apply(owner);
            }
            if (url !== this.url) return payload?.data;
            if (removedId !== null) delete this.byId[removedId];
            else this.byId[payload.data.id] = payload.data;
            return payload.data;
        },

        // Throws on failure (a 422 for an over-long body) so the panel shows it.
        async add(body) {
            const url = this.url;
            return this.applyResponse(url, await apiPost(url, { body }));
        },

        // Edit the body of one of the viewer's own comments.
        async edit(id, body) {
            const url = this.url;
            return this.applyResponse(url, await apiPatch(`${url}/${id}`, { body }));
        },

        async remove(id) {
            const url = this.url;
            this.applyResponse(url, await apiDelete(`${url}/${id}`), id);
        },
    },
});
