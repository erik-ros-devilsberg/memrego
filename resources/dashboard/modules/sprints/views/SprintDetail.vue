<script setup>
import { computed, inject, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { ApiError } from '../../../shared/api.js';
import { dateRange, shortDate } from '../../../shared/dates.js';
import { STARTED_STATUSES, sprintStatusLabel } from '../sprintStatus.js';
import { useProjectsStore } from '../../projects/stores/projects.js';
import { useSprintsStore } from '../stores/sprints.js';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import { isReady } from '../../stories/storyStatus.js';
import { usePolling } from '../../../shared/polling.js';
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
    hydrate(data);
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
const dates = computed(() => dateRange(sprint.value?.start_date, sprint.value?.end_date));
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
    name: () => ({ name: form.name }),
    goal: () => ({ goal: form.goal }),
    dates: () => Object.fromEntries([['start_date', form.start_date], ['end_date', form.end_date]].filter(([, v]) => v)),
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
    dodItems.value = [...(sprint.value.definition_of_done ?? [])];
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
    name: !!can.value.update,
    dates: !!can.value.update && !started.value,
    goal: !!can.value.update && !started.value,
    risks: !!can.value.update,
    dod: project?.value?.can?.update === true,
}));

// Once the sprint runs, the goal and dates are fixed: someone who could edit
// them sees the edit icon disabled, with the reason as its label.
const fixedOnceRunning = computed(() => !!can.value.update && started.value);
const editLabel = (field) => (fixedOnceRunning.value ? `Edit ${field} (fixed once the sprint runs)` : `Edit ${field}`);

// The Definition of Done belongs to the project (one list for every story):
// whoever may update the project edits it here, in place.
const project = inject('project', null);
const projectsStore = useProjectsStore();
const dodItems = ref([]);

async function saveDod() {
    submitting.value = true;
    formError.value = null;
    try {
        const kept = dodItems.value.map((i) => i.trim()).filter(Boolean);
        const updated = await projectsStore.saveDefinitionOfDone(project.value.slug, kept);
        sprint.value = { ...sprint.value, definition_of_done: updated.definition_of_done ?? kept };
        editingField.value = null;
        saved.value = true;
    } catch {
        formError.value = 'Could not save the Definition of Done. Please try again.';
    } finally {
        submitting.value = false;
    }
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
    <section class="stack">
        <p v-if="loading" class="row__meta">Loading sprint…</p>

        <div v-else-if="noAccess" class="card">
            <h1 class="card__title">No access</h1>
            <p class="row__meta">You don't have access to this sprint, or it doesn't exist.</p>
        </div>

        <template v-else-if="sprint">
            <header class="stack stack--tight" data-header>
                <div class="page-bar" data-title>
                    <form v-if="editingField === 'name'" class="inline-form" @submit.prevent="saveField">
                        <input v-model="form.name" class="field__input" name="name" aria-label="Name" required />
                        <div class="segmented">
                            <button type="button" class="btn" @click="cancelEdit">Cancel</button>
                            <button type="submit" class="btn btn--primary" :disabled="submitting">Save</button>
                        </div>
                        <p v-if="errors.name || formError" class="field__error" role="alert">{{ errors.name?.[0] ?? formError }}</p>
                    </form>
                    <template v-else>
                        <h1 class="card__title">{{ sprint.name }}</h1>
                        <IconButton v-if="editable.name" icon="edit" label="Edit name" @click="startEdit('name')" />
                    </template>
                    <span class="badge">{{ pill }}</span>
                    <span v-if="dates && editingField !== 'dates'" class="row__meta">{{ dates }}</span>
                    <IconButton
                        v-if="(editable.dates || fixedOnceRunning) && editingField !== 'dates'"
                        icon="edit"
                        :label="editLabel('dates')"
                        :disabled="!editable.dates"
                        @click="startEdit('dates')"
                    />
                </div>

                <form v-if="editingField === 'dates'" class="stack stack--tight" @submit.prevent="saveField">
                    <div class="columns columns--half">
                        <label class="field">
                            <span class="field__label">Start</span>
                            <input v-model="form.start_date" class="field__input" type="date" name="start_date" />
                            <span v-if="errors.start_date" class="field__error">{{ errors.start_date[0] }}</span>
                        </label>
                        <label class="field">
                            <span class="field__label">End</span>
                            <input v-model="form.end_date" class="field__input" type="date" name="end_date" />
                            <span v-if="errors.end_date" class="field__error">{{ errors.end_date[0] }}</span>
                        </label>
                    </div>
                    <p v-if="formError" class="field__error" role="alert">{{ formError }}</p>
                    <div class="form__actions">
                        <button type="button" class="btn" @click="cancelEdit">Cancel</button>
                        <button type="submit" class="btn btn--primary" :disabled="submitting">Save</button>
                    </div>
                </form>

                <div class="page-bar" data-actions>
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

                <p v-if="actionError" class="field__error" role="alert">{{ actionError }}</p>
            </header>

            <!-- The sprint's goal, the Definition of Done and its risks, side by side; each edited in place. -->
            <div class="columns" data-sprint-facts>
                <section class="card" aria-label="Sprint goal" data-goal>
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
                    <p v-else-if="sprint.goal" class="prose prose--lead">{{ sprint.goal }}</p>
                    <p v-else class="row__meta">No goal set.</p>
                </section>
                <section class="card" aria-label="Definition of Done">
                    <div class="title-row">
                        <h2 class="section-title">Definition of Done</h2>
                        <IconButton v-if="editable.dod && editingField !== 'dod'" icon="edit" label="Edit Definition of Done" @click="startEdit('dod')" />
                    </div>
                    <form v-if="editingField === 'dod'" class="stack stack--tight" @submit.prevent="saveDod">
                        <p class="row__meta">Applies to every story in this project.</p>
                        <div class="checklist">
                            <div v-for="(item, index) in dodItems" :key="index" class="checklist__item">
                                <input v-model="dodItems[index]" class="field__input field__input--compact checklist__text" name="dod-item" :aria-label="`Item ${index + 1}`" />
                                <IconButton icon="remove" :label="`Remove item ${index + 1}`" @click="dodItems.splice(index, 1)" />
                            </div>
                            <button type="button" class="btn checklist__add" @click="dodItems.push('')">Add item</button>
                        </div>
                        <p v-if="formError" class="field__error" role="alert">{{ formError }}</p>
                        <div class="form__actions">
                            <button type="button" class="btn" @click="cancelEdit">Cancel</button>
                            <button type="submit" class="btn btn--primary" :disabled="submitting">Save</button>
                        </div>
                    </form>
                    <ul v-else-if="sprint.definition_of_done?.length" class="rows rows--plain">
                        <li v-for="(item, index) in sprint.definition_of_done" :key="index" class="row">{{ item }}</li>
                    </ul>
                    <p v-else class="row__meta">No Definition of Done yet.</p>
                </section>
                <section class="card" aria-label="Risks">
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
            </div>

            <section v-if="status === 'done'" class="card" aria-label="Increment">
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

            <SprintBacklog
                :slug="slug"
                :sprint-slug="sprintSlug"
                :stories="sprint.stories ?? []"
                :can-accept="started && !!can.close"
                :definition-of-done="sprint.definition_of_done ?? []"
                :planning="sprint.status === 'proposed'"
                @accepted="onAccepted"
            />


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
