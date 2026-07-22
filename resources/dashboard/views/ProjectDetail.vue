<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ApiError } from '../api.js';
import { useProjectsStore } from '../stores/projects.js';
import { roleLabel } from '../roles.js';
import StoryList from '../components/StoryList.vue';
import SprintList from '../components/SprintList.vue';
import SubmissionList from '../components/SubmissionList.vue';
import ProjectModal from '../components/ProjectModal.vue';

const props = defineProps({
    slug: { type: String, required: true },
});

const router = useRouter();
const projectsStore = useProjectsStore();

const loading = ref(true);
const noAccess = ref(false);
const project = ref(null);
const showSettings = ref(false);

// The header readout shows goals if present, otherwise priorities.
const framing = computed(() => project.value?.goals || project.value?.priorities || '');

function onProjectSaved(updated) {
    project.value = updated;
    // The slug is this view's route key; if it changed, move to the new URL so
    // the address bar and the slug-keyed child lists stay in sync.
    if (updated.slug !== props.slug) {
        router.replace(`/projects/${updated.slug}`);
    }
}

async function load() {
    loading.value = true;
    noAccess.value = false;
    try {
        // Use the project already in the store (e.g. from the Overview list);
        // only hit the API when this is a cold deep-link the store hasn't seen.
        project.value = projectsStore.find(props.slug) ?? await projectsStore.fetchOne(props.slug);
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
</script>

<template>
    <section class="project-detail">
        <p v-if="loading" class="projects-overview__status">Loading project…</p>

        <div v-else-if="noAccess" class="project-detail__no-access">
            <h1 class="project-detail__heading">No access</h1>
            <p>You don't have access to this project, or it doesn't exist.</p>
        </div>

        <template v-else-if="project">
            <header class="project-detail__header">
                <!-- Two columns mirroring the section board below: the name on
                     the left, a column-wide framing card on the right. -->
                <div class="project-detail__title-row">
                    <div class="project-detail__identity">
                        <h1 class="project-detail__heading">{{ project.name }}</h1>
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
                    </div>

                    <!-- Column-wide framing readout, opposite the name. Read-only:
                         it is a bounded, single-line excerpt of goals/priorities
                         (long prose clamps rather than stretching the masthead, and
                         the empty state holds the same slot so header height never
                         shifts). The gear sits inside the card and opens settings. -->
                    <div class="card project-detail__framing">
                        <span v-if="framing" class="project-detail__framing-text">{{ framing }}</span>
                        <span v-else class="project-detail__framing-empty">No goals or priorities yet</span>

                        <button
                            type="button"
                            class="btn project-detail__framing-gear"
                            aria-label="Project settings"
                            title="Project settings"
                            @click="showSettings = true"
                        >&#9881;</button>
                    </div>
                </div>
                <p class="project-detail__meta">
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

            <ProjectModal
                v-if="showSettings"
                :project="project"
                @saved="onProjectSaved"
                @close="showSettings = false"
            />

            <div class="project-detail__sections">
                <div class="project-detail__column project-detail__column--left">
                    <div data-section="submissions" class="project-detail__section card">
                        <h2 class="project-detail__section-title">Requests</h2>
                        <SubmissionList :slug="slug" />
                    </div>
                </div>

                <div class="project-detail__column project-detail__column--right">
                    <div data-section="stories" class="project-detail__section card">
                        <h2 class="project-detail__section-title">User stories</h2>
                        <StoryList :slug="slug" />
                    </div>
                    <div data-section="sprints" class="project-detail__section card">
                        <h2 class="project-detail__section-title">Sprints</h2>
                        <SprintList :slug="slug" />
                    </div>
                </div>
            </div>
        </template>
    </section>
</template>
