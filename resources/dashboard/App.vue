<script setup>
import { computed, onMounted, ref } from 'vue';
import { storeToRefs } from 'pinia';
import { useProjectsStore } from './stores/projects.js';
import ProjectModal from './components/ProjectModal.vue';

const props = defineProps({
    user: { type: Object, default: null },
});

// The sidebar lists the projects the user can see, straight from the shared
// projects store — the same source the Overview grid reads. A failed load just
// leaves the list empty here (Overview surfaces the real error state).
const projectsStore = useProjectsStore();
const { projects } = storeToRefs(projectsStore);

// Only system admins may create projects (ProjectPolicy::create).
const isAdmin = computed(() => props.user?.is_admin === true);
const showCreate = ref(false);

onMounted(() => projectsStore.load());

// The modal creates through the store, so the new project is already in the
// list; the shell only needs to close the modal.
function onProjectCreated() {
    showCreate.value = false;
}

function logout() {
    const form = document.getElementById('dashboard-logout-form');
    if (form) form.submit();
}
</script>

<template>
    <div class="dashboard-shell">
        <aside class="dashboard-shell__sidebar">
            <div class="dashboard-shell__brand">
                <img
                    class="dashboard-shell__logo"
                    :src="'/logo/devilsberg-logo-2023-minimal-white.png'"
                    alt="Devilsberg"
                    height="48"
                >
                <span class="dashboard-shell__brand-text">Central Planning</span>
            </div>

            <nav class="dashboard-shell__nav">
                <router-link class="dashboard-shell__nav-link" to="/">Overview</router-link>

                <template v-if="projects.length">
                    <span class="dashboard-shell__nav-heading">Projects</span>
                    <router-link
                        v-for="project in projects"
                        :key="project.id"
                        class="dashboard-shell__nav-link dashboard-shell__nav-project"
                        :to="`/projects/${project.slug}`"
                    >{{ project.name }}</router-link>
                </template>

                <!-- Admins add projects here, beneath the list. -->
                <button
                    v-if="isAdmin"
                    type="button"
                    class="btn dashboard-shell__add-project"
                    @click="showCreate = true"
                >+ Add project</button>
            </nav>

            <div class="dashboard-shell__user">
                <span v-if="props.user">{{ props.user.name }}</span>
                <button type="button" class="btn" @click="logout">Log out</button>
            </div>
        </aside>

        <main class="dashboard-shell__main">
            <!-- Keyed by project so moving to another project remounts the view
                 and the old project's data never stays on screen. Within one
                 project the layout stays mounted while its menu pages change;
                 other routes fall back to their path. -->
            <router-view :key="$route.params.slug ?? $route.path" />
        </main>

        <ProjectModal
            v-if="showCreate"
            @created="onProjectCreated"
            @close="showCreate = false"
        />
    </div>
</template>
