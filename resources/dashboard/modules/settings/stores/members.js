// The members store — a per-project source of truth for the `project_user`
// roster (each user plus their per-project role). Before this, ProjectMembers
// fetched the roster into its own ref and invite/remove patched that local copy.
//
// Follows the projects/submissions/stories store pattern, keyed by project slug:
// each project gets a bucket of { members, loading, error, loaded, canManage,
// assignableRoles }. The `can_manage`/`assignable_roles` meta drives the
// editable-vs-read-only view and the role picker, so it lives here too. api.js
// stays the transport; the resource's `can`/`meta` are preserved.
//
// A "member" is the pivot (user + role), not the global user account. There is
// no role-update action: the roster shows the role read-only — the API supports
// changing it, but no UI exposes that, so YAGNI keeps it out of the store.
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiGet, apiPost, apiDelete } from '../../../shared/api.js';

export const useMembersStore = defineStore('members', () => {
    const bySlug = ref({});
    const inflight = {};

    function forSlug(slug) {
        if (!bySlug.value[slug]) {
            bySlug.value[slug] = { members: [], loading: false, error: false, loaded: false, canManage: false, assignableRoles: [] };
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
                const payload = await apiGet(`/api/projects/${slug}/members`);
                bucket.members = Array.isArray(payload.data) ? payload.data : [];
                bucket.canManage = payload.meta?.can_manage ?? false;
                bucket.assignableRoles = payload.meta?.assignable_roles ?? [];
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

    // Invite (find-or-create + attach); the new member joins the roster, name-sorted.
    // Throws on failure (e.g. already-a-member) so the caller shows the inline message.
    async function invite(slug, body) {
        const payload = await apiPost(`/api/projects/${slug}/members`, body);
        const bucket = forSlug(slug);
        bucket.members = [...bucket.members, payload.data].sort((a, b) => a.name.localeCompare(b.name));
        return payload.data;
    }

    // Remove a member. Throws on the last-product-owner 422 so it surfaces inline.
    async function remove(slug, memberId) {
        await apiDelete(`/api/projects/${slug}/members/${memberId}`);
        const bucket = forSlug(slug);
        bucket.members = bucket.members.filter((m) => m.id !== memberId);
    }

    return { for: forSlug, load, invite, remove };
});
