<script setup>
import { computed, onMounted } from 'vue';
import { storeToRefs } from 'pinia';
import { useProjectsStore } from '../stores/projects.js';
import AppHeader from '../components/AppHeader.vue';

// The grid reads from the shared projects store — the same source the header's
// project switcher uses, so a create/edit anywhere shows here without a reload.
const projectsStore = useProjectsStore();
const { projects, loading, error, loaded } = storeToRefs(projectsStore);

// Retry forces a refetch past the store's cache.
function load() {
    return projectsStore.load({ force: true });
}

onMounted(() => projectsStore.load());

// Flat, alphabetical list — kind grouping was removed in story 21. The store
// keeps the list name-sorted, but sort defensively for any locally-set order.
const sortedProjects = computed(() =>
    [...projects.value].sort((a, b) => a.name.localeCompare(b.name)),
);
</script>

<template>
    <!-- The page title takes the spot a project's name holds on project pages.
         No project menu here, so the header draws its own dividing line. -->
    <AppHeader class="app-header--ruled">
        <h1 class="app-header__title">Projects</h1>
    </AppHeader>

    <section class="projects-overview">

        <div v-if="error" class="projects-overview__status projects-overview__status--error">
            <p>Could not load projects.</p>
            <button type="button" class="btn" @click="load">Retry</button>
        </div>

        <!-- Loading covers the first load: the shared store starts unloaded, so
             show this until it resolves (or App has already filled it). -->
        <p v-else-if="loading || !loaded" class="projects-overview__status">Loading projects…</p>

        <p v-else-if="projects.length === 0" class="projects-overview__status">
            No projects visible. An admin must attach your account to a project before it appears here.
        </p>

        <div v-else class="projects-overview__grid">
            <router-link
                v-for="project in sortedProjects"
                :key="project.id"
                class="card card--link"
                :to="`/projects/${project.slug}`"
            >
                <h3 class="card__title">{{ project.name }}</h3>
                <p class="card__slug">{{ project.slug }}</p>
                <p v-if="project.description" class="card__description">
                    {{ project.description }}
                </p>
            </router-link>
        </div>
    </section>
</template>
