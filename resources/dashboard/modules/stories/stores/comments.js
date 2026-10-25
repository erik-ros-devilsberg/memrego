// The comments store: the comments of the story open on its page, newest
// first, as the API lists them. Opening another story replaces them. A write
// returns the story too (its comment count moved), which goes to the stories
// store through its `apply`, so no count is kept by hand; that version of the
// story is remembered, so this tab does not reload for its own write.
import { defineStore } from 'pinia';
import { apiGet, apiPost, apiPatch, apiDelete } from '../../../shared/api.js';
import { useStoriesStore } from './stories.js';

// The load in flight, so concurrent callers share one request.
let inflight = null;

export const useCommentsStore = defineStore('comments', {
    state: () => ({
        project: null,
        storySlug: null, // the story the comments belong to
        storyVersion: null, // the story's updated_at a write of this tab returned
        byId: {},
        loading: false,
        error: false,
        loaded: false,
    }),

    getters: {
        items: (state) => Object.values(state.byId).sort((a, b) => b.id - a.id),

        url: (state) => `/api/projects/${state.project}/stories/${state.storySlug}/comments`,
    },

    actions: {
        // Load the story's comments; a no-op once they are held. Another story
        // replaces them. `reload` fetches again (another member commented): it
        // never flags loading, and a failure keeps the comments as they were.
        async load(project, storySlug, { reload = false } = {}) {
            if (this.project !== project || this.storySlug !== storySlug) {
                this.$reset();
                this.project = project;
                this.storySlug = storySlug;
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
                    if (url !== this.url) return; // another story was opened meanwhile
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

        // Apply a write's answer: the comment (unless it was deleted) and the
        // story, for the story that is still open.
        applyResponse(url, payload, removedId = null) {
            const stories = useStoriesStore();
            if (payload?.story) this.storyVersion = payload.story.updated_at;
            if (payload?.story && stories.project === this.project) stories.apply(payload.story);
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
