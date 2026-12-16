<script setup>
import { computed, nextTick, onBeforeUnmount, reactive, useId, useTemplateRef } from 'vue';
import { leave } from '../../modules/auth/leave.js';
import ConfirmDialog from './ConfirmDialog.vue';
import { useAuthStore } from '../../modules/auth/stores/auth.js';
import { roleLabel } from '../roles.js';

// The signed-in user behind one round button at the right of the header: a
// panel with their name, email and (inside a project) their role there, and
// Log out, and Delete my account behind a confirmation. It replaces the old
// "name + Log out" pair, and carries the role that used to sit as a badge
// beside the project name. Same panel treatment and close rules as the
// project switcher.
const props = defineProps({
    role: { type: String, default: null },
});

const auth = useAuthStore();
const user = computed(() => auth.user);
const dark = computed(() => user.value?.colour_mode === 'dark');
const themes = [{ value: 'original', label: 'Original' }, { value: '2027', label: 'Memrego 2027' }];
const theme = computed(() => user.value?.theme ?? 'original');
const themeLabel = useId();

// The menu's own state: whether it is open, whether deleting the account
// awaits confirmation, and why the last delete was refused.
const state = reactive({ open: false, confirmingDelete: false, password: '', passwordError: null, error: null });
const root = useTemplateRef('root');
const button = useTemplateRef('button');
const firstItem = useTemplateRef('firstItem');

async function open() {
    state.open = true;
    document.addEventListener('mousedown', onOutside);
    await nextTick();
    firstItem.value?.focus();
}

function close({ refocus = false } = {}) {
    state.open = false;
    document.removeEventListener('mousedown', onOutside);
    if (refocus) {
        button.value?.focus();
    }
}

function toggle() {
    state.open ? close() : open();
}

// A press anywhere outside the menu closes it; the listener only exists while
// the menu is open.
function onOutside(event) {
    if (!root.value?.contains(event.target)) {
        close();
    }
}

function onKeydown(event) {
    if (event.key === 'Escape') {
        close({ refocus: true });
    }
}

// Light or dark, saved on the account so every device follows.
async function switchColourMode() {
    state.error = null;
    try {
        await auth.setColourMode(dark.value ? 'light' : 'dark');
    } catch {
        state.error = 'Could not switch the colours. Please try again.';
    }
}

// The original or Memrego 2027, saved on the account so every device follows.
async function chooseTheme(value) {
    if (value === theme.value) {
        return;
    }
    state.error = null;
    try {
        await auth.setTheme(value);
    } catch {
        state.error = 'Could not switch the theme. Please try again.';
    }
}

// Sign out, then reload on the sign-in screen so no store keeps the last
// user's data.
async function logout() {
    try {
        await auth.signOut();
    } finally {
        leave('/login');
    }
}

function askDelete() {
    close();
    state.error = null;
    state.password = '';
    state.passwordError = null;
    state.confirmingDelete = true;
}

function cancelDelete() {
    state.confirmingDelete = false;
    state.password = '';
}

// Delete the account with the current password, then reload on the sign-in
// screen like Log out. A wrong password keeps the dialog open; any other
// refusal (the last admin) shows in the reopened menu.
async function deleteAccount() {
    state.passwordError = null;
    try {
        await auth.deleteAccount(state.password);
        leave('/login');
    } catch (e) {
        const wrongPassword = e.body?.errors?.password?.[0];
        state.password = '';
        if (wrongPassword) {
            state.passwordError = wrongPassword;
            return;
        }
        state.confirmingDelete = false;
        state.error = e.body?.errors?.user?.[0] ?? 'Could not delete your account. Please try again.';
        open();
    }
}

onBeforeUnmount(() => document.removeEventListener('mousedown', onOutside));
</script>

<template>
    <div ref="root" class="account-menu">
        <button
            ref="button"
            type="button"
            class="btn app-header__button"
            aria-label="Account"
            title="Account"
            aria-haspopup="menu"
            :aria-expanded="state.open ? 'true' : 'false'"
            @click="toggle"
        >
            <svg width="18" height="18" viewBox="0 0 18 18" aria-hidden="true">
                <circle cx="9" cy="6" r="3.2" fill="none" stroke="currentColor" stroke-width="1.5" />
                <path d="M2.5 16c1-3.2 3.5-4.8 6.5-4.8s5.5 1.6 6.5 4.8" fill="none" stroke="currentColor" stroke-width="1.5" />
            </svg>
        </button>

        <div
            v-if="state.open"
            class="card menu account-menu__panel"
            role="menu"
            aria-label="Account"
            @keydown="onKeydown"
        >
            <div v-if="user" class="account-menu__who">
                <div class="account-menu__name">{{ user.name }}</div>
                <div v-if="user.email" class="row__meta">{{ user.email }}</div>
                <div v-if="props.role" class="row__meta">{{ roleLabel(props.role) }} on this project</div>
            </div>
            <router-link
                v-if="user && !user.two_factor"
                to="/two-factor/setup"
                role="menuitem"
                class="menu__item"
                @click="close()"
            >Set up two-factor</router-link>
            <button
                v-if="user"
                type="button"
                role="menuitemcheckbox"
                class="menu__item menu__item--toggle"
                :aria-checked="dark ? 'true' : 'false'"
                data-colour-mode-toggle
                @click="switchColourMode"
            >Dark mode</button>
            <div v-if="user" role="group" :aria-labelledby="themeLabel" class="menu__group">
                <div :id="themeLabel" class="menu__label">Theme</div>
                <button
                    v-for="choice in themes"
                    :key="choice.value"
                    type="button"
                    role="menuitemradio"
                    class="menu__item menu__item--radio"
                    :aria-checked="theme === choice.value ? 'true' : 'false'"
                    data-theme-choice
                    @click="chooseTheme(choice.value)"
                >{{ choice.label }}</button>
            </div>
            <router-link
                v-if="user"
                to="/account"
                role="menuitem"
                class="menu__item"
                @click="close()"
            >Account</router-link>
            <router-link
                v-if="user"
                to="/password"
                role="menuitem"
                class="menu__item"
                @click="close()"
            >Change password</router-link>
            <router-link
                v-if="user?.is_admin"
                to="/users"
                role="menuitem"
                class="menu__item"
                @click="close()"
            >Users</router-link>
            <router-link
                v-if="user?.is_admin"
                to="/installation"
                role="menuitem"
                class="menu__item"
                @click="close()"
            >Installation</router-link>
            <router-link
                v-if="user?.is_admin"
                to="/audit"
                role="menuitem"
                class="menu__item"
                @click="close()"
            >Audit log</router-link>
            <button
                ref="firstItem"
                type="button"
                role="menuitem"
                class="menu__item menu__item--add"
                @click="logout"
            >Log out</button>
            <button type="button" role="menuitem" class="menu__item" @click="askDelete">Delete my account</button>
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
        </div>

        <ConfirmDialog
            v-if="state.confirmingDelete"
            title="Delete my account"
            message="Your account, name and email are deleted and you are signed out. What you wrote stays, as Deleted user. This cannot be undone."
            confirm-label="Delete account"
            @confirm="deleteAccount"
            @cancel="cancelDelete"
        >
            <label class="field">
                <span class="field__label">Your password</span>
                <input v-model="state.password" class="field__input" type="password" name="password" autocomplete="current-password" />
            </label>
            <p v-if="state.passwordError" class="field__error" role="alert">{{ state.passwordError }}</p>
        </ConfirmDialog>
    </div>
</template>
