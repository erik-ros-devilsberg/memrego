<script setup>
import { onMounted, provide } from 'vue';
import { useProjectsStore } from './stores/projects.js';

const props = defineProps({
    user: { type: Object, default: null },
});

// Every page's header row (logo, switcher, Log out) reads the signed-in user
// from here.
provide('user', props.user);

// The header's project switcher and the Overview both read the shared
// projects store; load it once here. The store de-dupes with Overview's load.
const projectsStore = useProjectsStore();
onMounted(() => projectsStore.load());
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
