<script setup>
import { nextTick, onBeforeUnmount, onBeforeUpdate, ref } from 'vue';
import { storeToRefs } from 'pinia';
import { useRouter } from 'vue-router';
import { useProjectsStore } from '../stores/projects.js';

// The "Change" button in the header row: a menu of the visible projects that
// switches to the one picked. Admins also get "+ Add project" at the end,
// which the header answers by opening the create modal.
const props = defineProps({
    // The project currently shown, or null off-project (the Overview).
    currentSlug: { type: String, default: null },
    canAdd: { type: Boolean, default: false },
});

const emit = defineEmits(['add']);

const router = useRouter();
// The store keeps the list name-sorted, so it renders in order as-is.
const { projects } = storeToRefs(useProjectsStore());

const isOpen = ref(false);
const root = ref(null);
const button = ref(null);
const items = ref([]); // the menu item elements, in display order

// Rebuilt on every render, so a project added or removed never leaves a stale
// element behind in the focus order.
onBeforeUpdate(() => { items.value = []; });

async function open() {
    isOpen.value = true;
    document.addEventListener('mousedown', onOutside);
    await nextTick();
    // Start on the current project, so Enter right away is a no-op pick.
    const current = projects.value.findIndex((p) => p.slug === props.currentSlug);
    focusItem(current === -1 ? 0 : current);
}

function close({ refocus = false } = {}) {
    isOpen.value = false;
    document.removeEventListener('mousedown', onOutside);
    if (refocus) {
        button.value?.focus();
    }
}

function toggle() {
    isOpen.value ? close() : open();
}

// A press anywhere outside the switcher closes it; the listener only exists
// while the menu is open.
function onOutside(event) {
    if (!root.value?.contains(event.target)) {
        close();
    }
}

function focusItem(index) {
    const count = items.value.length;
    if (count > 0) {
        items.value[(index + count) % count].focus();
    }
}

// Arrow keys move through the items and wrap at both ends; Escape closes and
// hands focus back to the button. Enter/Space pick natively (items are buttons).
function onKeydown(event) {
    const index = items.value.indexOf(document.activeElement);
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        focusItem(index + 1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        focusItem(index - 1);
    } else if (event.key === 'Escape') {
        close({ refocus: true });
    }
}

function pick(project) {
    close();
    router.push(`/projects/${project.slug}`);
}

function add() {
    close();
    emit('add');
}

onBeforeUnmount(() => document.removeEventListener('mousedown', onOutside));
</script>

<template>
    <div ref="root" class="project-switcher">
        <button
            ref="button"
            type="button"
            class="btn"
            aria-haspopup="menu"
            :aria-expanded="isOpen ? 'true' : 'false'"
            aria-label="Change project"
            title="Change project"
            @click="toggle"
        >
            <!-- Up/down chevrons: the usual "switch between options" mark. -->
            <svg
                class="project-switcher__icon"
                viewBox="0 0 24 24"
                width="16"
                height="16"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M7 9l5-5 5 5" />
                <path d="M7 15l5 5 5-5" />
            </svg>
        </button>

        <div
            v-if="isOpen"
            class="card project-switcher__panel"
            role="menu"
            aria-label="Projects"
            @keydown="onKeydown"
        >
            <button
                v-for="(project, i) in projects"
                :key="project.id"
                :ref="(el) => { if (el) items[i] = el; }"
                type="button"
                role="menuitem"
                class="project-switcher__item"
                :aria-current="project.slug === currentSlug ? 'true' : null"
                @click="pick(project)"
            >{{ project.name }}</button>

            <button
                v-if="canAdd"
                :ref="(el) => { if (el) items[projects.length] = el; }"
                type="button"
                role="menuitem"
                class="project-switcher__item project-switcher__item--add"
                @click="add"
            >+ Add project</button>
        </div>
    </div>
</template>
