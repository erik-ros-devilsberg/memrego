<script setup>
import { watch } from 'vue';
import { useAuthStore } from '../modules/auth/stores/auth.js';
import { useProjectsStore } from '../modules/projects/stores/projects.js';

// The page frame. The header's project switcher and the Overview both read the
// shared projects store; load it once someone is signed in (the store de-dupes
// with Overview's load). Who is signed in lives in the auth store.
const auth = useAuthStore();
const projectsStore = useProjectsStore();
watch(() => auth.user?.id, (id) => {
    if (id) projectsStore.load();
}, { immediate: true });
</script>

<template>
    <div class="dashboard-shell">
        <main class="dashboard-shell__main">
            <!-- Keyed by project so moving to another project remounts the view
                 and the old project's data never stays on screen. Within one
                 project the layout stays mounted while its menu pages change;
                 other routes fall back to their path. -->
            <router-view :key="$route.params.slug ?? $route.path" />
        </main>
    </div>
</template>
