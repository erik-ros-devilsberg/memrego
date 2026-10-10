<script setup>
import { onMounted, ref } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useMembersStore } from '../stores/members.js';
import { roleLabel } from '../../../shared/roles.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';

const props = defineProps({
    slug: { type: String, required: true },
});

// The roster + its manage/assignable-role meta come from the shared store. The
// slug is fixed for the component's life, so one reactive bucket drives the view.
const membersStore = useMembersStore();
const bucket = membersStore.for(props.slug);

// Inline save error for the invite/remove writes (form-local UX state).
const error = ref(null);

// The invite-member form state.
const inviting = ref(false);
const newEmail = ref('');
const newName = ref('');
const newRole = ref('');

onMounted(() => membersStore.load(props.slug));

function label(role) {
    return roleLabel(role);
}

// Surface the API's inline message (e.g. the last-owner guard) or a generic fallback.
function report(e) {
    error.value = e instanceof ApiError && e.body?.errors
        ? Object.values(e.body.errors)[0]?.[0] ?? 'Could not save.'
        : 'Could not save.';
}

// The member awaiting a removal confirmation, or null when the dialog is closed.
const pendingRemove = ref(null);

async function remove() {
    const member = pendingRemove.value;
    pendingRemove.value = null;
    if (!member) {
        return;
    }
    error.value = null;
    try {
        await membersStore.remove(props.slug, member.id);
    } catch (e) {
        report(e);
    }
}

function openInvite() {
    error.value = null;
    newEmail.value = '';
    newName.value = '';
    newRole.value = bucket.assignableRoles[0] ?? '';
    inviting.value = true;
}

async function invite() {
    error.value = null;
    if (!newEmail.value || !newRole.value) {
        return;
    }
    try {
        await membersStore.invite(props.slug, {
            email: newEmail.value,
            name: newName.value || null,
            role: newRole.value,
        });
        inviting.value = false;
    } catch (e) {
        report(e);
    }
}
</script>

<template>
    <div class="project-members">
        <p v-if="bucket.loading" class="row__meta">Loading members…</p>
        <p v-else-if="bucket.error" class="field__error">Could not load members.</p>

        <template v-else>
            <p v-if="error && !inviting" class="field__error">{{ error }}</p>

            <ul class="rows">
                <li v-for="m in bucket.members" :key="m.id" class="row">
                    <div class="row__main">
                        <span class="row__title">{{ m.name }}</span>
                        <span class="row__meta">{{ m.email }}</span>
                    </div>
                    <div class="row__end">
                        <span class="badge">{{ label(m.role) }}</span>
                        <IconButton v-if="m.can?.remove" icon="delete" label="Remove member" @click="pendingRemove = m" />
                    </div>
                </li>
            </ul>

            <div v-if="bucket.canManage" class="action-group">
                <button type="button" class="btn btn--primary" @click="openInvite">Invite member</button>
            </div>
        </template>

        <!-- Invite, managers only. The role list is what the viewer may assign. -->
        <div v-if="inviting" class="modal-overlay" @click.self="inviting = false">
            <div class="modal" role="dialog" aria-modal="true" aria-label="Invite member">
                <button type="button" class="modal__close" aria-label="Close" @click="inviting = false">&times;</button>
                <h3 class="modal__heading">Invite member</h3>
                <p class="modal__message">
                    If they have no account yet, one is created and they set a password via
                    “Forgot password”.
                </p>
                <form class="form" @submit.prevent="invite">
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
                            <option v-for="role in bucket.assignableRoles" :key="role" :value="role">
                                {{ label(role) }}
                            </option>
                        </select>
                    </label>
                    <p v-if="error" class="field__error" role="alert">{{ error }}</p>
                    <div class="form__actions">
                        <button type="button" class="btn" @click="inviting = false">Cancel</button>
                        <button type="submit" class="btn btn--primary">Send invite</button>
                    </div>
                </form>
            </div>
        </div>

        <ConfirmDialog
            v-if="pendingRemove"
            title="Remove member"
            :message="`Remove ${pendingRemove.name} from this project? They lose access to it immediately.`"
            confirm-label="Remove"
            @confirm="remove"
            @cancel="pendingRemove = null"
        />
    </div>
</template>
