// The work packages store — a sprint's work packages, the unit developers and
// agents pick up. Follows the store pattern, but keyed by project AND sprint slug,
// since work packages only exist within a sprint. The sprint page lists them and
// lets humans add, edit, claim, move and delete them; every write throws on
// failure so the caller shows the error.
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiDelete, apiGet, apiPatch, apiPost, apiPut } from '../../../shared/api.js';

export const useWorkPackagesStore = defineStore('workPackages', () => {
    const byKey = ref({});
    const inflight = {};

    const keyOf = (projectSlug, sprintSlug) => `${projectSlug}/${sprintSlug}`;
    const base = (projectSlug, sprintSlug) => `/api/projects/${projectSlug}/sprints/${sprintSlug}/work-packages`;

    function forSprint(projectSlug, sprintSlug) {
        const key = keyOf(projectSlug, sprintSlug);
        if (!byKey.value[key]) {
            byKey.value[key] = { items: [], canCreate: false, loading: false, error: false, loaded: false };
        }
        return byKey.value[key];
    }

    // `silent` is the live refresh (polling.js): it always refetches, never
    // flags loading, and a failure keeps the items as they were.
    async function load(projectSlug, sprintSlug, { force = false, silent = false } = {}) {
        const key = keyOf(projectSlug, sprintSlug);
        const bucket = forSprint(projectSlug, sprintSlug);
        if (!force && !silent && bucket.loaded) {
            return;
        }
        if (inflight[key]) {
            return inflight[key];
        }
        if (!silent) {
            bucket.loading = true;
            bucket.error = false;
        }
        inflight[key] = (async () => {
            try {
                const payload = await apiGet(base(projectSlug, sprintSlug));
                bucket.items = Array.isArray(payload.data) ? payload.data : [];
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
                delete inflight[key];
            }
        })();
        return inflight[key];
    }

    function replace(projectSlug, sprintSlug, workPackage) {
        const bucket = forSprint(projectSlug, sprintSlug);
        bucket.items = bucket.items.map((w) => (w.id === workPackage.id ? workPackage : w));
        return workPackage;
    }

    // POST a new one (`text`, and `story`: a sprint story slug, or null).
    async function create(projectSlug, sprintSlug, body) {
        const payload = await apiPost(base(projectSlug, sprintSlug), body);
        const bucket = forSprint(projectSlug, sprintSlug);
        bucket.items = [...bucket.items, payload.data];
        return payload.data;
    }

    // PATCH text, status or the story link (`story`: a sprint story slug, or null).
    async function update(projectSlug, sprintSlug, id, body) {
        const payload = await apiPatch(`${base(projectSlug, sprintSlug)}/${id}`, body);
        return replace(projectSlug, sprintSlug, payload.data);
    }

    // PUT the assignee: a user id to claim or hand over, null to release.
    async function assign(projectSlug, sprintSlug, id, userId) {
        const payload = await apiPut(`${base(projectSlug, sprintSlug)}/${id}/assignee`, { user_id: userId });
        return replace(projectSlug, sprintSlug, payload.data);
    }

    async function remove(projectSlug, sprintSlug, id) {
        await apiDelete(`${base(projectSlug, sprintSlug)}/${id}`);
        const bucket = forSprint(projectSlug, sprintSlug);
        bucket.items = bucket.items.filter((w) => w.id !== id);
    }

    return { for: forSprint, load, create, update, assign, remove };
});
