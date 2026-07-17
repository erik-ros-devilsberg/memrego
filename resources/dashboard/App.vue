<script setup>
import { onMounted, ref } from 'vue';
import { apiGet } from './api.js';

const props = defineProps({
    user: { type: Object, default: null },
});

// The sidebar lists the projects the user can see; a failed fetch just leaves
// the list empty (Overview surfaces the real error state).
const projects = ref([]);

onMounted(async () => {
    try {
        const payload = await apiGet('/api/projects');
        projects.value = payload.data ?? [];
    } catch {
        projects.value = [];
    }
});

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
            </nav>

            <div class="dashboard-shell__user">
                <span v-if="props.user">{{ props.user.name }}</span>
                <button type="button" class="btn" @click="logout">Log out</button>
            </div>
        </aside>

        <main class="dashboard-shell__main">
            <!-- Keyed by path so a route param change (project A -> project B)
                 remounts the view. Without it Vue reuses the instance, onMounted
                 never fires again, and the old project's data stays on screen. -->
            <router-view :key="$route.path" />
        </main>
    </div>
</template>
