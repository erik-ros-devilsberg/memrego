// The work package comments store: the comments of the work package open in
// its dialog, oldest first, as a conversation reads. Opening another work
// package replaces them. A write returns the work package too (its comment
// count moved), which goes to the work packages store through its `apply`.
import { defineStore } from 'pinia';
import { apiDelete, apiGet, apiPost, apiPath, under } from '../../../shared/api.js';
import { useWorkPackagesStore } from './workPackages.js';

export const useWorkPackageCommentsStore = defineStore('workPackageComments', {
    state: () => ({
        url: null, // the open work package's comments endpoint
        byId: {},
        loading: false,
        error: false,
        loaded: false,
    }),

    getters: {
        items: (state) => Object.values(state.byId).sort((a, b) => a.id - b.id),
    },

    actions: {
        // Load a work package's comments. Another work package replaces them;
        // the same one loads again (the dialog opens fresh each time).
        async load(project, sprintSlug, id) {
            this.$reset();
            const url = apiPath`/api/projects/${project}/sprints/${sprintSlug}/work-packages/${id}/comments`;
            this.url = url;
            this.loading = true;
            try {
                const payload = await apiGet(url);
                if (url !== this.url) return; // another work package was opened meanwhile
                this.byId = Object.fromEntries((payload.data ?? []).map((c) => [c.id, c]));
                this.loaded = true;
            } catch {
                if (url === this.url) this.error = true;
            } finally {
                if (url === this.url) this.loading = false;
            }
        },

        // Apply a write's answer: the work package row, and the comment (unless
        // it was deleted) while its work package is still open.
        applyResponse(url, payload, removedId = null) {
            if (payload?.work_package) useWorkPackagesStore().apply(payload.work_package);
            if (url !== this.url) return payload?.data;
            if (removedId !== null) delete this.byId[removedId];
            else this.byId[payload.data.id] = payload.data;
            return payload?.data;
        },

        // Throws on failure (a 422 for an over-long body) so the dialog shows it.
        async add(body) {
            const url = this.url;
            return this.applyResponse(url, await apiPost(url, { body }));
        },

        async remove(id) {
            const url = this.url;
            this.applyResponse(url, await apiDelete(under(url)`/${id}`), id);
        },
    },
});
