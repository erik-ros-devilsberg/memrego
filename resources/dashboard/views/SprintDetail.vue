<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { apiGet, apiPatch, ApiError } from '../api.js';
import { sprintStatusLabel } from '../sprintStatus.js';

const props = defineProps({
    slug: { type: String, required: true },
    sprintSlug: { type: String, required: true },
});

const sprint = ref(null);
const loading = ref(true);
const noAccess = ref(false);

// Editable form. The two checklists hold plain `{text, done}` rows that the
// editor mutates directly; they're cloned from the API response so editing
// never touches the loaded sprint until a save lands.
const form = reactive({
    name: '',
    goal: '',
    risks: '',
    acceptance_criteria: [],
    tasks: [],
});

const errors = ref({});
const formError = ref(null);
const submitting = ref(false);
const saved = ref(false);
const confirmingCancel = ref(false);
const acting = ref(false);

function cloneItems(items) {
    return (Array.isArray(items) ? items : []).map((i) => ({
        text: i.text ?? '',
        done: !!i.done,
    }));
}

function hydrate(data) {
    sprint.value = data;
    form.name = data.name ?? '';
    form.goal = data.goal ?? '';
    form.risks = data.risks ?? '';
    form.acceptance_criteria = cloneItems(data.acceptance_criteria);
    form.tasks = cloneItems(data.tasks);
}

async function load() {
    loading.value = true;
    noAccess.value = false;
    try {
        const payload = await apiGet(`/api/projects/${props.slug}/sprints/${props.sprintSlug}`);
        hydrate(payload.data);
    } catch (e) {
        // 404/403 (and any failure) collapse to a friendly no-access view.
        noAccess.value = true;
        void e;
    } finally {
        loading.value = false;
    }
}

onMounted(load);

// Approve is offered until a sprint is approved/done/cancelled; Cancel is
// offered on proposed and approved sprints. No per-user gating — clients never
// see sprints and agents don't use the dashboard, so admin/team see all controls.
const canApprove = computed(
    () => sprint.value && !['approved', 'done', 'cancelled'].includes(sprint.value.status),
);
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
            tasks: form.tasks,
        };
        const payload = await apiPatch(
            `/api/projects/${props.slug}/sprints/${props.sprintSlug}`,
            body,
        );
        hydrate(payload.data);
        saved.value = true;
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

// Approve / cancel hit dedicated endpoints and return the fresh sprint, which
// we hydrate so the status (and the available controls) update without a reload.
async function transition(action) {
    acting.value = true;
    formError.value = null;
    try {
        const payload = await apiPatch(
            `/api/projects/${props.slug}/sprints/${props.sprintSlug}/${action}`,
        );
        hydrate(payload.data);
    } catch {
        formError.value = `Could not ${action} the sprint. Please try again.`;
    } finally {
        acting.value = false;
    }
}

async function approve() {
    await transition('approve');
}

async function doCancel() {
    confirmingCancel.value = false;
    await transition('cancel');
}
</script>

<template>
    <section class="sprint-detail">
        <router-link class="sprint-detail__back" :to="`/projects/${slug}`">← Back to project</router-link>

        <p v-if="loading" class="sprint-detail__status">Loading sprint…</p>

        <div v-else-if="noAccess" class="sprint-detail__no-access">
            <h1 class="sprint-detail__heading">No access</h1>
            <p>You don't have access to this sprint, or it doesn't exist.</p>
        </div>

        <template v-else-if="sprint">
            <header class="sprint-detail__header">
                <h1 class="sprint-detail__heading">{{ sprint.name }}</h1>
                <span :class="['badge', `badge--sprint-${sprint.status}`]">
                    {{ sprintStatusLabel(sprint.status) }}
                </span>
            </header>

            <div class="sprint-detail__actions">
                <button
                    v-if="canApprove"
                    type="button"
                    class="btn btn--primary sprint-detail__approve"
                    :disabled="acting"
                    @click="approve"
                >Approve</button>
                <button
                    v-if="canCancel"
                    type="button"
                    class="btn btn--outline sprint-detail__cancel"
                    :disabled="acting"
                    @click="confirmingCancel = true"
                >Cancel sprint</button>
            </div>

            <!-- Cancel confirmation prompt. -->
            <div v-if="confirmingCancel" class="sprint-detail__confirm" role="dialog" aria-label="Confirm cancel">
                <p>Cancel this sprint? Its linked stories return to the backlog.</p>
                <button type="button" class="btn btn--primary sprint-detail__confirm-cancel" :disabled="acting" @click="doCancel">
                    Yes, cancel it
                </button>
                <button type="button" class="btn btn--outline sprint-detail__abort-cancel" @click="confirmingCancel = false">
                    Keep sprint
                </button>
            </div>

            <form class="form sprint-detail__form" @submit.prevent="save">
                <p v-if="formError" class="sprint-detail__error">{{ formError }}</p>

                <label class="field">
                    <span class="field__label">Name</span>
                    <input class="field__input" name="name" v-model="form.name" required />
                    <span v-if="errors.name" class="sprint-detail__error">{{ errors.name[0] }}</span>
                </label>

                <label class="field">
                    <span class="field__label">Goal</span>
                    <textarea class="field__input" name="goal" v-model="form.goal" rows="4"></textarea>
                    <span v-if="errors.goal" class="sprint-detail__error">{{ errors.goal[0] }}</span>
                </label>

                <!-- Acceptance-criteria checklist editor. -->
                <fieldset class="checklist checklist--criteria">
                    <legend class="field__label">Acceptance criteria</legend>
                    <div
                        v-for="(item, index) in form.acceptance_criteria"
                        :key="index"
                        class="checklist__item"
                    >
                        <input type="checkbox" class="checklist__toggle" v-model="item.done" />
                        <input type="text" class="checklist__text field__input" v-model="item.text" />
                        <button
                            type="button"
                            class="btn btn--outline checklist__remove"
                            @click="removeItem(form.acceptance_criteria, index)"
                        >Remove</button>
                    </div>
                    <button type="button" class="btn btn--outline checklist__add" @click="addItem(form.acceptance_criteria)">
                        Add criterion
                    </button>
                </fieldset>

                <!-- Tasks checklist editor (same shape as criteria). -->
                <fieldset class="checklist checklist--tasks">
                    <legend class="field__label">Tasks</legend>
                    <div
                        v-for="(item, index) in form.tasks"
                        :key="index"
                        class="checklist__item"
                    >
                        <input type="checkbox" class="checklist__toggle" v-model="item.done" />
                        <input type="text" class="checklist__text field__input" v-model="item.text" />
                        <button
                            type="button"
                            class="btn btn--outline checklist__remove"
                            @click="removeItem(form.tasks, index)"
                        >Remove</button>
                    </div>
                    <button type="button" class="btn btn--outline checklist__add" @click="addItem(form.tasks)">
                        Add task
                    </button>
                </fieldset>

                <label class="field">
                    <span class="field__label">Risks &amp; open questions</span>
                    <textarea class="field__input" name="risks" v-model="form.risks" rows="3"></textarea>
                    <span v-if="errors.risks" class="sprint-detail__error">{{ errors.risks[0] }}</span>
                </label>

                <div class="form__actions">
                    <button type="submit" class="btn btn--primary sprint-detail__save" :disabled="submitting">Save</button>
                </div>

                <p v-if="saved" class="sprint-detail__saved" role="status">Saved.</p>
            </form>

            <!-- Linked stories, each click-through to its edit view. -->
            <div class="sprint-detail__stories">
                <h2 class="sprint-detail__stories-title">Linked stories</h2>
                <p v-if="!sprint.stories || sprint.stories.length === 0" class="sprint-detail__stories-empty">
                    No stories linked to this sprint.
                </p>
                <ul v-else class="sprint-detail__story-list">
                    <li v-for="story in sprint.stories" :key="story.slug" class="sprint-detail__story-row">
                        <router-link
                            class="sprint-detail__story"
                            :to="`/projects/${slug}/stories/${story.slug}`"
                        >{{ story.title }}</router-link>
                        <span class="sprint-detail__story-status">{{ story.status }}</span>
                    </li>
                </ul>
            </div>
        </template>
    </section>
</template>
