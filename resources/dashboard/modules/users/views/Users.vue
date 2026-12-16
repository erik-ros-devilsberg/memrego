<script setup>
import { onMounted, reactive } from 'vue';
import { storeToRefs } from 'pinia';
import AppHeader from '../../../shared/components/AppHeader.vue';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import { leave } from '../../auth/leave.js';
import { useAuthStore } from '../../auth/stores/auth.js';
import { useUsersStore } from '../stores/users.js';

// The admin's users page, reached from the account menu: every account with
// its email and how many projects it is on, and Delete behind a confirmation
// where the row allows it (never on the last admin). Deleting your own account
// signs you out. What a deleted user wrote stays, without an author.
const usersStore = useUsersStore();
const { items, loaded, error } = storeToRefs(usersStore);
const auth = useAuthStore();

// The page's own state: the user awaiting confirmation and the last failure.
const state = reactive({ pending: null, busy: false, error: null });

const projects = (count) => (count === 1 ? '1 project' : `${count} projects`);

async function remove() {
    const user = state.pending;
    state.pending = null;
    state.busy = true;
    state.error = null;
    try {
        await usersStore.destroy(user.id);
        if (user.id === auth.user?.id) {
            leave('/login');
        }
    } catch {
        state.error = `Could not delete ${user.name}. Please try again.`;
    } finally {
        state.busy = false;
    }
}

onMounted(() => usersStore.load());
</script>

<template>
    <AppHeader>
        <h1 class="visually-hidden">Users</h1>
    </AppHeader>

    <div class="list-page">
        <section class="card" aria-label="Users">
            <p v-if="error" class="field__error">Could not load users.</p>
            <p v-else-if="!loaded" class="row__meta">Loading users…</p>
            <ul v-else class="rows">
                <li v-for="user in items" :key="user.id" class="row" data-user>
                    <span class="row__main">
                        <span class="row__title">{{ user.name }}</span>
                        <span class="row__meta">
                            {{ user.email }} · {{ projects(user.projects_count) }}<span v-if="user.is_admin" data-admin> · Admin</span>
                        </span>
                    </span>
                    <button
                        v-if="user.can?.delete"
                        type="button"
                        class="btn btn--danger"
                        :disabled="state.busy"
                        @click="state.pending = user"
                        data-action="delete"
                    >Delete</button>
                </li>
            </ul>
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
        </section>
    </div>

    <ConfirmDialog
        v-if="state.pending"
        title="Delete user"
        :message="`Delete ${state.pending.name}? Their account, name and email are gone; what they wrote stays as Deleted user. This cannot be undone.`"
        confirm-label="Delete"
        @confirm="remove"
        @cancel="state.pending = null"
    />
</template>
