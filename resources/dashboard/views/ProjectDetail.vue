<script setup>
import { computed, provide, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useProjectsStore } from '../stores/projects.js';
import { roleLabel } from '../roles.js';
import AppHeader from '../components/AppHeader.vue';

// The project layout: the header row (with this project's identity), the project menu, and the page for the
// current menu item rendered below it. The project loads here once, and the
// child pages read it from the projects store.
const props = defineProps({
    slug: { type: String, required: true },
});

const route = useRoute();
const projectsStore = useProjectsStore();

const loading = ref(true);
const noAccess = ref(false);

// Read from the store, so a save on the Settings page shows up here at once.
// Tracked by id, not slug: a slug rename replaces the store entry before the
// URL catches up, and a slug lookup would briefly find nothing.
const projectId = ref(null);
const project = computed(() => projectsStore.projects.find((p) => p.id === projectId.value) ?? null);

// Child pages (Settings) read the loaded project from here.
provide('project', project);

// The project menu, in display order. `path` is relative to the project; each
// route names its menu item in `meta.menu`, which marks the item active.
const menu = [
    { key: 'dashboard', label: 'Dashboard', path: '' },
    { key: 'requests', label: 'Requests', path: 'requests' },
    { key: 'stories', label: 'Stories', path: 'stories' },
    { key: 'sprints', label: 'Sprints', path: 'sprints' },
    { key: 'roadmaps', label: 'Roadmaps', path: 'roadmaps' },
    { key: 'settings', label: 'Settings', path: 'settings' },
];

const activeMenu = computed(() => route.meta.menu);

function linkTo(item) {
    return item.path ? `/projects/${props.slug}/${item.path}` : `/projects/${props.slug}`;
}

async function load() {
    noAccess.value = false;
    // Use the project already in the store (e.g. from the Overview list, or
    // just renamed on Settings); only hit the API on a cold deep-link.
    const cached = projectsStore.find(props.slug);
    if (cached) {
        projectId.value = cached.id;
        loading.value = false;
        return;
    }
    loading.value = true;
    try {
        projectId.value = (await projectsStore.fetchOne(props.slug)).id;
    } catch {
        // The API returns 404 for non-visible projects (don't leak existence);
        // 403 may also surface. Any failure gets the same friendly fallback.
        noAccess.value = true;
    } finally {
        loading.value = false;
    }
}

// Re-run when the slug changes (a rename on Settings), not only on mount.
watch(() => props.slug, load, { immediate: true });
</script>

<template>
    <section class="project-detail">
        <!-- The header row shows on every state; the identity only once the
             project has loaded and is visible. -->
        <AppHeader>
            <template v-if="!loading && !noAccess && project">
                <h1 class="app-header__title">{{ project.name }}</h1>
                <!-- The dot is the only status indicator, so it names itself
                     instead of leaning on a label beside it. -->
                <span
                    :class="['status-dot', `status-dot--${project.status}`]"
                    role="img"
                    :aria-label="project.status"
                    :title="project.status"
                ></span>
                <!-- The viewer's own role on this project, so read-only
                     surfaces (settings, backlog) are self-explanatory. -->
                <span
                    v-if="project.role"
                    class="badge"
                    :title="`Your role on this project: ${roleLabel(project.role)}`"
                >{{ roleLabel(project.role) }}</span>
            </template>
        </AppHeader>

        <p v-if="loading" class="projects-overview__status">Loading project…</p>

        <div v-else-if="noAccess || !project" class="project-detail__no-access">
            <h1 class="project-detail__heading">No access</h1>
            <p>You don't have access to this project, or it doesn't exist.</p>
        </div>

        <template v-else>
            <nav class="tabs" aria-label="Project">
                <router-link
                    v-for="item in menu"
                    :key="item.key"
                    :to="linkTo(item)"
                    class="tabs__tab"
                    :class="{ 'tabs__tab--active': activeMenu === item.key }"
                    :aria-current="activeMenu === item.key ? 'page' : null"
                >{{ item.label }}</router-link>
            </nav>

            <!-- Keyed by path so moving between two stories (or sprints) remounts
                 the page and loads the new record. -->
            <router-view :key="$route.path" />
        </template>
    </section>
</template>
