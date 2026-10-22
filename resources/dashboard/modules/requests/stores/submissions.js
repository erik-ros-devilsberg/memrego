// The submissions store — a per-project source of truth for a project's feature
// requests / bug reports. Before this, SubmissionList fetched the list into its
// own ref and SubmissionForm posted/patched directly, so a create or edit only
// touched whichever list held the callback.
//
// Follows the projects-store pattern (stores/projects.js), keyed by project
// slug: each project gets its own bucket of { items, loading, error, loaded,
// canCreate, paging } so switching projects never cross-contaminates lists. api.js stays
// the transport; the resource's `can`/`meta` are preserved as-is.
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiGet, apiPost, apiPatch, apiPut, apiDelete } from '../../../shared/api.js';

export const useSubmissionsStore = defineStore('submissions', () => {
    // Per-project buckets keyed by slug. A ref of a plain object is deeply
    // reactive, so mutating a bucket's fields updates every consumer.
    const bySlug = ref({});

    // In-flight load promise per slug, so concurrent callers share one request.
    const inflight = {};

    // The reactive bucket for a slug, created on first access.
    function forSlug(slug) {
        if (!bySlug.value[slug]) {
            bySlug.value[slug] = {
                items: [], loading: false, error: false, loaded: false, canCreate: false, canDelete: false, paging: null, query: '', requested: '',
            };
        }
        return bySlug.value[slug];
    }

    // `filters` ({ status, type, q, page, per_page }) become the index query
    // string, empty values dropped. Sending `page` makes the API page the list;
    // its paging meta lands in `bucket.paging` (null for an unpaged load). A bucket holds one query's result: loading with other filters
    // (or none, as the project board does) refetches. In-flight loads are shared
    // per slug + query, and only the most recently requested query may write the
    // bucket, so a slow older response never overwrites a newer filter.
    // `silent` is the live refresh (live.js): it always refetches, never
    // flags loading, and a failure keeps the items as they were.
    async function load(slug, { force = false, silent = false, filters = {} } = {}) {
        const bucket = forSlug(slug);
        const query = new URLSearchParams(
            Object.entries(filters).filter(([, value]) => value),
        ).toString();
        if (!force && !silent && bucket.loaded && bucket.query === query) {
            return;
        }
        const key = `${slug}?${query}`;
        bucket.requested = query;
        if (inflight[key]) {
            return inflight[key];
        }
        if (!silent) {
            bucket.loading = true;
            bucket.error = false;
        }
        inflight[key] = (async () => {
            try {
                const payload = await apiGet(`/api/projects/${slug}/submissions${query ? `?${query}` : ''}`);
                if (bucket.requested !== query) {
                    return; // superseded by a newer filter
                }
                bucket.items = Array.isArray(payload.data) ? payload.data : [];
                bucket.query = query;
                bucket.canCreate = payload.meta?.can_create ?? false;
                bucket.canDelete = payload.meta?.can_delete === true;
                bucket.paging = payload.meta?.total === undefined ? null : {
                    currentPage: payload.meta.current_page,
                    lastPage: payload.meta.last_page,
                    perPage: payload.meta.per_page,
                    total: payload.meta.total,
                };
                bucket.loaded = true;
                bucket.error = false;
            } catch {
                if (!silent && bucket.requested === query) {
                    bucket.error = true;
                }
            } finally {
                if (!silent && bucket.requested === query) {
                    bucket.loading = false;
                }
                delete inflight[key];
            }
        })();
        return inflight[key];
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

    // One request by id (a deep link may name one that is not on the current
    // page); a copy already in the list is refreshed with it.
    async function fetchOne(slug, id) {
        return replace(slug, (await apiGet(`/api/projects/${slug}/submissions/${id}`)).data);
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

    // The reason is optional; the requester sees it.
    async function decline(slug, id, reason = '') {
        return replace(slug, (await apiPost(`${base(slug, id)}/decline`, reason ? { reason } : undefined)).data);
    }

    async function reopen(slug, id) {
        return replace(slug, (await apiPost(`${base(slug, id)}/reopen`)).data);
    }

    // Images: an upload returns the request with its images; a removal is
    // dropped from the row here.
    async function addImage(slug, id, file) {
        const form = new FormData();
        form.append('image', file);
        return replace(slug, (await apiPost(`${base(slug, id)}/images`, form)).data);
    }

    async function removeImage(slug, id, imageId) {
        await apiDelete(`${base(slug, id)}/images/${imageId}`);
        const bucket = forSlug(slug);
        bucket.items = bucket.items.map((s) => (s.id === id ? { ...s, images: (s.images ?? []).filter((i) => i.id !== imageId) } : s));
    }

    // Delete several requests in one call (a product owner clearing a batch).
    async function removeMany(slug, ids) {
        await apiPost(`/api/projects/${slug}/submissions/delete`, { ids });
        const bucket = forSlug(slug);
        bucket.items = bucket.items.filter((s) => !ids.includes(s.id));
    }

    return { for: forSlug, load, fetchOne, create, update, attachStory, detachStory, decline, reopen, addImage, removeImage, removeMany };
});
