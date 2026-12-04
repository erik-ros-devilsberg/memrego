<script setup>
import { computed, onMounted, reactive } from 'vue';
import { storeToRefs } from 'pinia';
import { useProjectsStore } from '../stores/projects.js';
import { useUpcomingMilestonesStore } from '../../roadmaps/stores/upcomingMilestones.js';
import { dayDate } from '../../../shared/dates.js';
import AppHeader from '../../../shared/components/AppHeader.vue';

// The grid reads the projects store's active projects, the same source the
// header's project switcher uses, so a change anywhere shows here at once. The
// busiest come first: most open requests plus open stories (the row's active
// counts), then by name. Archived projects sit behind one Archived card at the
// end. Each card says where the project stands: its counts and the running
// work's bar, which the project rows carry; coming back here refetches them
// behind the cards. Beside them, in the right-hand column, the milestones not
// yet reached, earliest first and undated last, a past-due one marked (under
// the cards when there is no room). The filter above the cards narrows them by
// name as you type, case ignored. Where the milestones would go under the
// cards, tabs above both choose which of the two shows (layout.css); the
// Milestones tab says so when none is coming up.
const projectsStore = useProjectsStore();
const { archived, error, loaded } = storeToRefs(projectsStore);
const openWork = ({ counts }) => counts.requests + counts.stories;
const projects = computed(() => [...projectsStore.active].sort((a, b) => openWork(b) - openWork(a)));

const state = reactive({ filter: '', tab: 'projects' });
const shown = computed(() => {
    const needle = state.filter.trim().toLowerCase();
    return needle ? projects.value.filter((p) => p.name.toLowerCase().includes(needle)) : projects.value;
});

const milestonesStore = useUpcomingMilestonesStore();

function load() {
    milestonesStore.load();
    return projectsStore.load({ force: true });
}

onMounted(load);

const count = (n, one, many) => `${n} ${n === 1 ? one : many}`;
const standing = ({ counts }) => [
    count(counts.requests, 'request', 'requests'),
    count(counts.stories, 'story', 'stories'),
    count(counts.sprints, 'sprint', 'sprints'),
].join(' · ');
const share = (part, total) => (total ? Math.round((part / total) * 100) : 0);

</script>

<template>
    <!-- The switcher reads "Overview", so the page heading is for screen
         readers only, as on project pages. -->
    <AppHeader>
        <h1 class="visually-hidden">Projects</h1>
    </AppHeader>

    <div :class="['with-aside', { 'with-aside--side': state.tab === 'milestones' }]">
        <nav class="tabs with-aside__tabs" role="tablist" aria-label="Projects or milestones">
            <button
                v-for="tab in [{ key: 'projects', label: 'Projects' }, { key: 'milestones', label: 'Milestones' }]"
                :key="tab.key"
                type="button"
                role="tab"
                :class="['tabs__tab', { 'tabs__tab--active': state.tab === tab.key }]"
                :aria-selected="state.tab === tab.key ? 'true' : 'false'"
                @click="state.tab = tab.key"
            >{{ tab.label }}</button>
        </nav>
        <section class="list-page stack with-aside__main">

            <div v-if="error" class="field__error">
                <p>Could not load projects.</p>
                <button type="button" class="btn" @click="load">Retry</button>
            </div>

            <!-- Loading covers the first load: the shared store starts unloaded, so
                 show this until it resolves (or App has already filled it). -->
            <p v-else-if="!loaded" class="row__meta">Loading projects…</p>

            <p v-else-if="projects.length === 0 && archived.length === 0" class="row__meta">
                No projects visible. An admin must attach your account to a project before it appears here.
            </p>

            <template v-else>
                <div v-if="projects.length" class="page-bar">
                    <input
                        v-model="state.filter"
                        class="field__input field__input--compact page-bar__fill"
                        type="search"
                        placeholder="Filter projects"
                        aria-label="Filter projects"
                    />
                </div>
                <p v-if="projects.length && shown.length === 0" class="row__meta">No projects match.</p>

                <div class="projects-overview__grid">
                    <router-link
                        v-for="project in shown"
                        :key="project.id"
                        class="card card--link"
                        :to="`/projects/${project.slug}`"
                    >
                        <h3 class="card__title">{{ project.name }}</h3>
                        <p class="card__slug">{{ project.slug }}</p>
                        <p v-if="project.description" class="card__description">
                            {{ project.description }}
                        </p>
                        <p class="card__description">{{ standing(project) }}</p>
                        <span
                            class="progress progress--thin"
                            role="progressbar"
                            aria-label="Work packages done in the running sprints"
                            :aria-valuenow="share(project.work.done, project.work.total)"
                            aria-valuemin="0"
                            aria-valuemax="100"
                        >
                            <span class="progress__fill" :style="{ width: `${share(project.work.done, project.work.total)}%` }"></span>
                            <span v-if="project.work.in_progress" class="progress__fill progress__fill--claimed" :style="{ width: `${share(project.work.in_progress, project.work.total)}%` }"></span>
                        </span>
                    </router-link>
                    <router-link v-if="archived.length" class="card card--link" to="/archived">
                        <h3 class="card__title">Archived</h3>
                        <p class="card__description">{{ archived.length === 1 ? '1 project' : `${archived.length} projects` }}</p>
                    </router-link>
                </div>
            </template>
        </section>

        <aside v-if="milestonesStore.items.length || state.tab === 'milestones'" class="card with-aside__side" aria-label="Upcoming milestones" data-milestones>
            <h2 class="section-title">Upcoming milestones</h2>
            <p v-if="milestonesStore.items.length === 0" class="row__meta">No upcoming milestones.</p>
            <ul class="rows">
                <li v-for="milestone in milestonesStore.items" :key="milestone.id">
                    <router-link class="row row--link" :to="`/projects/${milestone.project.slug}/roadmaps?roadmap=${milestone.roadmap.id}`">
                        <span class="row__main">
                            <span class="row__title">{{ milestone.title }}</span>
                            <span class="row__meta">{{ [dayDate(milestone.target_date), milestone.project.name].filter(Boolean).join(' · ') }}</span>
                        </span>
                        <span v-if="milestone.overdue" class="badge badge--alarm">Past due</span>
                    </router-link>
                </li>
            </ul>
        </aside>
    </div>
</template>
