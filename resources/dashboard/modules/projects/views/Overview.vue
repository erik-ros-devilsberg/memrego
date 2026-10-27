<script setup>
import { onMounted } from 'vue';
import { storeToRefs } from 'pinia';
import { useProjectsStore } from '../stores/projects.js';
import AppHeader from '../../../shared/components/AppHeader.vue';

// The grid reads the projects store's active projects (name-sorted), the same
// source the header's project switcher uses, so a change anywhere shows here at
// once. Archived projects sit behind one Archived card at the end.
const projectsStore = useProjectsStore();
const { active: projects, archived, loading, error, loaded } = storeToRefs(projectsStore);

// Retry forces a refetch past the store's cache.
function load() {
    return projectsStore.load({ force: true });
}

onMounted(() => projectsStore.load());

</script>

<template>
    <!-- The switcher reads "Overview", so the page heading is for screen
         readers only, as on project pages. -->
    <AppHeader>
        <h1 class="visually-hidden">Projects</h1>
    </AppHeader>

    <section class="projects-overview">

        <div v-if="error" class="field__error">
            <p>Could not load projects.</p>
            <button type="button" class="btn" @click="load">Retry</button>
        </div>

        <!-- Loading covers the first load: the shared store starts unloaded, so
             show this until it resolves (or App has already filled it). -->
        <p v-else-if="loading || !loaded" class="row__meta">Loading projects…</p>

        <p v-else-if="projects.length === 0 && archived.length === 0" class="row__meta">
            No projects visible. An admin must attach your account to a project before it appears here.
        </p>

        <div v-else class="projects-overview__grid">
            <router-link
                v-for="project in projects"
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
            <router-link v-if="archived.length" class="card card--link" to="/archived">
                <h3 class="card__title">Archived</h3>
                <p class="card__description">{{ archived.length === 1 ? '1 project' : `${archived.length} projects` }}</p>
            </router-link>
        </div>
    </section>
</template>
