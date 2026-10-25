// The projects store — the single source of truth for the project list the SPA
// shows. Before this store, the sidebar (App.vue) and the Overview grid each
// fetched /api/projects independently, so a created project appeared in one but
// not the other until a full reload. Every consumer now reads from here.
//
// This is the reference implementation for the store pattern the per-entity
// stores (submissions, stories, sprints, members, tokens) copy:
//   - setup-style store; state + loading/error; api.js stays the transport.
//   - `load` is cached (no refetch once loaded) and de-dupes concurrent calls,
//     so App and Overview mounting together still make one request.
//   - create/update mutate store state (via upsert) so all consumers react.
//   - the resource's `can`/`meta` are kept as-is, never re-derived here.
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiGet, apiPost, apiPatch, apiPut } from '../../../shared/api.js';

export const useProjectsStore = defineStore('projects', () => {
    const projects = ref([]);
    const loading = ref(false);
    const error = ref(false);
    const loaded = ref(false);

    // The in-flight load promise, so two consumers mounting at once share one
    // request instead of racing two.
    let inflight = null;

    async function load({ force = false } = {}) {
        if (!force && loaded.value) {
            return;
        }
        if (inflight) {
            return inflight;
        }
        loading.value = true;
        error.value = false;
        inflight = (async () => {
            try {
                const payload = await apiGet('/api/projects');
                projects.value = sortByName(payload.data ?? []);
                loaded.value = true;
            } catch {
                error.value = true;
            } finally {
                loading.value = false;
                inflight = null;
            }
        })();
        return inflight;
    }

    // Insert or replace a project by id, keeping the list name-sorted.
    function upsert(project) {
        const rest = projects.value.filter((p) => p.id !== project.id);
        projects.value = sortByName([...rest, project]);
    }

    function find(slug) {
        return projects.value.find((p) => p.slug === slug) ?? null;
    }

    // Fetch one project by slug and fold it into the list. Used for deep links
    // where the list has not been loaded yet.
    async function fetchOne(slug) {
        const payload = await apiGet(`/api/projects/${slug}`);
        upsert(payload.data);
        return payload.data;
    }

    async function create(body) {
        const payload = await apiPost('/api/projects', body);
        upsert(payload.data);
        return payload.data;
    }

    async function update(slug, body) {
        const payload = await apiPatch(`/api/projects/${slug}`, body);
        upsert(payload.data);
        return payload.data;
    }

    // Replace the project's Definition of Done (product owner); the project comes back.
    async function saveDefinitionOfDone(slug, items) {
        const payload = await apiPut(`/api/projects/${slug}/definition-of-done`, { items });
        upsert(payload.data);
        return payload.data;
    }

    async function saveModuleTags(slug, items) {
        const payload = await apiPut(`/api/projects/${slug}/module-tags`, { items });
        upsert(payload.data);
        return payload.data;
    }

    return { projects, loading, error, loaded, load, upsert, find, fetchOne, create, update, saveDefinitionOfDone, saveModuleTags };
});

function sortByName(list) {
    return [...list].sort((a, b) => a.name.localeCompare(b.name));
}
