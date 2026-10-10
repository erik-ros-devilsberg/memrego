<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ApiError } from '../api.js';
import { dateRange, shortDate, timebox } from '../dates.js';
import { STARTED_STATUSES, SPRINT_STEPS, sprintStatusLabel, sprintStep } from '../sprintStatus.js';
import { useSprintsStore } from '../stores/sprints.js';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import { isReady } from '../storyStatus.js';
import { usePolling } from '../polling.js';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import SprintBacklog from '../components/SprintBacklog.vue';
import SprintCloseDialog from '../components/SprintCloseDialog.vue';

// The sprint page, built around what a sprint is: one goal, a fixed timebox,
// the sprint backlog (the stories plus the work that delivers them), and once
// done the increment it delivered. The fields are edited in a modal; the goal
// and dates are fixed once the plan is approved (the API refuses a change).
const props = defineProps({
    slug: { type: String, required: true },
    sprintSlug: { type: String, required: true },
});

const router = useRouter();
const sprintsStore = useSprintsStore();
// The sprint backlog loads the work packages; the sign-off dialog reads which stories are ready.
const workPackagesStore = useWorkPackagesStore();
const workPackages = workPackagesStore.for(props.slug, props.sprintSlug);

const sprint = ref(null);
const loading = ref(true);
const noAccess = ref(false);

const form = reactive({ name: '', goal: '', start_date: '', end_date: '', risks: '' });
const errors = ref({});
const formError = ref(null);
const actionError = ref(null);
const submitting = ref(false);
const saved = ref(false);
const editing = ref(false);
const confirmingCancel = ref(false);
const closing = ref(false);
const closeError = ref(null);
const acting = ref(false);

function hydrate(data) {
    sprint.value = data;
    form.name = data.name ?? '';
    form.goal = data.goal ?? '';
    form.start_date = data.start_date ?? '';
    form.end_date = data.end_date ?? '';
    form.risks = data.risks ?? '';
}

async function load() {
    loading.value = true;
    noAccess.value = false;
    try {
        // Always fetch: only the show payload carries stories, outcomes and the Definition of Done.
        hydrate(await sprintsStore.fetchOne(props.slug, props.sprintSlug));
    } catch {
        // 404/403 (and any failure) collapse to a friendly no-access view.
        noAccess.value = true;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

// Live: others' changes show within about ten seconds. An open edit keeps its
// half-typed fields; only the page behind it refreshes.
usePolling(async () => {
    const data = await sprintsStore.fetchOne(props.slug, props.sprintSlug);
    if (editing.value) {
        sprint.value = data;
    } else {
        hydrate(data);
    }
    await workPackagesStore.load(props.slug, props.sprintSlug, { silent: true });
});

const status = computed(() => sprint.value?.status);
const can = computed(() => sprint.value?.can ?? {});
const started = computed(() => STARTED_STATUSES.includes(status.value));
const readySlugs = computed(() => (sprint.value?.stories ?? [])
    .filter((story) => isReady(story, workPackages.items))
    .map((story) => story.slug));
const pill = computed(() => {
    const label = sprintStatusLabel(status.value);
    return label.charAt(0).toUpperCase() + label.slice(1);
});
const step = computed(() => sprintStep(status.value));
const dates = computed(() => dateRange(sprint.value?.start_date, sprint.value?.end_date));
const time = computed(() => timebox(sprint.value?.start_date, sprint.value?.end_date));
// Overdue only means something while the timebox runs.
const over = computed(() => started.value && time.value?.over > 0);

function days(count) {
    return `${count} day${count === 1 ? '' : 's'}`;
}

const timeboxText = computed(() => {
    const t = time.value;
    if (!t || !['proposed', ...STARTED_STATUSES].includes(status.value)) {
        return '';
    }
    if (t.before) {
        return `Starts in ${days(t.before)}`;
    }
    if (over.value) {
        return `Day ${t.total} of ${t.total} · ${days(t.over)} over`;
    }
    return `Day ${t.day} of ${t.total} · ${t.left ? `${days(t.left)} left` : 'last day'}`;
});

// The actions, by phase and by what the viewer may do. One primary per phase:
// approving the plan while proposed, signing off once ready for review.
const actions = computed(() => ({
    approve: status.value === 'proposed' && can.value.approve,
    signOff: started.value && can.value.close,
    sendBack: status.value === 'review' && can.value.update,
    edit: can.value.update,
    cancel: ['proposed', 'in_progress'].includes(status.value) && can.value.cancel,
}));

// The increment of a done sprint: what was accepted and what went back. A sprint
// closed before outcomes were recorded falls back to the story's status.
const delivered = computed(() => (sprint.value?.stories ?? []).filter((s) => (s.outcome ?? (s.status === 'done' ? 'accepted' : 'returned')) === 'accepted'));
const returned = computed(() => (sprint.value?.stories ?? []).filter((s) => !delivered.value.includes(s)));

async function save() {
    submitting.value = true;
    saved.value = false;
    errors.value = {};
    formError.value = null;
    try {
        const body = { name: form.name };
        // A started sprint's goal and dates are fixed: leave them out. An empty
        // date (an old, undated sprint) is left out too; the API refuses to clear one.
        if (!started.value) {
            body.goal = form.goal;
            if (form.start_date) body.start_date = form.start_date;
            if (form.end_date) body.end_date = form.end_date;
        }
        body.risks = form.risks;
        hydrate(await sprintsStore.update(props.slug, props.sprintSlug, body));
        saved.value = true;
        editing.value = false;
    } catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.body?.errors) {
            errors.value = e.body.errors;
        } else {
            formError.value = 'Could not save the sprint. Please try again.';
        }
    } finally {
        submitting.value = false;
    }
}

// Every write goes through the store so the sprints list follows.
async function act(verb, call) {
    acting.value = true;
    actionError.value = null;
    try {
        hydrate(await call());
    } catch {
        actionError.value = `Could not ${verb} the sprint. Please try again.`;
    } finally {
        acting.value = false;
    }
}

function approve() {
    return act('approve', () => sprintsStore.transition(props.slug, props.sprintSlug, 'approve'));
}

function sendBack() {
    return act('send back', () => sprintsStore.update(props.slug, props.sprintSlug, { status: 'in_progress' }));
}

async function doCancel() {
    confirmingCancel.value = false;
    await act('cancel', () => sprintsStore.transition(props.slug, props.sprintSlug, 'cancel'));
}

function startEdit() {
    hydrate(sprint.value);
    errors.value = {};
    formError.value = null;
    saved.value = false;
    editing.value = true;
}

// Sign off is closing. When a story would go back to the backlog the dialog
// shows which first; with every story accepted it closes at once. A closed
// sprint leads back to the sprints overview.
function startSignOff() {
    closeError.value = null;
    actionError.value = null;
    if ((sprint.value.stories ?? []).every((s) => s.status === 'done')) {
        signOff();
        return;
    }
    closing.value = true;
}

async function signOff() {
    acting.value = true;
    closeError.value = null;
    try {
        hydrate(await sprintsStore.transition(props.slug, props.sprintSlug, 'close'));
        closing.value = false;
        router.push(`/projects/${props.slug}/sprints`);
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

// An accepted story shows done in place, without a reload.
function onAccepted(accepted) {
    const story = sprint.value.stories?.find((s) => s.slug === accepted.slug);
    if (story) {
        story.status = accepted.status;
    }
}
</script>

<template>
    <section class="sprint-detail">
        <p v-if="loading" class="row__meta">Loading sprint…</p>

        <div v-else-if="noAccess" class="card">
            <h1 class="sprint-detail__heading">No access</h1>
            <p>You don't have access to this sprint, or it doesn't exist.</p>
        </div>

        <template v-else-if="sprint">
            <header class="sprint-detail__header">
                <div class="sprint-detail__title">
                    <h1 class="sprint-detail__heading">{{ sprint.name }}</h1>
                    <span class="badge">{{ pill }}</span>
                    <span v-if="dates" class="row__meta">{{ dates }}</span>
                </div>

                <div class="sprint-detail__actions">
                    <button v-if="actions.approve" type="button" class="btn btn--primary" :disabled="acting" @click="approve">Approve plan</button>
                    <button
                        v-if="actions.signOff"
                        type="button"
                        :class="['btn', { 'btn--primary': status === 'review' }]"
                        :disabled="acting"
                        @click="startSignOff"
                    >Sign off</button>
                    <button v-if="actions.sendBack" type="button" class="btn" :disabled="acting" @click="sendBack">Send back</button>
                    <button v-if="actions.edit" type="button" class="btn" @click="startEdit">Edit</button>
                    <button v-if="actions.cancel" type="button" class="btn" :disabled="acting" @click="confirmingCancel = true">Cancel sprint</button>
                    <p v-if="saved" class="form__saved" role="status">Saved.</p>
                </div>

                <p v-if="actionError" class="field__error" role="alert">{{ actionError }}</p>
            </header>

            <div class="card sprint-detail__goal">
                <h2 class="project-detail__section-title">Sprint goal</h2>
                <p v-if="sprint.goal" class="prose">{{ sprint.goal }}</p>
                <p v-else class="row__meta">No goal set.</p>
            </div>

            <div :class="['timebox', { 'timebox--over': over }]">
                <ol class="stepper" aria-label="Sprint lifecycle">
                    <li
                        v-for="(s, index) in SPRINT_STEPS"
                        :key="s.status"
                        :class="['stepper__step', { 'stepper__step--past': step > index, 'stepper__step--current': step === index }]"
                        :aria-current="step === index ? 'step' : undefined"
                    >{{ s.label }}</li>
                </ol>
                <template v-if="timeboxText">
                    <span class="timebox__text">{{ timeboxText }}</span>
                    <div
                        :class="['progress', { 'progress--live': status === 'in_progress' }]"
                        role="progressbar"
                        aria-label="Timebox used"
                        :aria-valuenow="time.percent"
                        aria-valuemin="0"
                        aria-valuemax="100"
                    >
                        <div class="progress__fill" :style="{ width: `${time.percent}%` }"></div>
                    </div>
                </template>
            </div>

            <section v-if="status === 'done'" class="card" aria-label="Increment">
                <h2 class="project-detail__section-title">Increment</h2>
                <p class="row__meta">
                    Signed off<template v-if="sprint.closed_by_name"> by {{ sprint.closed_by_name }}</template><template v-if="sprint.closed_at"> on {{ shortDate(sprint.closed_at) }}</template>
                </p>
                <div class="columns columns--half">
                    <div aria-label="Delivered">
                        <h3 class="sprint-group__title">Delivered</h3>
                        <ul v-if="delivered.length" class="rows rows--plain">
                            <li v-for="story in delivered" :key="story.slug" class="row">
                                <router-link class="row__title" :to="`/projects/${slug}/stories/${story.slug}`">{{ story.title }}</router-link>
                            </li>
                        </ul>
                        <p v-else class="row__meta">No stories were accepted.</p>
                    </div>
                    <div aria-label="Back to the backlog">
                        <h3 class="sprint-group__title">Back to the backlog</h3>
                        <ul v-if="returned.length" class="rows rows--plain">
                            <li v-for="story in returned" :key="story.slug" class="row">
                                <router-link class="row__title" :to="`/projects/${slug}/stories/${story.slug}`">{{ story.title }}</router-link>
                            </li>
                        </ul>
                        <p v-else class="row__meta">Nothing went back.</p>
                    </div>
                </div>
            </section>

            <div class="columns columns--wide-first">
                <SprintBacklog
                    :slug="slug"
                    :sprint-slug="sprintSlug"
                    :stories="sprint.stories ?? []"
                    :can-accept="started && !!can.close"
                    :definition-of-done="sprint.definition_of_done ?? []"
                    :planning="sprint.status === 'proposed'"
                    @accepted="onAccepted"
                />

                <div class="sprint-detail__side">
                    <section class="card" aria-label="Definition of Done">
                        <h2 class="project-detail__section-title">Definition of Done</h2>
                        <ul v-if="sprint.definition_of_done?.length" class="rows rows--plain">
                            <li v-for="(item, index) in sprint.definition_of_done" :key="index" class="row">{{ item }}</li>
                        </ul>
                        <p v-else class="row__meta">No Definition of Done yet.</p>
                    </section>
                    <section class="card" aria-label="Risks">
                        <h2 class="project-detail__section-title">Risks &amp; open questions</h2>
                        <p v-if="sprint.risks" class="prose sprint-detail__risks">{{ sprint.risks }}</p>
                        <p v-else class="row__meta">None noted.</p>
                    </section>
                </div>
            </div>

            <div v-if="editing" class="modal-overlay" @click.self="editing = false">
                <div class="modal" role="dialog" aria-modal="true" aria-label="Edit sprint">
                    <button type="button" class="modal__close" aria-label="Close" @click="editing = false">&times;</button>
                    <h3 class="modal__heading">Edit sprint</h3>
                    <form class="form sprint-detail__form" @submit.prevent="save">
                        <p v-if="formError" class="field__error">{{ formError }}</p>

                        <label class="field">
                            <span class="field__label">Name</span>
                            <input class="field__input" name="name" v-model="form.name" required />
                            <span v-if="errors.name" class="field__error">{{ errors.name[0] }}</span>
                        </label>

                        <p v-if="started" class="row__meta">The goal and the dates are fixed once the plan is approved. To change them, cancel the sprint.</p>

                        <label class="field">
                            <span class="field__label">Goal</span>
                            <textarea class="field__input" name="goal" v-model="form.goal" rows="4" :disabled="started"></textarea>
                            <span v-if="errors.goal" class="field__error">{{ errors.goal[0] }}</span>
                        </label>

                        <div class="sprint-detail__dates">
                            <label class="field">
                                <span class="field__label">Start</span>
                                <input class="field__input" type="date" name="start_date" v-model="form.start_date" :disabled="started" />
                                <span v-if="errors.start_date" class="field__error">{{ errors.start_date[0] }}</span>
                            </label>
                            <label class="field">
                                <span class="field__label">End</span>
                                <input class="field__input" type="date" name="end_date" v-model="form.end_date" :disabled="started" />
                                <span v-if="errors.end_date" class="field__error">{{ errors.end_date[0] }}</span>
                            </label>
                        </div>

                        <label class="field">
                            <span class="field__label">Risks &amp; open questions</span>
                            <textarea class="field__input" name="risks" v-model="form.risks" rows="3"></textarea>
                            <span v-if="errors.risks" class="field__error">{{ errors.risks[0] }}</span>
                        </label>

                        <div class="form__actions">
                            <button type="button" class="btn" @click="editing = false">Cancel</button>
                            <button type="submit" class="btn btn--primary" :disabled="submitting">Save</button>
                        </div>
                    </form>
                </div>
            </div>

            <ConfirmDialog
                v-if="confirmingCancel"
                title="Cancel sprint"
                message="Its linked stories return to the backlog."
                confirm-label="Yes, cancel it"
                cancel-label="Keep sprint"
                @confirm="doCancel"
                @cancel="confirmingCancel = false"
            />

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
        </template>
    </section>
</template>
