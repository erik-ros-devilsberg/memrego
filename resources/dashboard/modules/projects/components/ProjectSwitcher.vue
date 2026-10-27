<script setup>
import { computed, nextTick, onBeforeUnmount, onBeforeUpdate, ref } from 'vue';
import { storeToRefs } from 'pinia';
import { useRouter } from 'vue-router';
import { useProjectsStore } from '../stores/projects.js';

// The project selector in the header row, named after the current project: a
// menu of the Overview and the visible projects that switches to the one
// picked. Admins also get "+ Add project" at the end, which the header answers
// by opening the create modal.
const props = defineProps({
    // The project currently shown, or null off-project (the Overview).
    currentSlug: { type: String, default: null },
    canAdd: { type: Boolean, default: false },
});

const emit = defineEmits(['add']);

const router = useRouter();
// The store keeps the list name-sorted, so it renders in order as-is.
// The menu lists the active projects; an archived one is still named on the
// button while you are on it (its page is reached from the Overview).
const projectsStore = useProjectsStore();
const { active: projects } = storeToRefs(projectsStore);

// The button names where you are: the current project, or the Overview.
const currentName = computed(() => projectsStore.find(props.currentSlug)?.name ?? 'Overview');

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
    // Start on the current entry, so Enter right away is a no-op pick. The
    // Overview is item 0, so a project's item index is its list index + 1.
    const current = projects.value.findIndex((p) => p.slug === props.currentSlug);
    focusItem(current + 1);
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

function go(path) {
    close();
    router.push(path);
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
            class="tabs__tab project-switcher__button"
            aria-haspopup="menu"
            :aria-expanded="isOpen ? 'true' : 'false'"
            :aria-label="`Change project (current: ${currentName})`"
            title="Change project"
            @click="toggle"
        >
            <span class="project-switcher__name">{{ currentName }}</span>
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
            class="card menu"
            role="menu"
            aria-label="Projects"
            @keydown="onKeydown"
        >
            <button
                :ref="(el) => { if (el) items[0] = el; }"
                type="button"
                role="menuitem"
                class="menu__item"
                :aria-current="currentSlug === null ? 'true' : null"
                @click="go('/')"
            >Overview</button>

            <button
                v-for="(project, i) in projects"
                :key="project.id"
                :ref="(el) => { if (el) items[i + 1] = el; }"
                type="button"
                role="menuitem"
                class="menu__item"
                :aria-current="project.slug === currentSlug ? 'true' : null"
                @click="go(`/projects/${project.slug}`)"
            >{{ project.name }}</button>

            <button
                v-if="canAdd"
                :ref="(el) => { if (el) items[projects.length + 1] = el; }"
                type="button"
                role="menuitem"
                class="menu__item menu__item--add"
                @click="add"
            >+ Add project</button>
        </div>
    </div>
</template>
