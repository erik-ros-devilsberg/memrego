<script setup>
import { computed, reactive } from 'vue';
import { useRoute } from 'vue-router';
import AccountMenu from './AccountMenu.vue';
import ChatButton from '../../modules/chat/components/ChatButton.vue';
import EventFeed from '../../modules/live/components/EventFeed.vue';
import { useAuthStore } from '../../modules/auth/stores/auth.js';
import { useInstallationStore } from '../../modules/installation/stores/installation.js';
import ProjectModal from '../../modules/projects/components/ProjectModal.vue';
import ProjectSwitcher from '../../modules/projects/components/ProjectSwitcher.vue';

// The header row every page starts with, one calm row: the logo (the
// installation's when an admin set one; home to the Overview), the project switcher (named after the current project), then the
// default slot (a project's menu, and the page's visually hidden h1), and on
// the right the event log (what changed this session, pushed live), inside a
// project the chat with the viewer's agents, and the account menu (the
// signed-in user, their role on the current project, Log out). It replaces the
// old left sidebar.
defineProps({
    // The viewer's role on the current project, for the account menu; null
    // outside a project.
    role: { type: String, default: null },
});

const route = useRoute();
const auth = useAuthStore();
const installation = useInstallationStore();

// Only system admins may create projects (ProjectPolicy::create).
const isAdmin = computed(() => auth.user?.is_admin === true);
const currentSlug = computed(() => route.params.slug ?? null);

// The header's own state: whether the create-project modal is open.
const state = reactive({ creating: false });
</script>

<template>
    <header class="app-header">
        <!-- The logo, home to the Overview. -->
        <router-link to="/" class="app-header__home" aria-label="Overview">
            <!-- Bound, so Vite serves it from /public as-is instead of trying
                 to import it as a module. -->
            <img
                class="app-header__logo"
                :src="installation.logoUrl ?? '/logo/memrego-logo-256x256.webp'"
                alt="Memrego"
                height="32"
            >
        </router-link>

        <ProjectSwitcher
            :current-slug="currentSlug"
            :can-add="isAdmin"
            @add="state.creating = true"
        />

        <slot />

        <!-- Right: what changed this session, the chat with the viewer's agents
             (in a project), and the signed-in user. -->
        <div class="app-header__user">
            <EventFeed :project="currentSlug" />
            <ChatButton v-if="currentSlug" :project="currentSlug" />
            <AccountMenu :role="role" />
        </div>

        <!-- The modal creates through the projects store, so the new project is
             already in the switcher; the header only has to close it. -->
        <ProjectModal v-if="state.creating" @close="state.creating = false" />
    </header>
</template>
