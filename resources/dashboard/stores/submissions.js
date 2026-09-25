// The submissions store — a per-project source of truth for a project's feature
// requests / bug reports. Before this, SubmissionList fetched the list into its
// own ref and SubmissionForm posted/patched directly, so a create or edit only
// touched whichever list held the callback.
//
// Follows the projects-store pattern (stores/projects.js), keyed by project
// slug: each project gets its own bucket of { items, loading, error, loaded,
// canCreate } so switching projects never cross-contaminates lists. api.js stays
// the transport; the resource's `can`/`meta` are preserved as-is.
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiGet, apiPost, apiPatch, apiPut, apiDelete } from '../api.js';

export const useSubmissionsStore = defineStore('submissions', () => {
    // Per-project buckets keyed by slug. A ref of a plain object is deeply
    // reactive, so mutating a bucket's fields updates every consumer.
    const bySlug = ref({});

    // In-flight load promise per slug, so concurrent callers share one request.
    const inflight = {};

    // The reactive bucket for a slug, created on first access.
    function forSlug(slug) {
        if (!bySlug.value[slug]) {
            bySlug.value[slug] = { items: [], loading: false, error: false, loaded: false, canCreate: false };
        }
        return bySlug.value[slug];
    }

    async function load(slug, { force = false } = {}) {
        const bucket = forSlug(slug);
        if (!force && bucket.loaded) {
            return;
        }
        if (inflight[slug]) {
            return inflight[slug];
        }
        bucket.loading = true;
        bucket.error = false;
        inflight[slug] = (async () => {
            try {
                const payload = await apiGet(`/api/projects/${slug}/submissions`);
                bucket.items = Array.isArray(payload.data) ? payload.data : [];
                bucket.canCreate = payload.meta?.can_create ?? false;
                bucket.loaded = true;
            } catch {
                bucket.error = true;
            } finally {
                bucket.loading = false;
                delete inflight[slug];
            }
        })();
        return inflight[slug];
    }

    async function create(slug, body) {
        const payload = await apiPost(`/api/projects/${slug}/submissions`, body);
        // A brand-new request is prepended so it is seen first.
        const bucket = forSlug(slug);
        bucket.items = [payload.data, ...bucket.items];
        return payload.data;
    }

    // Replace a row in place with the server's version of it.
    function replace(slug, submission) {
        const bucket = forSlug(slug);
        bucket.items = bucket.items.map((s) => (s.id === submission.id ? submission : s));
        return submission;
    }

    async function update(slug, id, body) {
        return replace(slug, (await apiPatch(`/api/projects/${slug}/submissions/${id}`, body)).data);
    }

    // Triage: the status follows the covering story, so each action returns the
    // row with its new status.
    const base = (slug, id) => `/api/projects/${slug}/submissions/${id}`;

    async function attachStory(slug, id, storyId) {
        return replace(slug, (await apiPut(`${base(slug, id)}/story`, { user_story_id: storyId })).data);
    }

    async function detachStory(slug, id) {
        return replace(slug, (await apiDelete(`${base(slug, id)}/story`)).data);
    }

    async function decline(slug, id) {
        return replace(slug, (await apiPost(`${base(slug, id)}/decline`)).data);
    }

    async function reopen(slug, id) {
        return replace(slug, (await apiPost(`${base(slug, id)}/reopen`)).data);
    }

    return { for: forSlug, load, create, update, attachStory, detachStory, decline, reopen };
});
