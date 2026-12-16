<script setup>
import { computed, reactive } from 'vue';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import { today } from '../../../shared/dates.js';
import { refusedFields } from '../../../shared/refusal.js';
import { slugify } from '../../../shared/text.js';
import { storyPill } from '../../stories/storyStatus.js';
import { useStoriesStore } from '../../stories/stores/stories.js';
import { moveRefusal } from '../moves.js';
import { STARTED_STATUSES } from '../sprintStatus.js';
import { useSprintsStore } from '../stores/sprints.js';

// The one sprint form: it plans a new sprint (no `sprint`; on the Sprints page
// and from a story) and edits one in place on its page, where `fields` says
// which part. A new sprint is proposed, both dates starting on today; the
// product owner approves it, which starts it. Once a sprint runs its dates are
// fixed. A picked story in another proposed sprint is taken out of it only once
// confirmed: a warning naming that sprint asks first, and Continue proposes
// again with the move. The draft is copied once, so a change made elsewhere
// leaves what is typed alone.
const props = defineProps({
    sprint: { type: Object, default: null },
    // Any of name, goal, dates, risks, stories; shown in that order.
    fields: { type: Array, default: () => ['name', 'goal', 'dates', 'stories'] },
    cancelLabel: { type: String, default: 'Cancel' },
});

const emit = defineEmits(['saved', 'cancel']);

const sprintsStore = useSprintsStore();
// The project's stories are the stories store's, loaded with the project.
const storiesStore = useStoriesStore();

const shows = (field) => props.fields.includes(field);
const datesFixed = computed(() => STARTED_STATUSES.includes(props.sprint?.status));
// A field alone stands under its own heading on the page; its label is for screen readers.
const labelClass = computed(() => (props.fields.length > 1 ? 'field__label' : 'visually-hidden'));

// Only stories nobody has planned yet can join a new sprint; each shows its
// status, as a product owner may plan one that is not ready yet on purpose.
const offered = computed(() => storiesStore.items.filter((s) => ['backlog', 'shaping', 'ready'].includes(s.status)));

// What is typed, how the last save went, and the warning of a move waiting for
// confirmation.
const state = reactive({
    form: {
        name: props.sprint?.name ?? '',
        goal: props.sprint?.goal ?? '',
        start_date: props.sprint ? props.sprint.start_date ?? '' : today(),
        end_date: props.sprint ? props.sprint.end_date ?? '' : today(),
        risks: props.sprint?.risks ?? '',
        stories: [],
    },
    busy: false,
    errors: {}, // field -> [messages]
    error: null,
    move: null,
});

// Only the fields on show. An empty date (an old, undated sprint) is left out,
// as the API refuses to clear one.
function body() {
    const { form } = state;
    const dates = datesFixed.value ? [] : ['start_date', 'end_date'].filter((date) => form[date]);
    const names = props.fields.flatMap((field) => (field === 'dates' ? dates : [field]));
    return Object.fromEntries(names.map((name) => [name, form[name]]));
}

function write(move) {
    return props.sprint
        ? sprintsStore.update(props.sprint.slug, body())
        : sprintsStore.create({ ...body(), slug: slugify(state.form.name), ...(move ? { move: true } : {}) });
}

async function save(move = false) {
    state.busy = true;
    state.errors = {};
    state.error = null;
    try {
        emit('saved', await write(move));
    } catch (e) {
        state.move = moveRefusal(e);
        if (!state.move) refuse(e);
    } finally {
        state.busy = false;
    }
}

// A refusal shows under its field; one about anything else, by the buttons.
function refuse(e) {
    const { slug, ...fields } = refusedFields(e) ?? {};
    state.errors = { ...fields, name: fields.name ?? slug };
    const shown = ['name', 'goal', 'start_date', 'end_date', 'risks'];
    const other = Object.entries(fields).find(([field]) => !shown.includes(field));
    if (other) state.error = other[1][0];
    else if (!refusedFields(e)) state.error = 'Could not save the sprint. Please try again.';
}

function confirmMove() {
    state.move = null;
    save(true);
}
</script>

<template>
    <form :class="sprint ? 'stack stack--tight' : 'form'" @submit.prevent="save()">
        <label v-if="shows('name')" class="field">
            <span :class="labelClass">Name</span>
            <input v-model="state.form.name" class="field__input" name="name" required />
            <span v-if="state.errors.name" class="field__error" role="alert">{{ state.errors.name[0] }}</span>
        </label>
        <label v-if="shows('goal')" class="field">
            <span :class="labelClass">Goal</span>
            <textarea v-model="state.form.goal" class="field__input" name="goal" rows="3"></textarea>
            <span v-if="state.errors.goal" class="field__error" role="alert">{{ state.errors.goal[0] }}</span>
        </label>
        <template v-if="shows('dates')">
            <div class="columns columns--half">
                <label class="field">
                    <span class="field__label">Start</span>
                    <input v-model="state.form.start_date" class="field__input" type="date" name="start_date" :required="!sprint" :disabled="datesFixed" />
                    <span v-if="state.errors.start_date" class="field__error" role="alert">{{ state.errors.start_date[0] }}</span>
                </label>
                <label class="field">
                    <span class="field__label">End</span>
                    <input v-model="state.form.end_date" class="field__input" type="date" name="end_date" :required="!sprint" :disabled="datesFixed" />
                    <span v-if="state.errors.end_date" class="field__error" role="alert">{{ state.errors.end_date[0] }}</span>
                </label>
            </div>
            <p v-if="datesFixed" class="row__meta">The dates are fixed once the sprint runs.</p>
        </template>
        <label v-if="shows('risks')" class="field">
            <span :class="labelClass">Risks and open questions</span>
            <textarea v-model="state.form.risks" class="field__input" name="risks" rows="3"></textarea>
            <span v-if="state.errors.risks" class="field__error" role="alert">{{ state.errors.risks[0] }}</span>
        </label>
        <fieldset v-if="shows('stories') && offered.length" class="checklist">
            <legend class="field__label">Stories from the backlog</legend>
            <label v-for="story in offered" :key="story.slug" class="checklist__item">
                <input v-model="state.form.stories" type="checkbox" name="stories" :value="story.slug" />
                <span class="row__main"><span>{{ story.title }}</span><span class="row__slug">{{ story.slug }}</span></span>
                <span class="badge">{{ storyPill(story.status) }}</span>
            </label>
        </fieldset>
        <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
        <div class="form__actions">
            <button type="button" class="btn" data-action="cancel" @click="emit('cancel')">{{ cancelLabel }}</button>
            <button type="submit" class="btn btn--primary" :disabled="state.busy" data-action="save">{{ sprint ? 'Save' : 'Propose sprint' }}</button>
        </div>
    </form>

    <ConfirmDialog
        v-if="state.move"
        title="Move story"
        :message="state.move"
        confirm-label="Continue"
        @confirm="confirmMove"
        @cancel="state.move = null"
    />
</template>
