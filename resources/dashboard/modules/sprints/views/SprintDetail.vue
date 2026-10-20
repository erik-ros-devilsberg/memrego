<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ApiError } from '../../../shared/api.js';
import { dateRange, shortDate } from '../../../shared/dates.js';
import { STARTED_STATUSES, sprintStatusLabel } from '../sprintStatus.js';
import { useSprintsStore } from '../stores/sprints.js';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import { isReady } from '../../stories/storyStatus.js';
import { useLive } from '../../../shared/live.js';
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
// The one field being edited in place, or null.
const editingField = ref(null);
const confirmingCancel = ref(false);
const closing = ref(false);
const closeError = ref(null);
const acting = ref(false);

// Take the server's sprint. A field being edited keeps its half-typed value.
function hydrate(data) {
    sprint.value = data;
    if (editingField.value) {
        return;
    }
    form.name = data.name ?? '';
    form.goal = data.goal ?? '';
    form.start_date = data.start_date ?? '';
    form.end_date = data.end_date ?? '';
    form.risks = data.risks ?? '';
}

// The sprint shows at once when the store holds it (the list was loaded with
// the project). Only the show payload carries its stories, their outcomes and
// the Definition of Done, so that is fetched once, when the store does not have
// it yet; until then the backlog tab says it is loading.
const complete = computed(() => Array.isArray(sprint.value?.stories));

const known = sprintsStore.for(props.slug).sprints.find((s) => s.slug === props.sprintSlug);
if (known) {
    hydrate(known);
    loading.value = false;
}

async function load() {
    noAccess.value = false;
    if (complete.value) return;
    try {
        hydrate(await sprintsStore.fetchOne(props.slug, props.sprintSlug));
    } catch {
        // 404/403 (and any failure) collapse to a friendly no-access view.
        noAccess.value = true;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

// Opening the sprint counts as interacting with it: its changed mark goes.
useLiveEventsStore().seen(props.slug, `sprint:${props.sprintSlug}`);

// Live: a pushed change to this sprint, its work packages or any story (one
// may be in it) reloads the page (live.js). An open edit keeps its half-typed
// fields; only the page behind it refreshes. A failed reload keeps what shows.
useLive(props.slug, async (event) => {
    if (!event.resync && event.kind !== 'story' && event.sprint !== props.sprintSlug) return;
    try {
        hydrate(await sprintsStore.fetchOne(props.slug, props.sprintSlug));
        await workPackagesStore.load(props.slug, props.sprintSlug, { silent: true });
    } catch {
        // The next change tries again.
    }
}, ['sprint', 'story', 'work_package']);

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
const delivered = computed(() => (sprint.value?.stories ?? []).filter((s) => (s.outcome ?? (s.status === 'done' ? 'accepted' : 'returned')) === 'accepted'));
const returned = computed(() => (sprint.value?.stories ?? []).filter((s) => !delivered.value.includes(s)));

// What each field sends: only itself. Dates go together; an empty date (an
// old, undated sprint) is left out, the API refuses to clear one.
const FIELD_BODIES = {
    // The header's one pen: the name, plus the dates while the sprint has not started.
    header: () => ({
        name: form.name,
        ...(started.value ? {} : Object.fromEntries([['start_date', form.start_date], ['end_date', form.end_date]].filter(([, v]) => v))),
    }),
    goal: () => ({ goal: form.goal }),
    risks: () => ({ risks: form.risks }),
};

async function saveField() {
    submitting.value = true;
    saved.value = false;
    errors.value = {};
    formError.value = null;
    try {
        const updated = await sprintsStore.update(props.slug, props.sprintSlug, FIELD_BODIES[editingField.value]());
        editingField.value = null;
        hydrate(updated);
        saved.value = true;
    } catch (e) {
        if (e instanceof ApiError && e.status === 422 && e.body?.errors) {
            errors.value = e.body.errors;
        } else {
            formError.value = 'Could not save. Please try again.';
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

function startEdit(field) {
    editingField.value = null;
    hydrate(sprint.value);
    errors.value = {};
    formError.value = null;
    saved.value = false;
    editingField.value = field;
}

function cancelEdit() {
    editingField.value = null;
    errors.value = {};
    formError.value = null;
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
    <section class="stack">
        <p v-if="loading" class="row__meta">Loading sprint…</p>

        <div v-else-if="noAccess" class="card">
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
                        v-if="editable.header && editingField !== 'header'"
                        class="page-bar__end"
                        icon="edit"
                        label="Edit name and dates"
                        @click="startEdit('header')"
                    />
                </div>
                <p class="row__meta" data-sprint-when>{{ when }}</p>

                <!-- One pen for the name and the dates; the dates are fixed once the sprint runs. -->
                <form v-if="editingField === 'header'" class="stack stack--tight" @submit.prevent="saveField">
                    <label class="field">
                        <span class="field__label">Name</span>
                        <input v-model="form.name" class="field__input" name="name" required />
                        <span v-if="errors.name" class="field__error">{{ errors.name[0] }}</span>
                    </label>
                    <div class="columns columns--half">
                        <label class="field">
                            <span class="field__label">Start</span>
                            <input v-model="form.start_date" class="field__input" type="date" name="start_date" :disabled="started" />
                            <span v-if="errors.start_date" class="field__error">{{ errors.start_date[0] }}</span>
                        </label>
                        <label class="field">
                            <span class="field__label">End</span>
                            <input v-model="form.end_date" class="field__input" type="date" name="end_date" :disabled="started" />
                            <span v-if="errors.end_date" class="field__error">{{ errors.end_date[0] }}</span>
                        </label>
                    </div>
                    <p v-if="started" class="row__meta">The dates are fixed once the sprint runs.</p>
                    <p v-if="formError" class="field__error" role="alert">{{ formError }}</p>
                    <div class="form__actions">
                        <button type="button" class="btn" @click="cancelEdit">Cancel</button>
                        <button type="submit" class="btn btn--primary" :disabled="submitting">Save</button>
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
                    <button v-if="actions.approve" type="button" class="btn btn--primary" :disabled="acting" @click="approve">Approve plan</button>
                    <button
                        v-if="actions.signOff"
                        type="button"
                        :class="['btn', { 'btn--primary': status === 'review' }]"
                        :disabled="acting"
                        @click="startSignOff"
                    >Sign off</button>
                    <button v-if="actions.sendBack" type="button" class="btn" :disabled="acting" @click="sendBack">Send back</button>
                    <button v-if="actions.cancel" type="button" class="btn" :disabled="acting" @click="confirmingCancel = true">Cancel sprint</button>
                    <p v-if="saved" class="form__saved" role="status">Saved.</p>
                </div>
            </div>
            <p v-if="actionError" class="field__error list-page" role="alert">{{ actionError }}</p>

            <!-- Details: the goal and the risks, white boxes on the tab's grey card,
                 each edited in place. The Definition of Done is the project's: it is
                 edited in Settings and checked in the Accept dialog. -->
            <section v-show="tab === 'details'" class="card list-page" role="tabpanel" aria-label="Details" data-sprint-facts>
                <section class="card card--paper" aria-label="Sprint goal" data-goal>
                    <div class="title-row">
                        <h2 class="section-title">Sprint goal</h2>
                        <IconButton
                            v-if="(editable.goal || fixedOnceRunning) && editingField !== 'goal'"
                            icon="edit"
                            :label="editLabel('goal')"
                            :disabled="!editable.goal"
                            @click="startEdit('goal')"
                        />
                    </div>
                    <form v-if="editingField === 'goal'" class="stack stack--tight" @submit.prevent="saveField">
                        <textarea v-model="form.goal" class="field__input" name="goal" rows="3" aria-label="Sprint goal"></textarea>
                        <p v-if="errors.goal || formError" class="field__error" role="alert">{{ errors.goal?.[0] ?? formError }}</p>
                        <div class="form__actions">
                            <button type="button" class="btn" @click="cancelEdit">Cancel</button>
                            <button type="submit" class="btn btn--primary" :disabled="submitting">Save</button>
                        </div>
                    </form>
                    <p v-else-if="sprint.goal" class="prose">{{ sprint.goal }}</p>
                    <p v-else class="row__meta">No goal set.</p>
                </section>
                <section class="card card--paper" aria-label="Risks">
                    <div class="title-row">
                        <h2 class="section-title">Risks &amp; open questions</h2>
                        <IconButton v-if="editable.risks && editingField !== 'risks'" icon="edit" label="Edit risks" @click="startEdit('risks')" />
                    </div>
                    <form v-if="editingField === 'risks'" class="stack stack--tight" @submit.prevent="saveField">
                        <textarea v-model="form.risks" class="field__input" name="risks" rows="3" aria-label="Risks and open questions"></textarea>
                        <p v-if="errors.risks || formError" class="field__error" role="alert">{{ errors.risks?.[0] ?? formError }}</p>
                        <div class="form__actions">
                            <button type="button" class="btn" @click="cancelEdit">Cancel</button>
                            <button type="submit" class="btn btn--primary" :disabled="submitting">Save</button>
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
                        Signed off<template v-if="sprint.closed_by_name"> by {{ sprint.closed_by_name }}</template><template v-if="sprint.closed_at"> on {{ shortDate(sprint.closed_at) }}</template>
                    </p>
                    <div class="columns columns--half">
                        <div aria-label="Delivered">
                            <h3 class="section-title">Delivered</h3>
                            <ul v-if="delivered.length" class="rows rows--plain">
                                <li v-for="story in delivered" :key="story.slug" class="row">
                                    <router-link class="row__title" :to="`/projects/${slug}/stories/${story.slug}`">{{ story.title }}</router-link>
                                </li>
                            </ul>
                            <p v-else class="row__meta">No stories were accepted.</p>
                        </div>
                        <div aria-label="Back to the backlog">
                            <h3 class="section-title">Back to the backlog</h3>
                            <ul v-if="returned.length" class="rows rows--plain">
                                <li v-for="story in returned" :key="story.slug" class="row">
                                    <router-link class="row__title" :to="`/projects/${slug}/stories/${story.slug}`">{{ story.title }}</router-link>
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
                    :stories="sprint.stories ?? []"
                    :can-accept="started && !!can.close"
                    :definition-of-done="sprint.definition_of_done ?? []"
                    :planning="sprint.status === 'proposed'"
                    @accepted="onAccepted"
                />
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
