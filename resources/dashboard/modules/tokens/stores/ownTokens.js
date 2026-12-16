// The signed-in person's own agent tokens (metadata only), each held once, by
// id, with the projects it is on and its review setting on each. The account
// page reads it, and a project's Agent tokens tab to link one of them.
//
// Nothing is pushed for tokens, and the project tab changes them too, so every
// visit loads again; a write here has the tab's store load again in turn.
import { defineStore } from 'pinia';
import { apiGet, apiPost, apiPut, apiPatch, apiDelete, apiPath } from '../../../shared/api.js';
import { useTokensStore } from '../../settings/stores/tokens.js';

export const useOwnTokensStore = defineStore('ownTokens', {
    state: () => ({
        byId: {},
        error: false,
        loaded: false,
    }),

    getters: {
        items: (state) => Object.values(state.byId).sort((a, b) => a.id - b.id),

        find: (state) => (id) => state.byId[id] ?? null,
    },

    actions: {
        async load() {
            this.error = false;
            try {
                const { data } = await apiGet('/api/tokens');
                this.byId = Object.fromEntries((data ?? []).map((token) => [token.id, token]));
                this.loaded = true;
            } catch {
                this.error = true;
            }
        },

        // Returns { token, plainText }: the metadata is held, the plaintext handed
        // back for its one reveal and never kept.
        async create(body) {
            const { data } = await apiPost('/api/tokens', body);
            const { plain_text_token: plainText, ...token } = data;
            this.byId[token.id] = token;
            useTokensStore().$reset();
            return { token, plainText };
        },

        async rename(id, name) {
            const { data } = await apiPatch(apiPath`/api/tokens/${id}`, { name });
            this.byId[id] = data;
            useTokensStore().$reset();
        },

        // Revoke the token as a whole, on every project.
        async revoke(id) {
            await apiDelete(apiPath`/api/tokens/${id}`);
            delete this.byId[id];
            useTokensStore().$reset();
        },

        async link(id, { slug, name }) {
            const { data } = await apiPut(apiPath`/api/projects/${slug}/tokens/${id}`, null);
            this.setProject(id, slug, { slug, name, human_sends_to_review: data.human_sends_to_review });
        },

        async unlink(id, slug) {
            await apiDelete(apiPath`/api/projects/${slug}/tokens/${id}`);
            this.setProject(id, slug, null);
        },

        async setHumanSendsToReview(id, slug, on) {
            const { data } = await apiPatch(apiPath`/api/projects/${slug}/tokens/${id}`, { human_sends_to_review: on });
            const held = this.find(id)?.projects.find((p) => p.slug === slug);
            this.setProject(id, slug, { ...held, human_sends_to_review: data.human_sends_to_review });
        },

        // Put a project on the held token, or take it off (null), in name order.
        setProject(id, slug, project) {
            const token = this.byId[id];
            token.projects = [...token.projects.filter((p) => p.slug !== slug), ...(project ? [project] : [])]
                .sort((a, b) => a.name.localeCompare(b.name));
            useTokensStore().$reset();
        },
    },
});
