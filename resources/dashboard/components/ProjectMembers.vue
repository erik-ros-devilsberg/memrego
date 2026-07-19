<script setup>
import { onMounted, ref } from 'vue';
import { ApiError } from '../api.js';
import { useMembersStore } from '../stores/members.js';
import ConfirmDialog from './ConfirmDialog.vue';

const props = defineProps({
    slug: { type: String, required: true },
});

// Human labels for the role strings the API stores.
const ROLE_LABELS = {
    'product-owner': 'Product owner',
    developer: 'Developer',
    stakeholder: 'Stakeholder',
};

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
    return ROLE_LABELS[role] ?? role;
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
        <p v-if="bucket.loading" class="project-members__status">Loading members…</p>
        <p v-else-if="bucket.error" class="project-members__status project-members__status--error">
            Could not load members.
        </p>

        <template v-else>
            <p v-if="error" class="field__error">{{ error }}</p>

            <ul class="rows">
                <li v-for="m in bucket.members" :key="m.id" class="card">
                    <span class="row__title">{{ m.name }}</span>
                    <span class="row__meta">{{ m.email }} · {{ label(m.role) }}</span>

                    <div v-if="m.can?.remove" class="form__actions">
                        <button type="button" class="btn btn--danger" @click="pendingRemove = m">Remove</button>
                    </div>
                </li>
            </ul>

            <!-- Invite control, managers only. When open it is a bounded .card
                 panel and clicks inside it never bubble out to dismiss anything. -->
            <div v-if="bucket.canManage" class="project-members__add">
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
                            <option v-for="role in bucket.assignableRoles" :key="role" :value="role">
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
