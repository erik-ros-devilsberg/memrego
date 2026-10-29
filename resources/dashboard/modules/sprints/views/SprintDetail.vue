<script setup>
import { computed, inject, onMounted, reactive } from 'vue';
import { useRouter } from 'vue-router';
import { ApiError } from '../../../shared/api.js';
import { dateRange, shortDate } from '../../../shared/dates.js';
import { DELETED_USER } from '../../../shared/text.js';
import { STARTED_STATUSES, sprintStatusLabel } from '../sprintStatus.js';
import { useSprintsStore } from '../stores/sprints.js';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import { useStoriesStore } from '../../stories/stores/stories.js';
import { isReady } from '../../stories/storyStatus.js';
import { useLiveEventsStore } from '../../live/stores/liveEvents.js';
import { sessionRef } from '../../../shared/session.js';
import IconButton from '../../../shared/components/IconButton.vue';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import SprintBacklog from '../components/SprintBacklog.vue';
import SprintCloseDialog from '../components/SprintCloseDialog.vue';

// The sprint page, built around what a sprint is: one goal, a fixed timebox,
// the sprint backlog (the stories plus the work that delivers them), and once
// done the increment it delivered. Each field (name, dates, goal, risks) is
// edited in place, where it is shown, and saved on its own; the goal and dates
// are fixed once the plan is approved (no edit control; the API refuses too).
const props = defineProps({
    slug: { type: String, required: true },
    sprintSlug: { type: String, required: true },
});

const router = useRouter();
// The sprint is the sprints store's row and its stories the stories store's,
// both loaded with the project, and its work packages the work packages
// store's, loaded once when the page opens; all are kept current by the
// project's notifications (ProjectDetail). Every write goes through a store,
// which applies what it returns. The page's dialog (the field edited in place,
// the cancel confirmation, the sign-off) and the last failure are the sprints
// store's too.
const sprintsStore = useSprintsStore();
const storiesStore = useStoriesStore();
// The sprint backlog lists the work packages; the sign-off dialog reads which stories are ready.
const workPackagesStore = useWorkPackagesStore();
workPackagesStore.load(props.slug, props.sprintSlug);
// The Definition of Done is the project's (from the project layout).
const project = inject('project', null);
const definitionOfDone = computed(() => project?.value?.definition_of_done ?? []);

sprintsStore.open();

const sprint = computed(() => sprintsStore.findBySlug(props.sprintSlug));
const workPackages = computed(() => workPackagesStore.forSprint(sprint.value?.id));
// The sprint's stories, in the row's order; one the stories store does not hold yet is left out.
const stories = computed(() => (sprint.value?.stories ?? []).map(({ id }) => storiesStore.find(id)).filter(Boolean));
// Every story the row names is held: the backlog can show.
const complete = computed(() => !!sprint.value && stories.value.length === sprint.value.stories.length);

// The page's own state: whether it is still loading or may not be seen, the
// draft of the field being edited (with its errors), and how the last write went.
const state = reactive({
    loading: !sprint.value,
    noAccess: false,
    form: { name: '', goal: '', start_date: '', end_date: '', risks: '' },
    errors: {},
    formError: null,
    busy: false,
    saved: false,
});

// The sprint shows at once when the store holds it. When it, or one of its
// stories, is not held yet, it is fetched once; the response brings both.
onMounted(async () => {
    if (complete.value) return;
    try {
        await sprintsStore.fetchOne(props.sprintSlug);
    } catch {
        // 404/403 (and any failure) collapse to a friendly no-access view.
        if (!sprint.value) state.noAccess = true;
    } finally {
        state.loading = false;
    }
});

// Opening the sprint counts as interacting with it: its changed mark goes.
useLiveEventsStore().seen(props.slug, `sprint:${props.sprintSlug}`);

const status = computed(() => sprint.value?.status);
const can = computed(() => sprint.value?.can ?? {});
const started = computed(() => STARTED_STATUSES.includes(status.value));
const editing = computed(() => (['header', 'goal', 'risks'].includes(sprintsStore.dialog) ? sprintsStore.dialog : null));
const readySlugs = computed(() => stories.value
    .filter((story) => isReady(story, workPackages.value))
    .map((story) => story.slug));
const pill = computed(() => {
    const label = sprintStatusLabel(status.value);
    return label.charAt(0).toUpperCase() + label.slice(1);
});
const dates = computed(() => dateRange(sprint.value?.start_date, sprint.value?.end_date));
// The quiet line under the title: the timebox, then the stage.
const when = computed(() => [dates.value, pill.value].filter(Boolean).join(' · '));

// Two tabs: the sprint backlog, where the sprint is worked and the page opens,
// then its details (goal and risks).
const TABS = [
    { key: 'backlog', label: 'Sprint backlog' },
    { key: 'details', label: 'Details' },
];
// The chosen tab is remembered for the session, on every sprint.
const tab = sessionRef('sprint-tab', 'backlog');
// The actions, by phase and by what the viewer may do. One primary per phase:
// approving the plan while proposed, signing off once ready for review.
const actions = computed(() => ({
    approve: status.value === 'proposed' && can.value.approve,
    signOff: started.value && can.value.close,
    sendBack: status.value === 'review' && can.value.update,
    cancel: ['proposed', 'in_progress'].includes(status.value) && can.value.cancel,
}));

// The increment of a done sprint: what was accepted and what went back. A sprint
// closed before outcomes were recorded falls back to the story's status.
const outcomeOf = (story) => sprint.value.stories.find((s) => s.id === story.id)?.outcome
    ?? (story.status === 'done' ? 'accepted' : 'returned');
const delivered = computed(() => stories.value.filter((s) => outcomeOf(s) === 'accepted'));
const returned = computed(() => stories.value.filter((s) => outcomeOf(s) !== 'accepted'));

// What each field sends: only itself. Dates go together; an empty date (an
// old, undated sprint) is left out, the API refuses to clear one.
const FIELD_BODIES = {
    // The header's one pen: the name, plus the dates while the sprint has not started.
    header: () => ({
        name: state.form.name,
        ...(started.value ? {} : Object.fromEntries([['start_date', state.form.start_date], ['end_date', state.form.end_date]].filter(([, v]) => v))),
    }),
    goal: () => ({ goal: state.form.goal }),
    risks: () => ({ risks: state.form.risks }),
};

async function saveField() {
    state.busy = true;
    state.saved = false;
    state.errors = {};
    state.formError = null;
    try {
        await sprintsStore.update(props.sprintSlug, FIELD_BODIES[editing.value]());
        sprintsStore.show(null);
        state.saved = true;
    } catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.body?.errors) {
            state.errors = e.body.errors;
        } else {
            state.formError = 'Could not save. Please try again.';
        }
    } finally {
        state.busy = false;
    }
}

// Every write goes through the store, so the sprint, its stories and the
// sprints list follow. A failure shows in the dialog it came from, else by the actions.
async function act(verb, call) {
    state.busy = true;
    try {
        await call();
        return true;
    } catch {
        sprintsStore.fail(`Could not ${verb} the sprint. Please try again.`);
        return false;
    } finally {
        state.busy = false;
    }
}

function approve() {
    sprintsStore.show(null);
    return act('approve', () => sprintsStore.approve(props.sprintSlug));
}

function sendBack() {
    sprintsStore.show(null);
    return act('send back', () => sprintsStore.update(props.sprintSlug, { status: 'in_progress' }));
}

function doCancel() {
    sprintsStore.show(null);
    return act('cancel', () => sprintsStore.cancel(props.sprintSlug));
}

// Start editing a field: its draft starts from the sprint as it is now, and a
// later change to the sprint leaves the draft alone.
function startEdit(field) {
    const { name, goal, start_date: startDate, end_date: endDate, risks } = sprint.value;
    state.form = { name: name ?? '', goal: goal ?? '', start_date: startDate ?? '', end_date: endDate ?? '', risks: risks ?? '' };
    state.errors = {};
    state.formError = null;
    state.saved = false;
    sprintsStore.show(field);
}

function cancelEdit() {
    sprintsStore.show(null);
    state.errors = {};
    state.formError = null;
}

// Which fields may be edited now: none without the right; the goal and dates
// only before the plan is approved.
const editable = computed(() => ({
    header: !!can.value.update,
    goal: !!can.value.update && !started.value,
    risks: !!can.value.update,
}));

// Once the sprint runs, the goal and dates are fixed: someone who could edit
// them sees the edit icon disabled, with the reason as its label.
const fixedOnceRunning = computed(() => !!can.value.update && started.value);
const editLabel = (field) => (fixedOnceRunning.value ? `Edit ${field} (fixed once the sprint runs)` : `Edit ${field}`);

// Sign off is closing. When a story would go back to the backlog the dialog
// shows which first; with every story accepted it closes at once. A closed
// sprint leads back to the sprints overview.
function startSignOff() {
    if (stories.value.every((s) => s.status === 'done')) {
        sprintsStore.show(null);
        signOff();
        return;
    }
    sprintsStore.show('close');
}

async function signOff() {
    if (await act('sign off', () => sprintsStore.close(props.sprintSlug))) {
        sprintsStore.show(null);
        router.push(`/projects/${props.slug}/sprints`);
    }
}
</script>

<template>
    <section class="stack">
        <p v-if="state.loading" class="row__meta">Loading sprint…</p>

        <div v-else-if="state.noAccess" class="card">
            <h1 class="card__title">No access</h1>
            <p class="row__meta">You don't have access to this sprint, or it doesn't exist.</p>
        </div>

        <template v-else-if="sprint">
            <!-- The page keeps to the backlog's column: header, tab bar and tabs. -->
            <header class="stack stack--tight list-page" data-header>
                <nav class="breadcrumb" aria-label="Breadcrumb">
                    <router-link :to="`/projects/${slug}/sprints`">Sprints</router-link>
                    <span aria-hidden="true">/</span>
                    <span aria-current="page">{{ sprint.name }}</span>
                </nav>
                <div class="page-bar page-bar--title" data-title>
                    <h1 class="card__title">{{ sprint.name }}</h1>
                    <IconButton
                        v-if="editable.header && editing !== 'header'"
                        class="page-bar__end"
                        icon="edit"
                        label="Edit name and dates"
                        @click="startEdit('header')"
                    />
                </div>
                <p class="row__meta" data-sprint-when><span class="row__slug">{{ sprint.slug }}</span><template v-if="when"> · {{ when }}</template></p>

                <!-- One pen for the name and the dates; the dates are fixed once the sprint runs. -->
                <form v-if="editing === 'header'" class="stack stack--tight" @submit.prevent="saveField">
                    <label class="field">
                        <span class="field__label">Name</span>
                        <input v-model="state.form.name" class="field__input" name="name" required />
                        <span v-if="state.errors.name" class="field__error">{{ state.errors.name[0] }}</span>
                    </label>
                    <div class="columns columns--half">
                        <label class="field">
                            <span class="field__label">Start</span>
                            <input v-model="state.form.start_date" class="field__input" type="date" name="start_date" :disabled="started" />
                            <span v-if="state.errors.start_date" class="field__error">{{ state.errors.start_date[0] }}</span>
                        </label>
                        <label class="field">
                            <span class="field__label">End</span>
                            <input v-model="state.form.end_date" class="field__input" type="date" name="end_date" :disabled="started" />
                            <span v-if="state.errors.end_date" class="field__error">{{ state.errors.end_date[0] }}</span>
                        </label>
                    </div>
                    <p v-if="started" class="row__meta">The dates are fixed once the sprint runs.</p>
                    <p v-if="state.formError" class="field__error" role="alert">{{ state.formError }}</p>
                    <div class="form__actions">
                        <button type="button" class="btn" @click="cancelEdit">Cancel</button>
                        <button type="submit" class="btn btn--primary" :disabled="state.busy">Save</button>
                    </div>
                </form>

            </header>

            <!-- The tabs on the left, the sprint's actions on the right. -->
            <div class="page-bar page-bar--tabs list-page" data-sprint-bar>
                <nav class="tabs" role="tablist" aria-label="Sprint">
                    <button
                        v-for="t in TABS"
                        :key="t.key"
                        type="button"
                        role="tab"
                        :class="['tabs__tab', { 'tabs__tab--active': tab === t.key }]"
                        :aria-selected="tab === t.key ? 'true' : 'false'"
                        @click="tab = t.key"
                    >{{ t.label }}</button>
                </nav>
                <div class="action-group" data-actions>
                    <button v-if="actions.approve" type="button" class="btn btn--primary" :disabled="state.busy" @click="approve">Approve plan</button>
                    <button
                        v-if="actions.signOff"
                        type="button"
                        :class="['btn', { 'btn--primary': status === 'review' }]"
                        :disabled="state.busy"
                        @click="startSignOff"
                    >Sign off</button>
                    <button v-if="actions.sendBack" type="button" class="btn" :disabled="state.busy" @click="sendBack">Send back</button>
                    <button v-if="actions.cancel" type="button" class="btn" :disabled="state.busy" @click="sprintsStore.show('cancel')">Cancel sprint</button>
                    <p v-if="state.saved" class="form__saved" role="status">Saved.</p>
                </div>
            </div>
            <p v-if="sprintsStore.failure && sprintsStore.dialog !== 'close'" class="field__error list-page" role="alert">{{ sprintsStore.failure }}</p>

            <!-- Details: the goal and the risks, white boxes on the tab's grey card,
                 each edited in place. The Definition of Done is the project's: it is
                 edited in Settings and checked in the Accept dialog. -->
            <section v-show="tab === 'details'" class="card list-page" role="tabpanel" aria-label="Details" data-sprint-facts>
                <section class="card card--paper" aria-label="Sprint goal" data-goal>
                    <div class="title-row">
                        <h2 class="section-title">Sprint goal</h2>
                        <IconButton
                            v-if="(editable.goal || fixedOnceRunning) && editing !== 'goal'"
                            icon="edit"
                            :label="editLabel('goal')"
                            :disabled="!editable.goal"
                            @click="startEdit('goal')"
                        />
                    </div>
                    <form v-if="editing === 'goal'" class="stack stack--tight" @submit.prevent="saveField">
                        <textarea v-model="state.form.goal" class="field__input" name="goal" rows="3" aria-label="Sprint goal"></textarea>
                        <p v-if="state.errors.goal || state.formError" class="field__error" role="alert">{{ state.errors.goal?.[0] ?? state.formError }}</p>
                        <div class="form__actions">
                            <button type="button" class="btn" @click="cancelEdit">Cancel</button>
                            <button type="submit" class="btn btn--primary" :disabled="state.busy">Save</button>
                        </div>
                    </form>
                    <p v-else-if="sprint.goal" class="prose">{{ sprint.goal }}</p>
                    <p v-else class="row__meta">No goal set.</p>
                </section>
                <section class="card card--paper" aria-label="Risks">
                    <div class="title-row">
                        <h2 class="section-title">Risks &amp; open questions</h2>
                        <IconButton v-if="editable.risks && editing !== 'risks'" icon="edit" label="Edit risks" @click="startEdit('risks')" />
                    </div>
                    <form v-if="editing === 'risks'" class="stack stack--tight" @submit.prevent="saveField">
                        <textarea v-model="state.form.risks" class="field__input" name="risks" rows="3" aria-label="Risks and open questions"></textarea>
                        <p v-if="state.errors.risks || state.formError" class="field__error" role="alert">{{ state.errors.risks?.[0] ?? state.formError }}</p>
                        <div class="form__actions">
                            <button type="button" class="btn" @click="cancelEdit">Cancel</button>
                            <button type="submit" class="btn btn--primary" :disabled="state.busy">Save</button>
                        </div>
                    </form>
                    <p v-else-if="sprint.risks" class="prose">{{ sprint.risks }}</p>
                    <p v-else class="row__meta">None noted.</p>
                </section>
            </section>

            <!-- The sprint backlog, the tab the page opens on; a done sprint's
                 increment leads it. -->
            <div v-show="tab === 'backlog'" class="stack" role="tabpanel" aria-label="Sprint backlog" data-backlog-tab>
                <section v-if="status === 'done'" class="card list-page" aria-label="Increment">
                    <h2 class="section-title">Increment</h2>
                    <p class="row__meta">
                        Signed off<template v-if="sprint.closed_at || sprint.closed_by_name"> by {{ sprint.closed_by_name ?? DELETED_USER }}</template><template v-if="sprint.closed_at"> on {{ shortDate(sprint.closed_at) }}</template>
                    </p>
                    <div class="columns columns--half">
                        <div aria-label="Delivered">
                            <h3 class="section-title">Delivered</h3>
                            <ul v-if="delivered.length" class="rows rows--plain">
                                <li v-for="story in delivered" :key="story.slug" class="row">
                                    <span class="row__main"><router-link class="row__title" :to="`/projects/${slug}/stories/${story.slug}`">{{ story.title }}</router-link><span class="row__slug">{{ story.slug }}</span></span>
                                </li>
                            </ul>
                            <p v-else class="row__meta">No stories were accepted.</p>
                        </div>
                        <div aria-label="Back to the backlog">
                            <h3 class="section-title">Back to the backlog</h3>
                            <ul v-if="returned.length" class="rows rows--plain">
                                <li v-for="story in returned" :key="story.slug" class="row">
                                    <span class="row__main"><router-link class="row__title" :to="`/projects/${slug}/stories/${story.slug}`">{{ story.title }}</router-link><span class="row__slug">{{ story.slug }}</span></span>
                                </li>
                            </ul>
                            <p v-else class="row__meta">Nothing went back.</p>
                        </div>
                    </div>
                </section>

                <p v-if="!complete" class="row__meta">Loading the backlog…</p>
                <SprintBacklog
                    v-else
                    :slug="slug"
                    :sprint-slug="sprintSlug"
                    :stories="stories"
                    :can-accept="started && !!can.close"
                    :definition-of-done="definitionOfDone"
                    :planning="sprint.status === 'proposed'"
                />
            </div>


            <ConfirmDialog
                v-if="sprintsStore.dialog === 'cancel'"
                title="Cancel sprint"
                message="Its linked stories return to the backlog."
                confirm-label="Yes, cancel it"
                cancel-label="Keep sprint"
                @confirm="doCancel"
                @cancel="sprintsStore.show(null)"
            />

            <SprintCloseDialog
                v-if="sprintsStore.dialog === 'close'"
                :sprint="sprint"
                :stories="stories"
                :ready-slugs="readySlugs"
                :definition-of-done="definitionOfDone"
                :busy="state.busy"
                @confirm="signOff"
            />
        </template>
    </section>
</template>
