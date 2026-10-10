// The agent-tokens store — a per-project source of truth for a project's Sanctum
// tokens. Before this, ProjectTokens fetched the list into its own ref and
// create/revoke patched that local copy.
//
// Follows the projects/submissions/stories/members store pattern, keyed by
// project slug: each project gets a bucket of { tokens, loading, error, loaded,
// canCreate }. api.js stays the transport; the resource's `can`/`meta` are kept.
//
// One-time secret: the plaintext token is returned only once, on create. The
// store NEVER keeps it — it stores metadata only and hands the plaintext back to
// the caller for a single reveal, so a reload can never resurrect it.
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiGet, apiPost, apiPatch, apiDelete } from '../../../shared/api.js';

export const useTokensStore = defineStore('tokens', () => {
    const bySlug = ref({});
    const inflight = {};

    function forSlug(slug) {
        if (!bySlug.value[slug]) {
            bySlug.value[slug] = { tokens: [], loading: false, error: false, loaded: false, canCreate: false };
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
                const payload = await apiGet(`/api/projects/${slug}/tokens`);
                bucket.tokens = Array.isArray(payload.data) ? payload.data : [];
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

    // Create returns { token, plainText }. Only the metadata `token` is stored
    // (appended, keeping its create order); the plaintext is handed back for a
    // one-time reveal and never lands in store state.
    async function create(slug, body) {
        const payload = await apiPost(`/api/projects/${slug}/tokens`, body);
        const { plain_text_token, ...token } = payload.data;
        const bucket = forSlug(slug);
        bucket.tokens = [...bucket.tokens, token];
        return { token, plainText: plain_text_token };
    }

    // The owner's settings on their token (`human_sends_to_review`).
    async function update(slug, tokenId, body) {
        const payload = await apiPatch(`/api/projects/${slug}/tokens/${tokenId}`, body);
        const bucket = forSlug(slug);
        bucket.tokens = bucket.tokens.map((t) => (t.id === tokenId ? payload.data : t));
        return payload.data;
    }

    async function revoke(slug, tokenId) {
        await apiDelete(`/api/projects/${slug}/tokens/${tokenId}`);
        const bucket = forSlug(slug);
        bucket.tokens = bucket.tokens.filter((t) => t.id !== tokenId);
    }

    return { for: forSlug, load, create, update, revoke };
});
