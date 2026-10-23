<script setup>
import { computed, onMounted } from 'vue';
import { useSummaryStore } from '../stores/summary.js';
import { useSubmissionsStore } from '../../requests/stores/submissions.js';
import { dateRange, daysLeft, timeAgo } from '../../../shared/dates.js';
import { sprintStatusLabel } from '../../sprints/sprintStatus.js';

// The project's Dashboard page: the numbers first, as tiles that each link to
// where you act, then the running sprint as a panel. The request numbers are
// getters over the requests store, so a change to a request shows at once; the
// others are counted by the API (`/summary`), which the summary store loads
// once for the project (ProjectDetail), so the page shows at once.
const props = defineProps({
    slug: { type: String, required: true },
});

const summaryStore = useSummaryStore();
const requestsStore = useSubmissionsStore();
const bucket = summaryStore.for(props.slug);
const summary = computed(() => bucket.data);
const loading = computed(() => !bucket.loaded && !bucket.error);
const error = computed(() => bucket.error);

onMounted(() => summaryStore.load(props.slug));

const plural = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;
const base = computed(() => `/projects/${props.slug}`);

// A tile asks for attention only when there is something to do and the viewer
// is the one who decides it. A stakeholder's summary has no `sprints` (and no
// running sprint), so they get no sprint tile or panel.
const tiles = computed(() => {
    const { backlog, sprints } = summary.value;
    const requests = { ...requestsStore.numbers, can_triage: summary.value.requests?.can_triage === true };
    const decideMeta = [plural(requests.bugs, 'bug'), plural(requests.features, 'feature')];
    if (requests.oldest_at) {
        decideMeta.push(`oldest ${timeAgo(requests.oldest_at).replace(/ ago$/, '')}`);
    }
    return [
        {
            label: 'Requests to decide',
            value: requests.to_decide,
            meta: decideMeta.join(' · '),
            to: `${base.value}/requests?status=new`,
            attention: requests.can_triage && requests.to_decide > 0,
        },
        {
            label: 'Requests in progress',
            value: requests.in_progress,
            meta: `${requests.done_this_week} done this week`,
            to: `${base.value}/requests`,
            attention: false,
        },
        {
            label: 'Backlog',
            value: backlog,
            meta: 'stories not yet planned',
            to: `${base.value}/stories?status=backlog`,
            attention: false,
        },
        sprints && {
            label: 'Sprints waiting for you',
            value: sprints.to_approve + sprints.in_review,
            meta: `${sprints.to_approve} to approve · ${sprints.in_review} in review`,
            to: `${base.value}/sprints`,
            attention: sprints.can_decide && sprints.to_approve + sprints.in_review > 0,
        },
    ].filter(Boolean);
});

const sprint = computed(() => summary.value?.running_sprint ?? null);

// A story in the running sprint says where it stands: accepted, ready for the
// product owner (all its work packages done), or how far its work is. What
// needs the viewer comes first and what is finished last; the rest keep the
// API's title order.
function standing(story) {
    const { total, done, in_progress: inProgress } = story.work_packages;
    if (story.status === 'done') return { rank: 2, ready: false, standing: 'Accepted' };
    if (total === 0) return { rank: 1, ready: false, standing: 'No work packages' };
    if (done === total) return { rank: 0, ready: true, standing: 'Ready for acceptance' };
    const count = `${done} of ${total} work packages done`;
    return { rank: 1, ready: false, standing: inProgress > 0 ? `${count} · ${inProgress} in progress` : count };
}

const stories = computed(() =>
    (sprint.value?.stories ?? [])
        .map((story) => ({ ...story, ...standing(story) }))
        .sort((a, b) => a.rank - b.rank),
);

const percent = (part, total) => (total > 0 ? Math.round((part / total) * 100) : 0);

const progress = computed(() => {
    const s = sprint.value;
    const packages = s.work_packages;
    const storiesTotal = s.stories.length;
    return [
        {
            label: 'Work packages done',
            part: packages.done,
            total: packages.total,
            noun: 'work packages done',
            meta: `${packages.in_progress} in progress · ${packages.open} open`,
        },
        {
            label: 'Stories accepted',
            part: s.stories_accepted,
            total: storiesTotal,
            noun: 'stories accepted',
            meta: `${stories.value.filter((story) => story.ready).length} ready for acceptance`,
        },
    ];
});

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
            <button type="button" class="btn" @click="summaryStore.load(slug, { force: true })">Retry</button>
        </p>

        <template v-else>
            <div class="stats">
                <router-link
                    v-for="t in tiles"
                    :key="t.label"
                    :to="t.to"
                    :class="['stat', 'stat--tile', { 'stat--attention': t.attention }]"
                    data-stat
                    :data-attention="String(t.attention)"
                >
                    <span class="stat__label">{{ t.label }}</span>
                    <span class="stat__value">{{ t.value }}</span>
                    <span class="stat__meta">{{ t.meta }}</span>
                </router-link>
            </div>

            <section v-if="sprint" class="card stack" aria-label="Running sprint">
                <div class="panel-head">
                    <h2 class="page-bar__title">{{ sprint.name }}</h2>
                    <span class="badge">{{ sprintStatusLabel(sprint.status) }}</span>
                    <span v-if="sprintWhen" class="row__meta">{{ sprintWhen }}</span>
                    <router-link class="btn panel-head__end" :to="`${base}/sprints/${sprint.slug}`">Open sprint</router-link>
                </div>

                <div class="stats">
                    <div v-for="p in progress" :key="p.label" class="stat stat--tile">
                        <span class="stat__label">{{ p.label }}</span>
                        <span class="stat__value">{{ p.part }} / {{ p.total }}</span>
                        <div class="progress progress--thin" role="img" :aria-label="`${p.part} of ${p.total} ${p.noun}`">
                            <div class="progress__fill" :style="{ width: `${percent(p.part, p.total)}%` }"></div>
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
