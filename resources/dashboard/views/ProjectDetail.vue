<script setup>
import { computed, onMounted, ref } from 'vue';
import { apiGet, ApiError } from '../api.js';
import StoryList from '../components/StoryList.vue';
import SprintList from '../components/SprintList.vue';
import SubmissionList from '../components/SubmissionList.vue';

const props = defineProps({
    slug: { type: String, required: true },
});

// Default slot order. Goals is still a placeholder (story 14); stories, sprints,
// and submissions (intake) are live.
const DEFAULT_SECTIONS = ['goals', 'stories', 'sprints', 'submissions'];
const SECTION_META = {
    goals: { title: 'Goals & priorities', empty: 'No goals or priorities yet.' },
    stories: { title: 'User stories', empty: 'No user stories yet.' },
    sprints: { title: 'Sprints', empty: 'No sprints yet.' },
    submissions: { title: 'Requests', empty: 'No requests yet.' },
};

const loading = ref(true);
const noAccess = ref(false);
const project = ref(null);

async function load() {
    loading.value = true;
    noAccess.value = false;
    try {
        const payload = await apiGet(`/api/projects/${props.slug}`);
        project.value = payload.data;
    } catch (e) {
        // The API returns 404 for non-visible projects (don't leak existence);
        // 403 may also surface. Both mean "no access" to the user.
        if (e instanceof ApiError && (e.status === 404 || e.status === 403)) {
            noAccess.value = true;
        } else {
            noAccess.value = true; // any failure → safe, friendly fallback
        }
    } finally {
        loading.value = false;
    }
}

onMounted(load);

// Resolve which sections to show, in which order, from project.config.
const sections = computed(() => {
    const configured = project.value?.config?.dashboard_sections;
    const order = Array.isArray(configured) && configured.length > 0 ? configured : DEFAULT_SECTIONS;
    return order
        .filter((key) => SECTION_META[key])
        .map((key) => ({ key, ...SECTION_META[key] }));
});
</script>

<template>
    <section class="project-detail">
        <router-link class="project-detail__back" to="/">← Back to projects</router-link>

        <p v-if="loading" class="projects-overview__status">Loading project…</p>

        <div v-else-if="noAccess" class="project-detail__no-access">
            <h1 class="project-detail__heading">No access</h1>
            <p>You don't have access to this project, or it doesn't exist.</p>
        </div>

        <template v-else-if="project">
            <header class="project-detail__header">
                <div class="project-detail__title-row">
                    <h1 class="project-detail__heading">{{ project.name }}</h1>
                </div>
                <p class="project-detail__meta">
                    <span :class="['status-dot', `status-dot--${project.status}`]" aria-hidden="true"></span>
                    <span class="project-detail__status-label">{{ project.status }}</span>
                    <a
                        v-if="project.repo_url"
                        class="project-detail__repo"
                        :href="project.repo_url"
                        target="_blank"
                        rel="noopener"
                    >repo ↗</a>
                </p>
                <p v-if="project.description" class="project-detail__description">
                    {{ project.description }}
                </p>
            </header>

            <!-- Sections flow into balanced columns (CSS multicol) while keeping
                 their config-driven DOM order. -->
            <div class="project-detail__sections">
                <div
                    v-for="section in sections"
                    :key="section.key"
                    :data-section="section.key"
                    class="project-detail__section card"
                >
                    <h2 class="project-detail__section-title">{{ section.title }}</h2>
                    <!-- Stories and sprints are live; goals (14) remains a placeholder. -->
                    <StoryList v-if="section.key === 'stories'" :slug="slug" />
                    <SprintList v-else-if="section.key === 'sprints'" :slug="slug" />
                    <SubmissionList v-else-if="section.key === 'submissions'" :slug="slug" />
                    <p v-else class="project-detail__section-empty">{{ section.empty }}</p>
                </div>
            </div>
        </template>
    </section>
</template>
