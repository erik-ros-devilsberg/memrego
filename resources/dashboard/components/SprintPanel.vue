<script setup>
import { computed, onMounted, ref } from 'vue';
import { dateRange, daysLeft, shortDate } from '../dates.js';
import { sprintStatusLabel } from '../sprintStatus.js';
import { useSprintsStore } from '../stores/sprints.js';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import { storyPill } from '../storyStatus.js';
import SprintCloseDialog from './SprintCloseDialog.vue';

// The selected sprint on the Sprints page: what it is and what it needs from
// you, changing with its status. Proposed shows the plan and Approve; a started
// sprint its progress; one in review Sign off; a done one what it delivered.
// "Open sprint" always leads to the full page with the board.
const props = defineProps({
    slug: { type: String, required: true },
    sprintSlug: { type: String, required: true },
});

const emit = defineEmits(['changed']);

const sprintsStore = useSprintsStore();
const workPackagesStore = useWorkPackagesStore();

const sprint = ref(null);
const loading = ref(true);
const error = ref(false);

onMounted(async () => {
    try {
        sprint.value = await sprintsStore.fetchOne(props.slug, props.sprintSlug);
    } catch {
        error.value = true;
    } finally {
        loading.value = false;
    }
});

const status = computed(() => sprint.value?.status);
const pill = computed(() => {
    const label = sprintStatusLabel(status.value);
    return label.charAt(0).toUpperCase() + label.slice(1);
});
const can = computed(() => sprint.value?.can ?? {});
const stories = computed(() => sprint.value?.stories ?? []);
const delivered = computed(() => stories.value.filter((s) => s.status === 'done'));
const criteria = computed(() => sprint.value?.acceptance_criteria ?? []);
const met = computed(() => criteria.value.filter((c) => c.done).length);
const packages = computed(() => sprint.value?.work_packages_count ?? 0);
const packagesDone = computed(() => sprint.value?.work_packages_done_count ?? 0);
const percent = computed(() => (packages.value ? Math.round((packagesDone.value / packages.value) * 100) : 0));
const started = computed(() => ['approved', 'in_progress', 'review'].includes(status.value));

// The line under the title: pill, dates, then what fits the status.
const facts = computed(() => {
    const s = sprint.value;
    const when = dateRange(s.start_date, s.end_date);
    const extra = {
        proposed: s.shaped_by_name ? `shaped by ${s.shaped_by_name}` : '',
        approved: daysLeft(s.end_date),
        in_progress: daysLeft(s.end_date),
        review: 'waiting for sign-off',
        done: s.closed_by_name ? `signed off by ${s.closed_by_name}` : '',
    }[s.status] ?? '';
    return [s.status === 'done' && s.closed_at ? shortDate(s.closed_at) : when, extra].filter(Boolean).join(' · ');
});

const acting = ref(false);
const actionError = ref(null);

async function approve() {
    acting.value = true;
    actionError.value = null;
    try {
        sprint.value = await sprintsStore.transition(props.slug, props.sprintSlug, 'approve');
        emit('changed', sprint.value);
    } catch {
        actionError.value = 'Could not approve the sprint. Please try again.';
    } finally {
        acting.value = false;
    }
}

// Sign off is closing: the dialog asks what happens to each unfinished item,
// so it needs the open sprints and the work packages first.
const closing = ref(false);
const closeError = ref(null);
const openSprints = computed(() => sprintsStore.for(props.slug).sprints.filter(
    (s) => s.slug !== props.sprintSlug && ['proposed', 'approved', 'in_progress', 'review'].includes(s.status),
));
const workPackages = computed(() => workPackagesStore.for(props.slug, props.sprintSlug).items);

async function startSignOff() {
    closeError.value = null;
    await Promise.all([
        sprintsStore.load(props.slug),
        workPackagesStore.load(props.slug, props.sprintSlug),
    ]);
    closing.value = true;
}

async function signOff(choices) {
    acting.value = true;
    closeError.value = null;
    try {
        sprint.value = await sprintsStore.transition(props.slug, props.sprintSlug, 'close', choices);
        closing.value = false;
        emit('changed', sprint.value);
    } catch {
        closeError.value = 'Could not sign off the sprint. Please try again.';
    } finally {
        acting.value = false;
    }
}
</script>

<template>
    <p v-if="loading" class="card row__meta">Loading sprint…</p>
    <p v-else-if="error" class="card row__meta">Could not load this sprint.</p>

    <section v-else class="card sprint-panel" aria-label="Selected sprint">
        <h2 class="page-bar__title">{{ sprint.name }}</h2>
        <p class="row__meta"><span class="badge">{{ pill }}</span> · {{ facts }}</p>
        <p v-if="sprint.goal" class="prose">{{ sprint.goal }}</p>

        <div v-if="started" class="stat sprint-panel__progress">
            <span class="row__meta">
                {{ packagesDone }} of {{ packages }} work packages done · {{ met }} of {{ criteria.length }} criteria met
            </span>
            <div
                class="progress"
                role="progressbar"
                aria-label="Work packages done"
                :aria-valuenow="percent"
                aria-valuemin="0"
                aria-valuemax="100"
            >
                <div class="progress__fill" :style="{ width: `${percent}%` }"></div>
            </div>
        </div>

        <template v-if="status === 'done'">
            <h3 class="project-detail__section-title">Delivered</h3>
            <ul v-if="delivered.length" class="rows rows--plain">
                <li v-for="story in delivered" :key="story.slug" class="row">
                    <router-link class="row__title" :to="`/projects/${slug}/stories/${story.slug}`">{{ story.title }}</router-link>
                </li>
            </ul>
            <p v-else class="row__meta">No stories were accepted.</p>
        </template>
        <template v-else>
            <h3 class="project-detail__section-title">Stories · {{ stories.length }}</h3>
            <ul v-if="stories.length" class="rows rows--plain">
                <li v-for="story in stories" :key="story.slug" class="row">
                    <router-link class="row__title" :to="`/projects/${slug}/stories/${story.slug}`">{{ story.title }}</router-link>
                    <span v-if="status !== 'proposed'" :class="story.status === 'done' ? 'badge' : 'row__meta'">{{ storyPill(story.status) }}</span>
                </li>
            </ul>
            <p v-if="status === 'proposed'" class="row__meta">
                {{ criteria.length }} acceptance criteria · {{ packages }} work packages planned
            </p>
        </template>

        <p v-if="actionError" class="field__error" role="alert">{{ actionError }}</p>
        <div class="action-group">
            <div class="segmented">
                <router-link
                    :class="['btn', { 'btn--primary': status === 'in_progress' || status === 'approved' }]"
                    :to="`/projects/${slug}/sprints/${sprint.slug}`"
                >Open sprint</router-link>
                <button v-if="status === 'proposed' && can.approve" type="button" class="btn btn--primary" :disabled="acting" @click="approve">Approve</button>
                <button v-if="status === 'review' && can.close" type="button" class="btn btn--primary" :disabled="acting" @click="startSignOff">Sign off</button>
            </div>
        </div>

        <SprintCloseDialog
            v-if="closing"
            :sprint="sprint"
            :work-packages="workPackages"
            :open-sprints="openSprints"
            :busy="acting"
            :error="closeError"
            @confirm="signOff"
            @cancel="closing = false"
        />
    </section>
</template>
