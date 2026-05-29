<script setup>
import { computed, onMounted, ref } from 'vue';
import { apiGet } from '../api.js';

// Display order for kind groups; anything unknown falls to the end.
const KIND_ORDER = ['brand', 'agentic', 'oss', 'internal'];
const KIND_LABELS = {
    brand: 'Brands',
    agentic: 'Agentic',
    oss: 'Open source',
    internal: 'Internal',
};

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

const groups = computed(() => {
    const byKind = new Map();
    for (const project of projects.value) {
        if (!byKind.has(project.kind)) byKind.set(project.kind, []);
        byKind.get(project.kind).push(project);
    }

    const order = (kind) => {
        const i = KIND_ORDER.indexOf(kind);
        return i === -1 ? KIND_ORDER.length : i;
    };

    return [...byKind.entries()]
        .sort((a, b) => order(a[0]) - order(b[0]) || a[0].localeCompare(b[0]))
        .map(([kind, items]) => ({
            kind,
            label: KIND_LABELS[kind] ?? kind,
            projects: [...items].sort((a, b) => a.name.localeCompare(b.name)),
        }));
});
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

        <template v-else>
            <div v-for="group in groups" :key="group.kind" class="projects-overview__group">
                <h2 class="projects-overview__group-title">{{ group.label }}</h2>
                <div class="projects-overview__grid">
                    <article v-for="project in group.projects" :key="project.id" class="project-card">
                        <header class="project-card__header">
                            <h3 class="project-card__title">{{ project.name }}</h3>
                            <span :class="['badge', `badge--${project.kind}`]">{{ project.kind }}</span>
                        </header>
                        <p class="project-card__meta">
                            <span :class="['status-dot', `status-dot--${project.status}`]" aria-hidden="true"></span>
                            <span class="project-card__status-label">{{ project.status }}</span>
                        </p>
                        <p v-if="project.description" class="project-card__description">
                            {{ project.description }}
                        </p>
                        <router-link
                            class="project-card__link"
                            :to="`/projects/${project.slug}`"
                        >View →</router-link>
                    </article>
                </div>
            </div>
        </template>
    </section>
</template>
