<script setup>
import { computed } from 'vue';
import { useProjectsStore } from '../stores/projects.js';
import { useSubmissionsStore } from '../../requests/stores/submissions.js';
import { useStoriesStore } from '../../stories/stores/stories.js';
import { useSprintsStore } from '../../sprints/stores/sprints.js';
import { useWorkPackagesStore } from '../../sprints/stores/workPackages.js';
import { dateRange, daysLeft, timeAgo } from '../../../shared/dates.js';
import { sprintStatusLabel } from '../../sprints/sprintStatus.js';

// The project's Dashboard page: the numbers first, as tiles that each link to
// where you act, then the running sprint as a panel. Everything is a getter
// over the stores the project layout loads (the requests, the stories, the
// sprints and the running sprint's work packages), so a change to any of them,
// one's own or pushed, shows at once and the page fetches nothing.
const props = defineProps({
    slug: { type: String, required: true },
});

const projectsStore = useProjectsStore();
const requestsStore = useSubmissionsStore();
const storiesStore = useStoriesStore();
const sprintsStore = useSprintsStore();
const workPackagesStore = useWorkPackagesStore();

const project = computed(() => projectsStore.find(props.slug));
// A stakeholder sees no sprints: no sprint tile, no running-sprint panel.
const seesSprints = computed(() => project.value?.can?.view_sprints === true);
// Who decides (a product owner or admin) is who may edit the project.
const decides = computed(() => project.value?.can?.update === true);

const lists = computed(() => [requestsStore, storiesStore, ...(seesSprints.value ? [sprintsStore] : [])]);
const loading = computed(() => lists.value.some((store) => !store.loaded && !store.error));
const error = computed(() => lists.value.some((store) => store.error));

function retry() {
    lists.value.filter((store) => store.error).forEach((store) => store.load(props.slug));
}

const plural = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;
const base = computed(() => `/projects/${props.slug}`);

const backlog = computed(() => storiesStore.items.filter((s) => ['backlog', 'shaping', 'ready'].includes(s.status)).length);
const waiting = computed(() => ({
    to_approve: sprintsStore.items.filter((s) => s.status === 'proposed').length,
    in_review: sprintsStore.items.filter((s) => s.status === 'review').length,
}));

// A tile asks for attention only when there is something to do and the viewer
// is the one who decides it.
const tiles = computed(() => {
    const requests = requestsStore.numbers;
    const decideMeta = [plural(requests.bugs, 'bug'), plural(requests.features, 'feature')];
    if (requests.oldest_at) {
        decideMeta.push(`oldest ${timeAgo(requests.oldest_at).replace(/ ago$/, '')}`);
    }
    return [
        {
            key: 'decide',
            label: 'Requests to decide',
            value: requests.to_decide,
            meta: decideMeta.join(' · '),
            to: `${base.value}/requests?status=new`,
            attention: decides.value && requests.to_decide > 0,
        },
        {
            key: 'in-progress',
            label: 'Requests in progress',
            value: requests.in_progress,
            meta: `${requests.done_this_week} done this week`,
            to: `${base.value}/requests`,
            attention: false,
        },
        {
            key: 'backlog',
            label: 'Backlog',
            value: backlog.value,
            meta: 'stories not yet planned',
            to: `${base.value}/stories?status=backlog`,
            attention: false,
        },
        seesSprints.value && {
            key: 'waiting',
            label: 'Sprints waiting for you',
            value: waiting.value.to_approve + waiting.value.in_review,
            meta: `${waiting.value.to_approve} to approve · ${waiting.value.in_review} in review`,
            to: `${base.value}/sprints`,
            attention: decides.value && waiting.value.to_approve + waiting.value.in_review > 0,
        },
    ].filter(Boolean);
});

const sprint = computed(() => (seesSprints.value ? sprintsStore.running : null));

// The running sprint's work packages (loaded by the project layout), counted
// by status, and each story's own.
const count = (packages) => ({
    total: packages.length,
    done: packages.filter((w) => w.status === 'done').length,
    in_progress: packages.filter((w) => w.status === 'in_progress').length,
    open: packages.filter((w) => w.status === 'open').length,
});
const packages = computed(() => (sprint.value ? workPackagesStore.forSprint(sprint.value.id) : []));
const packageCounts = computed(() => count(packages.value));

// A story in the running sprint says where it stands: accepted, ready for the
// product owner (all its work packages done), or how far its work is. What
// needs the viewer comes first and what is finished last; the rest by title.
function standing(story, work) {
    const { total, done, in_progress: inProgress } = work;
    if (story.status === 'done') return { rank: 2, ready: false, standing: 'Accepted' };
    if (total === 0) return { rank: 1, ready: false, standing: 'No work packages' };
    if (done === total) return { rank: 0, ready: true, standing: 'Ready for acceptance' };
    const text = `${done} of ${total} work packages done`;
    return { rank: 1, ready: false, standing: inProgress > 0 ? `${text} · ${inProgress} in progress` : text };
}

const stories = computed(() =>
    (sprint.value?.stories ?? [])
        .map(({ id }) => storiesStore.find(id))
        .filter(Boolean)
        .sort((a, b) => a.title.localeCompare(b.title))
        .map((story) => ({ ...story, ...standing(story, count(packages.value.filter((w) => w.user_story_id === story.id))) }))
        .sort((a, b) => a.rank - b.rank),
);

const percent = (part, total) => (total > 0 ? Math.round((part / total) * 100) : 0);

const progress = computed(() => [
    {
        label: 'Work packages done',
        part: packageCounts.value.done,
        claimed: packageCounts.value.in_progress,
        total: packageCounts.value.total,
        noun: 'work packages done',
        meta: `${packageCounts.value.in_progress} in progress · ${packageCounts.value.open} open`,
    },
    {
        label: 'Stories accepted',
        part: stories.value.filter((story) => story.status === 'done').length,
        claimed: 0,
        total: stories.value.length,
        noun: 'stories accepted',
        meta: `${stories.value.filter((story) => story.ready).length} ready for acceptance`,
    },
]);

const sprintWhen = computed(() =>
    [dateRange(sprint.value.start_date, sprint.value.end_date), daysLeft(sprint.value.end_date)]
        .filter(Boolean)
        .join(' · '),
);
</script>

<template>
    <div data-section="dashboard" class="stack">
        <p v-if="loading" class="row__meta">Loading…</p>
        <p v-else-if="error" class="row__meta">
            Could not load the dashboard.
            <button type="button" class="btn" data-action="retry" @click="retry">Retry</button>
        </p>

        <template v-else>
            <div class="stats">
                <router-link
                    v-for="t in tiles"
                    :key="t.key"
                    :to="t.to"
                    :class="['stat', 'stat--tile', { 'stat--attention': t.attention }]"
                    :data-stat="t.key"
                    :data-attention="String(t.attention)"
                >
                    <span class="stat__label">{{ t.label }}</span>
                    <span class="stat__value">{{ t.value }}</span>
                    <span class="stat__meta">{{ t.meta }}</span>
                </router-link>
            </div>

            <section v-if="sprint" class="card stack" aria-label="Running sprint" data-panel="running-sprint">
                <div class="panel-head">
                    <h2 class="page-bar__title">{{ sprint.name }}</h2>
                    <span class="badge">{{ sprintStatusLabel(sprint.status) }}</span>
                    <span class="row__meta"><span class="row__slug">{{ sprint.slug }}</span><template v-if="sprintWhen"> · {{ sprintWhen }}</template></span>
                    <router-link class="btn panel-head__end" data-action="open-sprint" :to="`${base}/sprints/${sprint.slug}`">Open sprint</router-link>
                </div>

                <div class="stats">
                    <div v-for="p in progress" :key="p.label" class="stat stat--tile">
                        <span class="stat__label">{{ p.label }}</span>
                        <span class="stat__value">{{ p.part }} / {{ p.total }}</span>
                        <div class="progress progress--thin" role="img" :aria-label="`${p.part} of ${p.total} ${p.noun}`">
                            <div class="progress__fill" :style="{ width: `${percent(p.part, p.total)}%` }"></div>
                            <div v-if="p.claimed" class="progress__fill progress__fill--claimed" :style="{ width: `${percent(p.claimed, p.total)}%` }"></div>
                        </div>
                        <span class="stat__meta">{{ p.meta }}</span>
                    </div>
                </div>

                <template v-if="stories.length">
                    <h3 class="section-title">Stories in this sprint</h3>
                    <ul class="rows" data-sprint-stories>
                        <li v-for="story in stories" :key="story.slug">
                            <router-link
                                :class="['row', 'row--stack', 'row--link', { 'row--ready': story.ready }]"
                                :to="`${base}/stories/${story.slug}`"
                            >
                                <span class="row__head"><span class="row__clamp">{{ story.title }}</span></span>
                                <span class="row__meta">{{ story.standing }}</span>
                            </router-link>
                        </li>
                    </ul>
                </template>
            </section>
        </template>
    </div>
</template>
