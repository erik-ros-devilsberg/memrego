<script setup>
import { onMounted, reactive } from 'vue';
import { storeToRefs } from 'pinia';
import { useProjectsStore } from '../stores/projects.js';
import AppHeader from '../../../shared/components/AppHeader.vue';

// The archived projects, reached from the Archived card on the Overview: each
// links to its project, and whoever may reactivate a project (product owner,
// admin; `can.reactivate`) does it here, the project's status back to active. The
// projects are the store's, so a reactivated one leaves this list and joins
// the Overview at once.
const projectsStore = useProjectsStore();
const { archived, loaded, error } = storeToRefs(projectsStore);

const state = reactive({ busy: null, error: null });

async function reactivate(project) {
    state.busy = project.slug;
    state.error = null;
    try {
        await projectsStore.update(project.slug, { status: 'active' });
    } catch {
        state.error = `Could not reactivate ${project.name}. Please try again.`;
    } finally {
        state.busy = null;
    }
}

onMounted(() => projectsStore.load());
</script>

<template>
    <AppHeader>
        <h1 class="visually-hidden">Archived projects</h1>
    </AppHeader>

    <div class="list-page">
        <section class="card" aria-label="Archived projects">
            <p v-if="error" class="field__error">Could not load projects.</p>
            <p v-else-if="!loaded" class="row__meta">Loading projects…</p>
            <p v-else-if="archived.length === 0" class="row__meta">No archived projects.</p>
            <ul v-else class="rows">
                <li v-for="project in archived" :key="project.id" class="row" data-archived-project>
                    <router-link class="row__main" :to="`/projects/${project.slug}`">
                        <span class="row__title">{{ project.name }}</span>
                        <span class="row__slug">{{ project.slug }}</span>
                    </router-link>
                    <button
                        v-if="project.can?.reactivate"
                        type="button"
                        class="btn"
                        :disabled="state.busy === project.slug"
                        @click="reactivate(project)"
                        data-action="reactivate"
                    >Reactivate</button>
                </li>
            </ul>
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
        </section>
    </div>
</template>
