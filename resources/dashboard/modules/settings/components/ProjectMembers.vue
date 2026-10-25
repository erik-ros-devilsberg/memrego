<script setup>
import { onMounted, reactive } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useMembersStore } from '../stores/members.js';
import { roleLabel } from '../../../shared/roles.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import IconButton from '../../../shared/components/IconButton.vue';

const props = defineProps({
    slug: { type: String, required: true },
});

// The roster and its manage / assignable-role meta are the members store's;
// the component reads them and keeps only its own state: the inline error,
// the invite form and the member awaiting removal.
const members = useMembersStore();

const state = reactive({ error: null, inviting: false, email: '', name: '', role: '', pendingRemove: null });

onMounted(() => members.load(props.slug));

function label(role) {
    return roleLabel(role);
}

// Surface the API's inline message (e.g. the last-owner guard) or a generic fallback.
function report(e) {
    state.error = e instanceof ApiError && e.body?.errors
        ? Object.values(e.body.errors)[0]?.[0] ?? 'Could not save.'
        : 'Could not save.';
}

async function remove() {
    const member = state.pendingRemove;
    state.pendingRemove = null;
    if (!member) {
        return;
    }
    state.error = null;
    try {
        await members.destroy(member.id);
    } catch (e) {
        report(e);
    }
}

function openInvite() {
    state.error = null;
    state.email = '';
    state.name = '';
    state.role = members.assignableRoles[0] ?? '';
    state.inviting = true;
}

async function invite() {
    state.error = null;
    if (!state.email || !state.role) {
        return;
    }
    try {
        await members.invite({ email: state.email, name: state.name || null, role: state.role });
        state.inviting = false;
    } catch (e) {
        report(e);
    }
}
</script>

<template>
    <div class="project-members">
        <p v-if="members.loading" class="row__meta">Loading members…</p>
        <p v-else-if="members.error" class="field__error">Could not load members.</p>

        <template v-else>
            <p v-if="state.error && !state.inviting" class="field__error">{{ state.error }}</p>

            <ul class="rows">
                <li v-for="m in members.items" :key="m.id" class="row">
                    <div class="row__main">
                        <span class="row__title">{{ m.name }}</span>
                        <span class="row__meta">{{ m.email }}</span>
                    </div>
                    <div class="row__end">
                        <span class="badge">{{ label(m.role) }}</span>
                        <IconButton v-if="m.can?.remove" icon="delete" label="Remove member" @click="state.pendingRemove = m" />
                    </div>
                </li>
            </ul>

            <div v-if="members.canManage" class="action-group">
                <button type="button" class="btn btn--primary" @click="openInvite">Invite member</button>
            </div>
        </template>

        <!-- Invite, managers only. The role list is what the viewer may assign. -->
        <div v-if="state.inviting" class="modal-overlay" @click.self="state.inviting = false">
            <div class="modal" role="dialog" aria-modal="true" aria-label="Invite member">
                <button type="button" class="modal__close" aria-label="Close" @click="state.inviting = false">&times;</button>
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
                            v-model="state.email"
                            required
                        >
                    </label>
                    <label class="field">
                        <span class="field__label">Name (optional)</span>
                        <input class="field__input" name="name" aria-label="Name" v-model="state.name">
                    </label>
                    <label class="field">
                        <span class="field__label">Role</span>
                        <select class="field__select" aria-label="Role to assign" v-model="state.role" required>
                            <option v-for="role in members.assignableRoles" :key="role" :value="role">
                                {{ label(role) }}
                            </option>
                        </select>
                    </label>
                    <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
                    <div class="form__actions">
                        <button type="button" class="btn" @click="state.inviting = false">Cancel</button>
                        <button type="submit" class="btn btn--primary">Send invite</button>
                    </div>
                </form>
            </div>
        </div>

        <ConfirmDialog
            v-if="state.pendingRemove"
            title="Remove member"
            :message="`Remove ${state.pendingRemove.name} from this project? They lose access to it immediately.`"
            confirm-label="Remove"
            @confirm="remove"
            @cancel="state.pendingRemove = null"
        />
    </div>
</template>
