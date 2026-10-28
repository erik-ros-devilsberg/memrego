<script setup>
import { computed, nextTick, onBeforeUnmount, reactive, useTemplateRef } from 'vue';
import { leave } from '../../modules/auth/leave.js';
import { useAuthStore } from '../../modules/auth/stores/auth.js';
import { roleLabel } from '../roles.js';

// The signed-in user behind one round button at the right of the header: a
// panel with their name, email and (inside a project) their role there, and
// Log out. It replaces the old "name + Log out" pair, and carries the role
// that used to sit as a badge beside the project name. Same panel treatment
// and close rules as the project switcher.
const props = defineProps({
    role: { type: String, default: null },
});

const auth = useAuthStore();
const user = computed(() => auth.user);

// The menu's own state: whether it is open.
const state = reactive({ open: false });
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

// Sign out, then reload on the sign-in screen so no store keeps the last
// user's data.
async function logout() {
    try {
        await auth.signOut();
    } finally {
        leave('/login');
    }
}

onBeforeUnmount(() => document.removeEventListener('mousedown', onOutside));
</script>

<template>
    <div ref="root" class="account-menu">
        <button
            ref="button"
            type="button"
            class="btn account-menu__button"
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
                ref="firstItem"
                type="button"
                role="menuitem"
                class="menu__item menu__item--add"
                @click="logout"
            >Log out</button>
        </div>
    </div>
</template>
