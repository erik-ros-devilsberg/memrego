<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { ApiError } from '../api.js';
import { useSprintsStore } from '../stores/sprints.js';
import { useStoriesStore } from '../stores/stories.js';
import { useWorkPackagesStore } from '../stores/workPackages.js';
import ConfirmDialog from '../components/ConfirmDialog.vue';
import SprintCloseDialog from '../components/SprintCloseDialog.vue';
import WorkPackageList from '../components/WorkPackageList.vue';
import { sprintStatusLabel } from '../sprintStatus.js';

const props = defineProps({
    slug: { type: String, required: true },
    sprintSlug: { type: String, required: true },
});

const sprintsStore = useSprintsStore();
const storiesStore = useStoriesStore();
const workPackagesStore = useWorkPackagesStore();
const workPackages = workPackagesStore.for(props.slug, props.sprintSlug);

const sprint = ref(null);
const loading = ref(true);
const noAccess = ref(false);

// Editable form. The criteria checklist holds plain `{text, done}` rows that
// the editor mutates directly; they're cloned from the API response so editing
// never touches the loaded sprint until a save lands. (Tasks are their own API
// resource now, not part of the sprint form.)
const form = reactive({
    name: '',
    goal: '',
    start_date: '',
    end_date: '',
    risks: '',
    acceptance_criteria: [],
});

const errors = ref({});
const formError = ref(null);
const submitting = ref(false);
const saved = ref(false);
const confirmingCancel = ref(false);
// The sprint's fields are edited in a modal, so the page itself stays a board.
const editing = ref(false);
// The close modal and its inline refusal (it stays open so no choice is lost).
const closing = ref(false);
const closeError = ref(null);
const acting = ref(false);

function cloneItems(items) {
    // Keep the close record (waived, carried_to) so a later save does not erase it.
    return (Array.isArray(items) ? items : []).map((i) => ({
        ...i,
        text: i.text ?? '',
        done: !!i.done,
    }));
}

function hydrate(data) {
    sprint.value = data;
    form.name = data.name ?? '';
    form.goal = data.goal ?? '';
    form.start_date = data.start_date ?? '';
    form.end_date = data.end_date ?? '';
    form.risks = data.risks ?? '';
    form.acceptance_criteria = cloneItems(data.acceptance_criteria);
}

async function load() {
    loading.value = true;
    noAccess.value = false;
    try {
        // Always fetch through the store — the list summary lacks the `stories`
        // relation this view needs; the result folds into the store either way.
        hydrate(await sprintsStore.fetchOne(props.slug, props.sprintSlug));
    } catch (e) {
        // 404/403 (and any failure) collapse to a friendly no-access view.
        noAccess.value = true;
        void e;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

// Approve is offered until a sprint is approved/in review/done/cancelled; Cancel
// is offered on proposed and approved sprints; Close on a started sprint (approved,
// in progress, in review); Send back only in review. No per-user gating: the
// server refuses (e.g. a developer closing) and the error shows inline.
const canApprove = computed(
    () => sprint.value && !['approved', 'review', 'done', 'cancelled'].includes(sprint.value.status),
);
const inReview = computed(() => sprint.value?.status === 'review');
const canClose = computed(
    () => sprint.value && ['approved', 'in_progress', 'review'].includes(sprint.value.status),
);
// Where unfinished items can go: another sprint of the project that is still open.
const openSprints = computed(() => sprintsStore.for(props.slug).sprints.filter(
    (s) => s.slug !== props.sprintSlug && ['proposed', 'approved', 'in_progress', 'review'].includes(s.status),
));
const canCancel = computed(
    () => sprint.value && ['proposed', 'approved'].includes(sprint.value.status),
);

function addItem(list) {
    list.push({ text: '', done: false });
}

function removeItem(list, index) {
    list.splice(index, 1);
}

async function save() {
    submitting.value = true;
    saved.value = false;
    errors.value = {};
    formError.value = null;
    try {
        const body = {
            name: form.name,
            goal: form.goal,
            risks: form.risks,
            acceptance_criteria: form.acceptance_criteria,
        };
        // The API refuses to clear a date, so an empty input (an old, undated
        // sprint) is left out rather than sent as null.
        if (form.start_date) body.start_date = form.start_date;
        if (form.end_date) body.end_date = form.end_date;
        // Save through the store so the list reflects any name/status change.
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

// Approve / cancel / close hit dedicated endpoints and return the fresh
// sprint, which we hydrate so the status (and the available controls) update
// without a reload. Send back is a plain status update.
async function act(verb, call) {
    acting.value = true;
    formError.value = null;
    try {
        // Through the store so the list picks up the new status.
        hydrate(await call());
    } catch {
        formError.value = `Could not ${verb} the sprint. Please try again.`;
    } finally {
        acting.value = false;
    }
}

function transition(action, verb = action) {
    return act(verb, () => sprintsStore.transition(props.slug, props.sprintSlug, action));
}

async function approve() {
    await transition('approve');
}

function startEdit() {
    hydrate(sprint.value);
    errors.value = {};
    formError.value = null;
    saved.value = false;
    editing.value = true;
}

async function startClose() {
    closeError.value = null;
    // The dialog lists open work packages and offers the open sprints: both come
    // from shared stores, loaded before it opens so no item is missing.
    await Promise.all([
        sprintsStore.load(props.slug),
        workPackagesStore.load(props.slug, props.sprintSlug),
    ]);
    closing.value = true;
}

async function doClose(choices) {
    acting.value = true;
    closeError.value = null;
    try {
        hydrate(await sprintsStore.transition(props.slug, props.sprintSlug, 'close', choices));
        closing.value = false;
        // Closing may finish, drop or move work packages.
        await workPackagesStore.load(props.slug, props.sprintSlug, { force: true });
    } catch {
        closeError.value = 'Could not close the sprint. Please try again.';
    } finally {
        acting.value = false;
    }
}

function formatDate(value) {
    return value ? new Date(`${value}T00:00:00`).toLocaleDateString(undefined, { day: 'numeric', month: 'short' }) : null;
}

const dateRange = computed(() => {
    const start = formatDate(sprint.value?.start_date);
    const end = formatDate(sprint.value?.end_date);
    return start && end ? `${start} – ${end}` : null;
});

const STORY_STATUS_LABELS = { backlog: 'backlog', shaping: 'shaping', in_sprint: 'in sprint', done: 'done', archived: 'archived' };

async function sendBack() {
    await act('send back', () => sprintsStore.update(props.slug, props.sprintSlug, { status: 'in_progress' }));
}

// The product owner accepts a finished story from here. Through the stories
// store so a loaded story list reflects it; the row's status is updated in place.
async function accept(story) {
    acting.value = true;
    formError.value = null;
    try {
        const accepted = await storiesStore.accept(props.slug, story.slug);
        story.status = accepted.status;
    } catch {
        formError.value = 'Could not accept the story. Please try again.';
    } finally {
        acting.value = false;
    }
}

async function doCancel() {
    confirmingCancel.value = false;
    await transition('cancel');
}
</script>

<template>
    <section class="sprint-detail">
        <p v-if="loading" class="sprint-detail__muted">Loading sprint…</p>

        <div v-else-if="noAccess" class="sprint-detail__no-access">
            <h1 class="sprint-detail__heading">No access</h1>
            <p>You don't have access to this sprint, or it doesn't exist.</p>
        </div>

        <template v-else-if="sprint">
            <header class="sprint-detail__header">
                <div class="sprint-detail__title">
                    <h1 class="sprint-detail__heading">{{ sprint.name }}</h1>
                    <span :class="['badge', `badge--sprint-${sprint.status}`]">
                        {{ sprintStatusLabel(sprint.status) }}
                    </span>
                    <span v-if="dateRange" class="sprint-detail__muted">{{ dateRange }}</span>
                </div>

                <div class="sprint-detail__actions">
                    <button
                        v-if="canApprove"
                        type="button"
                        class="btn btn--primary"
                        :disabled="acting"
                        @click="approve"
                    >Approve</button>
                    <button
                        v-if="canClose"
                        type="button"
                        :class="['btn', { 'btn--primary': inReview }]"
                        :disabled="acting"
                        @click="startClose"
                    >Close sprint</button>
                    <button
                        v-if="inReview"
                        type="button"
                        class="btn"
                        :disabled="acting"
                        @click="sendBack"
                    >Send back</button>
                    <button
                        v-if="canCancel"
                        type="button"
                        class="btn"
                        :disabled="acting"
                        @click="confirmingCancel = true"
                    >Cancel sprint</button>
                    <button type="button" class="btn" @click="startEdit">Edit</button>
                </div>
            </header>

            <p v-if="formError && !editing" class="field__error">{{ formError }}</p>
            <p v-if="sprint.goal" class="sprint-detail__goal">{{ sprint.goal }}</p>

            <div class="sprint-detail__panels">
                <!-- Linked stories, each click-through to its edit view. -->
                <section class="card">
                    <h2 class="sprint-detail__section-title">Stories</h2>
                    <p v-if="!sprint.stories || sprint.stories.length === 0" class="sprint-detail__muted">
                        No stories linked to this sprint.
                    </p>
                    <ul v-else class="sprint-detail__story-list">
                        <li v-for="story in sprint.stories" :key="story.slug" class="sprint-detail__story-row">
                            <router-link
                                class="sprint-detail__story"
                                :to="`/projects/${slug}/stories/${story.slug}`"
                            >{{ story.title }}</router-link>
                            <span class="sprint-detail__muted">{{ STORY_STATUS_LABELS[story.status] ?? story.status }}</span>
                            <button
                                v-if="story.status === 'in_sprint'"
                                type="button"
                                class="btn"
                                :disabled="acting"
                                @click="accept(story)"
                            >Accept</button>
                        </li>
                    </ul>
                </section>

                <section class="card">
                    <h2 class="sprint-detail__section-title">Acceptance criteria</h2>
                    <p v-if="!sprint.acceptance_criteria?.length" class="sprint-detail__muted">No criteria.</p>
                    <ul v-else class="sprint-detail__criteria">
                        <li
                            v-for="(c, index) in sprint.acceptance_criteria"
                            :key="index"
                            :class="['sprint-detail__criterion', { 'sprint-detail__criterion--done': c.done }]"
                        >
                            <span class="sprint-detail__check" aria-hidden="true">{{ c.done ? '✓' : '○' }}</span>
                            <span>
                                {{ c.text }}
                                <small v-if="c.waived" class="sprint-detail__muted">waived</small>
                                <small v-else-if="c.carried_to" class="sprint-detail__muted">carried to {{ c.carried_to }}</small>
                            </span>
                        </li>
                    </ul>
                </section>
            </div>

            <h2 class="sprint-detail__section-title">Work packages</h2>
            <WorkPackageList :slug="slug" :sprint-slug="sprintSlug" :stories="sprint.stories ?? []" />

            <!-- Edit the sprint's fields. -->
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

                        <label class="field">
                            <span class="field__label">Goal</span>
                            <textarea class="field__input" name="goal" v-model="form.goal" rows="4"></textarea>
                            <span v-if="errors.goal" class="field__error">{{ errors.goal[0] }}</span>
                        </label>

                        <div class="sprint-detail__dates">
                            <label class="field">
                                <span class="field__label">Start</span>
                                <input class="field__input" type="date" name="start_date" v-model="form.start_date" />
                                <span v-if="errors.start_date" class="field__error">{{ errors.start_date[0] }}</span>
                            </label>
                            <label class="field">
                                <span class="field__label">End</span>
                                <input class="field__input" type="date" name="end_date" v-model="form.end_date" />
                                <span v-if="errors.end_date" class="field__error">{{ errors.end_date[0] }}</span>
                            </label>
                        </div>

                        <fieldset class="checklist checklist--criteria">
                            <legend class="field__label">Acceptance criteria</legend>
                            <div
                                v-for="(item, index) in form.acceptance_criteria"
                                :key="index"
                                class="checklist__item"
                            >
                                <input type="checkbox" v-model="item.done" />
                                <input type="text" class="checklist__text field__input" v-model="item.text" />
                                <button
                                    type="button"
                                    class="btn btn--danger"
                                    @click="removeItem(form.acceptance_criteria, index)"
                                >Remove</button>
                            </div>
                            <button type="button" class="btn checklist__add" @click="addItem(form.acceptance_criteria)">
                                Add criterion
                            </button>
                        </fieldset>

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

            <p v-if="saved" class="sprint-detail__saved" role="status">Saved.</p>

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
                :sprint="sprint"
                :work-packages="workPackages.items"
                :open-sprints="openSprints"
                :busy="acting"
                :error="closeError"
                @confirm="doClose"
                @cancel="closing = false"
            />
        </template>
    </section>
</template>
