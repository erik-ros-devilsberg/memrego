<script setup>
import { computed, inject, ref } from 'vue';
import { useRoute } from 'vue-router';
import ProjectModal from './ProjectModal.vue';
import ProjectSwitcher from './ProjectSwitcher.vue';

// The header row every page starts with: the page title in the default slot,
// the project switcher right after it, then the `meta` slot (a project's role
// badge); the logo (home to the Overview) in the centre; and the signed-in user
// with Log out. It replaces the old left sidebar.
const route = useRoute();
const user = inject('user', null);

// Only system admins may create projects (ProjectPolicy::create).
const isAdmin = computed(() => user?.is_admin === true);
const currentSlug = computed(() => route.params.slug ?? null);

const showCreate = ref(false);

function logout() {
    const form = document.getElementById('dashboard-logout-form');
    if (form) form.submit();
}
</script>

<template>
    <header class="app-header">
        <!-- Left: the page title, the project switcher, then the page's meta. -->
        <div class="app-header__start">
            <slot />

            <ProjectSwitcher
                :current-slug="currentSlug"
                :can-add="isAdmin"
                @add="showCreate = true"
            />

            <slot name="meta" />
        </div>

        <!-- Centre: the logo, home to the Overview. -->
        <router-link to="/" class="app-header__home" aria-label="Overview">
            <!-- Bound, so Vite serves it from /public as-is instead of trying
                 to import it as a module. -->
            <img
                class="app-header__logo"
                :src="'/logo/devilsberg-logo-2023-minimal-dark.png'"
                alt="Devilsberg"
                height="40"
            >
        </router-link>

        <!-- Right: the signed-in user. -->
        <div class="app-header__user">
            <span v-if="user">{{ user.name }}</span>
            <button type="button" class="btn" @click="logout">Log out</button>
        </div>

        <!-- The modal creates through the projects store, so the new project is
             already in the switcher; the header only has to close it. -->
        <ProjectModal v-if="showCreate" @close="showCreate = false" />
    </header>
</template>
