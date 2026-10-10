// The user-stories store — a per-project source of truth shared by the story
// list (`StoryList`), the new-story form (`StoryForm`), and the single-story
// edit view (`StoryEdit`). Before this, each fetched/mutated stories on its own,
// so a status change, edit, or delete in one surface did not reflect in another
// without a reload.
//
// Follows the projects/submissions store pattern, keyed by project slug: each
// project gets a bucket of { items, loading, error, loaded, canCreate }. Because
// the index and show endpoints return the same full story shape (`toArray()` +
// `can`), the edit view can resolve a story straight from the cached list.
// api.js stays the transport; the resource's `can`/`meta` are preserved.
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiGet, apiPost, apiPut, apiPatch, apiDelete } from '../../../shared/api.js';

export const useStoriesStore = defineStore('stories', () => {
    const bySlug = ref({});
    const inflight = {};

    function forSlug(projectSlug) {
        if (!bySlug.value[projectSlug]) {
            bySlug.value[projectSlug] = {
                items: [], loading: false, error: false, loaded: false, canCreate: false,
                // The Stories page's one filtered page, kept apart from the full
                // list that pickers and the story page read.
                page: { items: [], loading: false, error: false, canCreate: false, paging: null, requested: '' },
            };
        }
        return bySlug.value[projectSlug];
    }

    async function load(projectSlug, { force = false } = {}) {
        const bucket = forSlug(projectSlug);
        if (!force && bucket.loaded) {
            return;
        }
        if (inflight[projectSlug]) {
            return inflight[projectSlug];
        }
        bucket.loading = true;
        bucket.error = false;
        inflight[projectSlug] = (async () => {
            try {
                const payload = await apiGet(`/api/projects/${projectSlug}/stories`);
                bucket.items = Array.isArray(payload.data) ? payload.data : [];
                bucket.canCreate = payload.meta?.can_create ?? false;
                bucket.loaded = true;
            } catch {
                bucket.error = true;
            } finally {
                bucket.loading = false;
                delete inflight[projectSlug];
            }
        })();
        return inflight[projectSlug];
    }

    // One filtered page for the Stories page (`filters`: status, q, page,
    // per_page; empty values dropped). Only the most recently requested query may
    // write, so a slow older response never overwrites a newer filter.
    async function loadPage(projectSlug, filters = {}) {
        const page = forSlug(projectSlug).page;
        const query = new URLSearchParams(Object.entries(filters).filter(([, value]) => value)).toString();
        page.requested = query;
        page.loading = true;
        page.error = false;
        try {
            const payload = await apiGet(`/api/projects/${projectSlug}/stories${query ? `?${query}` : ''}`);
            if (page.requested !== query) {
                return;
            }
            page.items = Array.isArray(payload.data) ? payload.data : [];
            page.canCreate = payload.meta?.can_create ?? false;
            page.paging = payload.meta?.total === undefined ? null : {
                currentPage: payload.meta.current_page,
                lastPage: payload.meta.last_page,
                perPage: payload.meta.per_page,
                total: payload.meta.total,
            };
        } catch {
            if (page.requested === query) {
                page.error = true;
            }
        } finally {
            if (page.requested === query) {
                page.loading = false;
            }
        }
    }

    // Replace a story by id, or append it when new. The loaded page only takes
    // replacements: what a page holds is the server's answer to its filter.
    function upsert(bucket, story) {
        const i = bucket.items.findIndex((s) => s.id === story.id);
        bucket.items = i === -1
            ? [...bucket.items, story]
            : bucket.items.map((s) => (s.id === story.id ? story : s));
        bucket.page.items = bucket.page.items.map((s) => (s.id === story.id ? story : s));
    }

    function findStory(projectSlug, storySlug) {
        return forSlug(projectSlug).items.find((s) => s.slug === storySlug) ?? null;
    }

    // Fetch one story for a cold deep-link the list has not loaded.
    async function fetchOne(projectSlug, storySlug) {
        const payload = await apiGet(`/api/projects/${projectSlug}/stories/${storySlug}`);
        upsert(forSlug(projectSlug), payload.data);
        return payload.data;
    }

    async function create(projectSlug, body) {
        const payload = await apiPost(`/api/projects/${projectSlug}/stories`, body);
        upsert(forSlug(projectSlug), payload.data);
        return payload.data;
    }

    // One PATCH action for both the list's status-only change and the edit view's
    // full save (which may carry `reopen`). Throws on failure so callers render
    // the server's inline 422 (e.g. an illegal transition).
    async function update(projectSlug, storySlug, body) {
        const payload = await apiPatch(`/api/projects/${projectSlug}/stories/${storySlug}`, body);
        upsert(forSlug(projectSlug), payload.data);
        return payload.data;
    }

    // The product owner's acceptance: the story becomes done. Human-only and
    // enforced server-side; a refusal throws for the caller to show.
    async function accept(projectSlug, storySlug) {
        const payload = await apiPatch(`/api/projects/${projectSlug}/stories/${storySlug}/accept`);
        upsert(forSlug(projectSlug), payload.data);
        return payload.data;
    }

    // Delete soft-archives server-side and returns the archived story; fold it
    // back in so a cached list hides it (archived is hidden by default).
    async function remove(projectSlug, storySlug) {
        const payload = await apiDelete(`/api/projects/${projectSlug}/stories/${storySlug}`);
        if (payload?.data) {
            upsert(forSlug(projectSlug), payload.data);
        }
        return payload?.data ?? null;
    }

    // Plan the story into an open sprint (slug), or back to the backlog (null).
    // The response carries the story page's details (sprint, requests).
    async function plan(projectSlug, storySlug, sprintSlug) {
        const payload = await apiPut(`/api/projects/${projectSlug}/stories/${storySlug}/sprint`, { sprint: sprintSlug });
        upsert(forSlug(projectSlug), payload.data);
        return payload.data;
    }

    // Cast/switch the viewer's up or down vote. The server returns the full story
    // with fresh up/down counts and my_vote; fold it in so every surface (list
    // rows, detail) reflects the new tally without a reload.
    async function vote(projectSlug, storySlug, direction) {
        const payload = await apiPut(`/api/projects/${projectSlug}/stories/${storySlug}/vote`, { direction });
        upsert(forSlug(projectSlug), payload.data);
        return payload.data;
    }

    // Withdraw the viewer's vote; the returned story carries the recomputed tally.
    async function withdrawVote(projectSlug, storySlug) {
        const payload = await apiDelete(`/api/projects/${projectSlug}/stories/${storySlug}/vote`);
        upsert(forSlug(projectSlug), payload.data);
        return payload.data;
    }

    // Nudge a cached story's comment_count after the comments store adds or
    // removes one, so the list shows the new count without refetching. A no-op
    // when the story is not cached.
    function adjustCommentCount(projectSlug, storySlug, delta) {
        const bucket = forSlug(projectSlug);
        const story = findStory(projectSlug, storySlug);
        if (story) {
            upsert(bucket, { ...story, comment_count: Math.max(0, (story.comment_count ?? 0) + delta) });
        }
    }

    return { for: forSlug, load, loadPage, findStory, fetchOne, create, update, accept, remove, plan, vote, withdrawVote, adjustCommentCount };
});
