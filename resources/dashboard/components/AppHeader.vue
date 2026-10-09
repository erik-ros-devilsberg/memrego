<script setup>
import { computed, inject, ref } from 'vue';
import { useRoute } from 'vue-router';
import AccountMenu from './AccountMenu.vue';
import ProjectModal from './ProjectModal.vue';
import ProjectSwitcher from './ProjectSwitcher.vue';

// The header row every page starts with, one calm row: the logo (home to the
// Overview), the project switcher (named after the current project), then the
// default slot (a project's menu, and the page's visually hidden h1), and the
// account menu (the signed-in user, their role on the current project, Log
// out) on the right. It replaces the old left sidebar.
defineProps({
    // The viewer's role on the current project, for the account menu; null
    // outside a project.
    role: { type: String, default: null },
});

const route = useRoute();
const user = inject('user', null);

// Only system admins may create projects (ProjectPolicy::create).
const isAdmin = computed(() => user?.is_admin === true);
const currentSlug = computed(() => route.params.slug ?? null);

const showCreate = ref(false);
</script>

<template>
    <header class="app-header">
        <!-- The logo, home to the Overview. -->
        <router-link to="/" class="app-header__home" aria-label="Overview">
            <!-- Bound, so Vite serves it from /public as-is instead of trying
                 to import it as a module. -->
            <img
                class="app-header__logo"
                :src="'/logo/memrego-logo-256x256.webp'"
                alt="Memrego"
                height="32"
            >
        </router-link>

        <ProjectSwitcher
            :current-slug="currentSlug"
            :can-add="isAdmin"
            @add="showCreate = true"
        />

        <slot />

        <!-- Right: the signed-in user. -->
        <div class="app-header__user">
            <AccountMenu :role="role" />
        </div>

        <!-- The modal creates through the projects store, so the new project is
             already in the switcher; the header only has to close it. -->
        <ProjectModal v-if="showCreate" @close="showCreate = false" />
    </header>
</template>
