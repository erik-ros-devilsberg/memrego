<script setup>
import { computed, onMounted, ref } from 'vue';
import { apiGet } from '../api.js';
import { dateRange, daysLeft, timeAgo } from '../dates.js';
import { sprintStatusLabel } from '../sprintStatus.js';
import { STATUS_LABELS } from '../storyStatus.js';

// The project's Dashboard page: the numbers first, as tiles that each link to
// where you act, then the running sprint as a panel. The numbers are counted by
// the API (`/summary`), never from full lists here.
const props = defineProps({
    slug: { type: String, required: true },
});

const summary = ref(null);
const loading = ref(true);
const error = ref(null);

async function load() {
    loading.value = true;
    error.value = null;
    try {
        summary.value = (await apiGet(`/api/projects/${props.slug}/summary`)).data;
    } catch (e) {
        error.value = e;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

const plural = (count, word) => `${count} ${word}${count === 1 ? '' : 's'}`;
const base = computed(() => `/projects/${props.slug}`);

// A tile asks for attention only when there is something to do and the viewer
// is the one who decides it.
const tiles = computed(() => {
    const { requests, backlog, sprints } = summary.value;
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
        {
            label: 'Sprints waiting for you',
            value: sprints.to_approve + sprints.in_review,
            meta: `${sprints.to_approve} to approve · ${sprints.in_review} in review`,
            to: `${base.value}/sprints`,
            attention: sprints.can_decide && sprints.to_approve + sprints.in_review > 0,
        },
    ];
});

const sprint = computed(() => summary.value?.running_sprint ?? null);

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
            label: 'Criteria met',
            part: s.criteria.met,
            total: s.criteria.total,
            noun: 'criteria met',
            meta: `${s.criteria.total - s.criteria.met} still open`,
        },
        {
            label: 'Stories accepted',
            part: s.stories_accepted,
            total: storiesTotal,
            noun: 'stories accepted',
            meta: `${storiesTotal - s.stories_accepted} waiting for acceptance`,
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
    <div data-section="dashboard">
        <p v-if="loading" class="row__meta">Loading…</p>
        <p v-else-if="error" class="row__meta">
            Could not load the dashboard.
            <button type="button" class="btn" @click="load">Retry</button>
        </p>

        <template v-else>
            <div class="stats dashboard__stats">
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

            <section v-if="sprint" class="card" aria-label="Running sprint">
                <div class="panel-head">
                    <h2 class="page-bar__title">{{ sprint.name }}</h2>
                    <span class="badge">{{ sprintStatusLabel(sprint.status) }}</span>
                    <span v-if="sprintWhen" class="row__meta">{{ sprintWhen }}</span>
                    <router-link class="btn panel-head__end" :to="`${base}/sprints/${sprint.slug}`">Open sprint</router-link>
                </div>

                <div class="stats dashboard__stats">
                    <div v-for="p in progress" :key="p.label" class="stat stat--tile">
                        <span class="stat__label">{{ p.label }}</span>
                        <span class="stat__value">{{ p.part }} / {{ p.total }}</span>
                        <div class="progress" role="img" :aria-label="`${p.part} of ${p.total} ${p.noun}`">
                            <div class="progress__fill" :style="{ width: `${percent(p.part, p.total)}%` }"></div>
                        </div>
                        <span class="stat__meta">{{ p.meta }}</span>
                    </div>
                </div>

                <ul v-if="sprint.stories.length" class="rows">
                    <li v-for="story in sprint.stories" :key="story.slug" class="row">
                        <router-link class="row__title" :to="`${base}/stories/${story.slug}`">{{ story.title }}</router-link>
                        <span v-if="story.status === 'done'" class="badge">Accepted</span>
                        <span v-else class="row__status">{{ STATUS_LABELS[story.status] ?? story.status }}</span>
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
