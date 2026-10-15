// The dashboard's numbers per project (`/summary`), counted by the API. Loaded
// once when the project is selected (ProjectDetail) and kept, so the dashboard
// shows at once each time it is opened; `force` refetches.
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiGet } from '../../../shared/api.js';

export const useSummaryStore = defineStore('summary', () => {
    const bySlug = ref({});
    const inflight = {};

    function forSlug(projectSlug) {
        if (!bySlug.value[projectSlug]) {
            bySlug.value[projectSlug] = { data: null, loading: false, error: false, loaded: false };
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
                bucket.data = (await apiGet(`/api/projects/${projectSlug}/summary`)).data;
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

    return { for: forSlug, load };
});
