// The work packages store — a sprint's work packages, the unit developers and
// agents pick up. Follows the store pattern, but keyed by project AND sprint slug,
// since work packages only exist within a sprint. The sprint page lists them and
// edits the story link; claiming and status moves happen through the agent API
// (and the sprint board to come), so only `update` is here.
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiGet, apiPatch } from '../api.js';

export const useWorkPackagesStore = defineStore('workPackages', () => {
    const byKey = ref({});
    const inflight = {};

    const keyOf = (projectSlug, sprintSlug) => `${projectSlug}/${sprintSlug}`;
    const base = (projectSlug, sprintSlug) => `/api/projects/${projectSlug}/sprints/${sprintSlug}/work-packages`;

    function forSprint(projectSlug, sprintSlug) {
        const key = keyOf(projectSlug, sprintSlug);
        if (!byKey.value[key]) {
            byKey.value[key] = { items: [], loading: false, error: false, loaded: false };
        }
        return byKey.value[key];
    }

    async function load(projectSlug, sprintSlug, { force = false } = {}) {
        const key = keyOf(projectSlug, sprintSlug);
        const bucket = forSprint(projectSlug, sprintSlug);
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
                const payload = await apiGet(base(projectSlug, sprintSlug));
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

    // PATCH text, status or the story link (`story`: a sprint story slug, or null).
    // Throws on failure so the caller shows the error.
    async function update(projectSlug, sprintSlug, id, body) {
        const payload = await apiPatch(`${base(projectSlug, sprintSlug)}/${id}`, body);
        const bucket = forSprint(projectSlug, sprintSlug);
        bucket.items = bucket.items.map((w) => (w.id === id ? payload.data : w));
        return payload.data;
    }

    return { for: forSprint, load, update };
});
