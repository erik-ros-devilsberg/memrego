// The sprints store — a per-project source of truth shared by the sprint list
// (`SprintList`) and the review/approve view (`SprintDetail`). Before this, each
// fetched/mutated sprints on its own, so an approve/cancel/edit in the detail
// view did not reflect in the list without a reload.
//
// Follows the store pattern, keyed by project slug. One wrinkle sets sprints
// apart from the other entities: the index and show endpoints return DIFFERENT
// shapes. The list carries `stories_count` + `shaped_by_name` (but not the
// `stories` relation); the detail loads `stories` (but not those two flat
// fields). So `upsert` MERGES by id — a detail response folded into a list item
// keeps the list-only fields, and vice versa. The detail view always fetches
// (it needs `stories`, which the list summary lacks), but its result and every
// write land in the store so the list stays in sync.
//
// The approve and close gates stay server-side: these actions just call the API, which
// enforces the human-only approval policy — the store grants no client-side reach.
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiGet, apiPatch, apiPost } from '../../../shared/api.js';

export const useSprintsStore = defineStore('sprints', () => {
    const bySlug = ref({});
    const inflight = {};

    function forSlug(projectSlug) {
        if (!bySlug.value[projectSlug]) {
            bySlug.value[projectSlug] = { sprints: [], canCreate: false, loading: false, error: false, loaded: false };
        }
        return bySlug.value[projectSlug];
    }

    // `silent` is the live refresh (polling.js): it always refetches, never
    // flags loading, and a failure keeps the list as it was.
    async function load(projectSlug, { force = false, silent = false } = {}) {
        const bucket = forSlug(projectSlug);
        if (!force && !silent && bucket.loaded) {
            return;
        }
        if (inflight[projectSlug]) {
            return inflight[projectSlug];
        }
        if (!silent) {
            bucket.loading = true;
            bucket.error = false;
        }
        inflight[projectSlug] = (async () => {
            try {
                const payload = await apiGet(`/api/projects/${projectSlug}/sprints`);
                bucket.sprints = Array.isArray(payload.data) ? payload.data : [];
                bucket.canCreate = payload.meta?.can_create === true;
                bucket.loaded = true;
                bucket.error = false;
            } catch {
                if (!silent) {
                    bucket.error = true;
                }
            } finally {
                if (!silent) {
                    bucket.loading = false;
                }
                delete inflight[projectSlug];
            }
        })();
        return inflight[projectSlug];
    }

    // Merge a sprint by id, keeping fields the other endpoint omits. Returns the
    // merged sprint so the detail view hydrates from the complete shape.
    function upsert(bucket, sprint) {
        const i = bucket.sprints.findIndex((s) => s.id === sprint.id);
        const merged = i === -1 ? sprint : { ...bucket.sprints[i], ...sprint };
        bucket.sprints = i === -1
            ? [...bucket.sprints, merged]
            : bucket.sprints.map((s) => (s.id === sprint.id ? merged : s));
        return merged;
    }

    // The detail view fetches every time — the list summary has no `stories`.
    async function fetchOne(projectSlug, sprintSlug) {
        const payload = await apiGet(`/api/projects/${projectSlug}/sprints/${sprintSlug}`);
        return upsert(forSlug(projectSlug), payload.data);
    }

    // Propose a sprint; it joins a loaded list.
    async function create(projectSlug, body) {
        const payload = await apiPost(`/api/projects/${projectSlug}/sprints`, body);
        return upsert(forSlug(projectSlug), payload.data);
    }

    async function update(projectSlug, sprintSlug, body) {
        const payload = await apiPatch(`/api/projects/${projectSlug}/sprints/${sprintSlug}`, body);
        return upsert(forSlug(projectSlug), payload.data);
    }

    // Approve / cancel / close hit dedicated endpoints and return the fresh sprint, whose
    // new status folds into the list so it moves to the right group. Close takes no
    // body and returns the full show shape (stories with their outcome).
    async function transition(projectSlug, sprintSlug, action, body) {
        const payload = await apiPatch(`/api/projects/${projectSlug}/sprints/${sprintSlug}/${action}`, body);
        return upsert(forSlug(projectSlug), payload.data);
    }

    return { for: forSlug, load, fetchOne, create, update, transition };
});
