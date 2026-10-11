<script setup>
import { computed, onMounted, ref } from 'vue';
import { dateRange, daysLeft, shortDate } from '../../../shared/dates.js';
import { STARTED_STATUSES } from '../sprintStatus.js';
import { usePolling } from '../../../shared/polling.js';
import { useSprintsStore } from '../stores/sprints.js';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import { isReady, storyProgress } from '../../stories/storyStatus.js';
import SprintCloseDialog from './SprintCloseDialog.vue';
import StoryAccept from './StoryAccept.vue';

// The open sprint, folded out under its row on the Sprints page (which carries
// the name and pill): what it is and what it needs from you, changing with its
// status. Proposed shows the plan and Approve plan; a
// started sprint its progress; one ready for review Sign off; a done one what it
// delivered. The verbs match the sprint page. On a started sprint the product
// owner accepts each ready story right here, next to Sign off.
// "Open sprint" always leads to the full page with the board.
const props = defineProps({
    slug: { type: String, required: true },
    sprintSlug: { type: String, required: true },
});

const emit = defineEmits(['changed']);

const sprintsStore = useSprintsStore();
const workPackagesStore = useWorkPackagesStore();
const workPackages = workPackagesStore.for(props.slug, props.sprintSlug);

const sprint = ref(null);
const loading = ref(true);
const error = ref(false);

onMounted(async () => {
    try {
        sprint.value = await sprintsStore.fetchOne(props.slug, props.sprintSlug);
        if (started.value) await workPackagesStore.load(props.slug, props.sprintSlug);
    } catch {
        error.value = true;
    } finally {
        loading.value = false;
    }
});

// Live: the open sprint's progress and stories follow others' work.
usePolling(async () => {
    sprint.value = await sprintsStore.fetchOne(props.slug, props.sprintSlug);
    if (started.value) await workPackagesStore.load(props.slug, props.sprintSlug, { silent: true });
});

const status = computed(() => sprint.value?.status);
const can = computed(() => sprint.value?.can ?? {});
const stories = computed(() => sprint.value?.stories ?? []);
const delivered = computed(() => stories.value.filter((s) => s.status === 'done'));
const packages = computed(() => sprint.value?.work_packages_count ?? 0);
const packagesDone = computed(() => sprint.value?.work_packages_done_count ?? 0);
const percent = computed(() => (packages.value ? Math.round((packagesDone.value / packages.value) * 100) : 0));
const started = computed(() => STARTED_STATUSES.includes(status.value));
const canAccept = computed(() => started.value && can.value.close === true);
const acceptable = (story) => canAccept.value && isReady(story, workPackages.items);
// An accepted story keeps its button, reading Accepted, in place of its pill.
const accepted = (story) => canAccept.value && story.status === 'done';
const readySlugs = computed(() => stories.value.filter(acceptable).map((story) => story.slug));

// An accepted story shows Done in place; Sign off then no longer sends it back.
function onAccepted(accepted) {
    sprint.value = {
        ...sprint.value,
        stories: stories.value.map((s) => (s.slug === accepted.slug ? { ...s, status: accepted.status } : s)),
    };
}

// The facts line: dates, then what fits the status.
const facts = computed(() => {
    const s = sprint.value;
    const when = dateRange(s.start_date, s.end_date);
    const extra = {
        proposed: s.shaped_by_name ? `shaped by ${s.shaped_by_name}` : '',
        in_progress: daysLeft(s.end_date),
        review: 'ready for review',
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

// Sign off is closing: no choices. When a story would go back to the backlog
// the dialog shows which; with every story accepted it closes at once.
const closing = ref(false);
const closeError = ref(null);

function startSignOff() {
    closeError.value = null;
    actionError.value = null;
    if (stories.value.every((s) => s.status === 'done')) {
        signOff();
        return;
    }
    closing.value = true;
}

async function signOff() {
    acting.value = true;
    closeError.value = null;
    try {
        sprint.value = await sprintsStore.transition(props.slug, props.sprintSlug, 'close');
        closing.value = false;
        emit('changed', sprint.value);
    } catch {
        const message = 'Could not sign off the sprint. Please try again.';
        if (closing.value) {
            closeError.value = message;
        } else {
            actionError.value = message;
        }
    } finally {
        acting.value = false;
    }
}
</script>

<template>
    <p v-if="loading" class="row__meta">Loading sprint…</p>
    <p v-else-if="error" class="row__meta">Could not load this sprint.</p>

    <section v-else aria-label="Open sprint">
        <p class="row__meta">{{ facts }}</p>
        <p v-if="sprint.goal" class="prose">{{ sprint.goal }}</p>

        <div v-if="started" class="stat">
            <span class="row__meta">
                {{ packagesDone }} of {{ packages }} work packages done
            </span>
            <div
                :class="['progress', { 'progress--live': status === 'in_progress' }]"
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
            <h3 class="section-title">Delivered</h3>
            <ul v-if="delivered.length" class="rows rows--plain">
                <li v-for="story in delivered" :key="story.slug" class="row">
                    <span class="row__title">{{ story.title }}</span>
                </li>
            </ul>
            <p v-else class="row__meta">No stories were accepted.</p>
        </template>
        <template v-else>
            <h3 class="section-title">Stories · {{ stories.length }}</h3>
            <ul v-if="stories.length" class="rows rows--plain">
                <li v-for="story in stories" :key="story.slug" class="row">
                    <span class="row__title">{{ story.title }}</span>
                    <StoryAccept
                        v-if="acceptable(story) || accepted(story)"
                        :slug="slug"
                        :story="story"
                        :definition-of-done="sprint.definition_of_done ?? []"
                        @accepted="onAccepted"
                    />
                    <span v-if="status !== 'proposed' && !accepted(story)" class="badge badge--fixed">{{ storyProgress(story, workPackages.items) }}</span>
                </li>
            </ul>
            <p v-if="status === 'proposed'" class="row__meta">
                {{ packages }} work packages planned
            </p>
        </template>

        <p v-if="actionError" class="field__error" role="alert">{{ actionError }}</p>
        <div class="action-group">
            <div class="segmented">
                <router-link
                    :class="['btn', { 'btn--primary': status === 'in_progress' }]"
                    :to="`/projects/${slug}/sprints/${sprint.slug}`"
                >Open sprint</router-link>
                <button v-if="status === 'proposed' && can.approve" type="button" class="btn btn--primary" :disabled="acting" @click="approve">Approve plan</button>
                <button v-if="status === 'review' && can.close" type="button" class="btn btn--primary" :disabled="acting" @click="startSignOff">Sign off</button>
            </div>
        </div>

        <SprintCloseDialog
            v-if="closing"
            :slug="slug"
            :sprint="sprint"
            :ready-slugs="readySlugs"
            :definition-of-done="sprint.definition_of_done ?? []"
            :busy="acting"
            :error="closeError"
            @confirm="signOff"
            @cancel="closing = false"
            @accepted="onAccepted"
        />
    </section>
</template>
