<script setup>
import { computed, onMounted, ref } from 'vue';
import { apiGet } from '../api.js';

const loading = ref(true);
const error = ref(false);
const projects = ref([]);

async function load() {
    loading.value = true;
    error.value = false;
    try {
        const payload = await apiGet('/api/projects');
        projects.value = payload.data ?? [];
    } catch {
        error.value = true;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

// Flat, alphabetical list — kind grouping was removed in story 21.
const sortedProjects = computed(() =>
    [...projects.value].sort((a, b) => a.name.localeCompare(b.name)),
);
</script>

<template>
    <section class="projects-overview">
        <h1 class="projects-overview__heading">Projects</h1>

        <p v-if="loading" class="projects-overview__status">Loading projects…</p>

        <div v-else-if="error" class="projects-overview__status projects-overview__status--error">
            <p>Could not load projects.</p>
            <button type="button" class="projects-overview__retry" @click="load">Retry</button>
        </div>

        <p v-else-if="projects.length === 0" class="projects-overview__status">
            No projects visible. An admin must attach your account to a project before it appears here.
        </p>

        <div v-else class="projects-overview__grid">
            <article v-for="project in sortedProjects" :key="project.id" class="card">
                <h3 class="card__title">{{ project.name }}</h3>
                <p class="card__meta">
                    <span :class="['status-dot', `status-dot--${project.status}`]" aria-hidden="true"></span>
                    <span class="card__status-label">{{ project.status }}</span>
                </p>
                <p v-if="project.description" class="card__description">
                    {{ project.description }}
                </p>
                <router-link
                    class="card__link"
                    :to="`/projects/${project.slug}`"
                >View →</router-link>
            </article>
        </div>
    </section>
</template>
