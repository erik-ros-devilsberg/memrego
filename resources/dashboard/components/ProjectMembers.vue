<script setup>
import { onMounted, ref } from 'vue';
import { apiGet, apiPost, apiPatch, apiDelete, ApiError } from '../api.js';

const props = defineProps({
    slug: { type: String, required: true },
});

// Human labels for the role strings the API stores.
const ROLE_LABELS = {
    'product-owner': 'Product owner',
    developer: 'Developer',
    stakeholder: 'Stakeholder',
};

const members = ref([]);
const canManage = ref(false);
// Roles this actor may assign — admins get all three, a product-owner gets
// developer/stakeholder, so the picker never offers product-owner to an owner.
const assignableRoles = ref([]);

const loading = ref(true);
const loadError = ref(false);
const error = ref(null);

// The invite-member form state.
const inviting = ref(false);
const newEmail = ref('');
const newName = ref('');
const newRole = ref('');

async function load() {
    loading.value = true;
    loadError.value = false;
    try {
        const payload = await apiGet(`/api/projects/${props.slug}/members`);
        members.value = Array.isArray(payload.data) ? payload.data : [];
        canManage.value = payload.meta?.can_manage ?? false;
        assignableRoles.value = payload.meta?.assignable_roles ?? [];
    } catch {
        loadError.value = true;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

function label(role) {
    return ROLE_LABELS[role] ?? role;
}

// Surface the API's inline message (e.g. the last-owner guard) or a generic fallback.
function report(e) {
    error.value = e instanceof ApiError && e.body?.errors
        ? Object.values(e.body.errors)[0]?.[0] ?? 'Could not save.'
        : 'Could not save.';
}

async function changeRole(member, role) {
    error.value = null;
    try {
        const payload = await apiPatch(`/api/projects/${props.slug}/members/${member.id}`, { role });
        members.value = members.value.map((m) => (m.id === member.id ? payload.data : m));
    } catch (e) {
        report(e);
        // Reload so the <select> snaps back to the authoritative role.
        await load();
    }
}

async function remove(member) {
    error.value = null;
    try {
        await apiDelete(`/api/projects/${props.slug}/members/${member.id}`);
        members.value = members.value.filter((m) => m.id !== member.id);
    } catch (e) {
        report(e);
    }
}

function openInvite() {
    error.value = null;
    newEmail.value = '';
    newName.value = '';
    newRole.value = assignableRoles.value[0] ?? '';
    inviting.value = true;
}

async function invite() {
    error.value = null;
    if (!newEmail.value || !newRole.value) {
        return;
    }
    try {
        const payload = await apiPost(`/api/projects/${props.slug}/members`, {
            email: newEmail.value,
            name: newName.value || null,
            role: newRole.value,
        });
        members.value = [...members.value, payload.data].sort((a, b) => a.name.localeCompare(b.name));
        inviting.value = false;
    } catch (e) {
        report(e);
    }
}
</script>

<template>
    <div class="project-members">
        <p v-if="loading" class="project-members__status">Loading members…</p>
        <p v-else-if="loadError" class="project-members__status project-members__status--error">
            Could not load members.
        </p>

        <template v-else>
            <p v-if="error" class="field__error">{{ error }}</p>

            <ul class="rows">
                <li v-for="m in members" :key="m.id" class="row">
                    <div class="row__main">
                        <span class="row__title">{{ m.name }}</span>
                        <span class="row__meta">{{ m.email }}</span>
                    </div>

                    <div class="project-members__controls">
                        <!-- Editable role for a member the actor may manage; plain
                             text otherwise (read-only for developers/stakeholders,
                             and for another product-owner a manager can't touch). -->
                        <select
                            v-if="m.can?.update"
                            class="field__select field__select--compact"
                            :aria-label="`Role for ${m.name}`"
                            :value="m.role"
                            @change="changeRole(m, $event.target.value)"
                        >
                            <option v-for="role in assignableRoles" :key="role" :value="role">
                                {{ label(role) }}
                            </option>
                        </select>
                        <span v-else class="row__status">{{ label(m.role) }}</span>

                        <button
                            v-if="m.can?.remove"
                            type="button"
                            class="btn btn--danger"
                            @click="remove(m)"
                        >Remove</button>
                    </div>
                </li>
            </ul>

            <!-- Invite control, managers only. When open it is a clearly bounded
                 panel: a distinct bordered surface so it reads as its own area,
                 and clicks inside it never bubble out to dismiss anything. -->
            <div v-if="canManage" class="project-members__add">
                <button v-if="!inviting" type="button" class="btn" @click="openInvite">Invite member</button>

                <form
                    v-else
                    class="card project-members__invite"
                    @submit.prevent="invite"
                    @click.stop
                >
                    <p class="project-members__invite-heading">Invite member</p>
                    <p class="project-members__invite-hint">
                        Enter an email. If they have no account yet, one is created and they
                        set a password via “Forgot password”.
                    </p>

                    <label class="field">
                        <span class="field__label">Email</span>
                        <input
                            class="field__input"
                            type="email"
                            name="email"
                            aria-label="Email to invite"
                            v-model="newEmail"
                            required
                        >
                    </label>

                    <label class="field">
                        <span class="field__label">Name (optional)</span>
                        <input class="field__input" name="name" aria-label="Name" v-model="newName">
                    </label>

                    <label class="field">
                        <span class="field__label">Role</span>
                        <select class="field__select" aria-label="Role to assign" v-model="newRole" required>
                            <option v-for="role in assignableRoles" :key="role" :value="role">
                                {{ label(role) }}
                            </option>
                        </select>
                    </label>

                    <div class="form__actions">
                        <button type="button" class="btn" @click="inviting = false">Cancel</button>
                        <button type="submit" class="btn btn--primary">Send invite</button>
                    </div>
                </form>
            </div>
        </template>
    </div>
</template>
