// The story-comments store — a per-story source of truth for the comments panel
// on the story detail view (`StoryComments`).
//
// Follows the other stores' bucket pattern, but keyed by project + story slug
// since comments belong to one story: each story gets { items, loading, error,
// loaded }. Items are kept newest first, matching the API order. Adding or
// removing a comment also nudges the story's `comment_count` in the stories
// store, so the story list reflects it without a reload.
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiGet, apiPost, apiPatch, apiDelete } from '../../../shared/api.js';
import { useStoriesStore } from './stories.js';

export const useCommentsStore = defineStore('comments', () => {
    const byKey = ref({});
    const inflight = {};

    const keyFor = (projectSlug, storySlug) => `${projectSlug}/${storySlug}`;
    const urlFor = (projectSlug, storySlug) => `/api/projects/${projectSlug}/stories/${storySlug}/comments`;

    function forStory(projectSlug, storySlug) {
        const key = keyFor(projectSlug, storySlug);
        if (!byKey.value[key]) {
            byKey.value[key] = { items: [], loading: false, error: false, loaded: false };
        }
        return byKey.value[key];
    }

    async function load(projectSlug, storySlug, { force = false } = {}) {
        const bucket = forStory(projectSlug, storySlug);
        const key = keyFor(projectSlug, storySlug);
        if (!force && bucket.loaded) {
            return;
        }
        if (inflight[key]) {
            return inflight[key];
        }
        bucket.loading = true;
        bucket.error = false;
        inflight[key] = (async () => {
            try {
                const payload = await apiGet(urlFor(projectSlug, storySlug));
                bucket.items = Array.isArray(payload.data) ? payload.data : [];
                bucket.loaded = true;
            } catch {
                bucket.error = true;
            } finally {
                bucket.loading = false;
                delete inflight[key];
            }
        })();
        return inflight[key];
    }

    // Post a new comment; it goes on top (newest first). Throws on failure (e.g.
    // a 422 for an over-long body) so the panel can show the message inline.
    async function add(projectSlug, storySlug, body) {
        const payload = await apiPost(urlFor(projectSlug, storySlug), { body });
        const bucket = forStory(projectSlug, storySlug);
        bucket.items = [payload.data, ...bucket.items];
        useStoriesStore().adjustCommentCount(projectSlug, storySlug, 1);
        return payload.data;
    }

    // Edit the body of one of the viewer's own comments; replace it in place.
    async function edit(projectSlug, storySlug, commentId, body) {
        const payload = await apiPatch(`${urlFor(projectSlug, storySlug)}/${commentId}`, { body });
        const bucket = forStory(projectSlug, storySlug);
        bucket.items = bucket.items.map((c) => (c.id === commentId ? payload.data : c));
        return payload.data;
    }

    async function remove(projectSlug, storySlug, commentId) {
        await apiDelete(`${urlFor(projectSlug, storySlug)}/${commentId}`);
        const bucket = forStory(projectSlug, storySlug);
        bucket.items = bucket.items.filter((c) => c.id !== commentId);
        useStoriesStore().adjustCommentCount(projectSlug, storySlug, -1);
    }

    return { for: forStory, load, add, edit, remove };
});
