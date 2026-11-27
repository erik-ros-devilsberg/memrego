// The Overview's milestone list: the dated milestones still ahead on each
// visible project's chosen roadmap, earliest first, as the API orders them
// (`GET /api/milestones`). Read only; opening the Overview reloads it.
import { defineStore } from 'pinia';
import { apiGet } from '../../../shared/api.js';

export const useUpcomingMilestonesStore = defineStore('upcomingMilestones', {
    state: () => ({
        items: [],
        loaded: false,
        error: false,
    }),

    actions: {
        async load() {
            this.error = false;
            try {
                this.items = (await apiGet('/api/milestones')).data ?? [];
                this.loaded = true;
            } catch {
                this.error = true;
            }
        },
    },
});
