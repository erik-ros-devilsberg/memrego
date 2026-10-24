<script setup>
import { computed, onMounted, reactive } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { dateRange } from '../../../shared/dates.js';
import { sprintStatusLabel } from '../../sprints/sprintStatus.js';
import { useSprintsStore } from '../../sprints/stores/sprints.js';
import { useStoriesStore } from '../stores/stories.js';
import { slugify } from '../../../shared/text.js';

// Plan a story: pick a proposed or running sprint, plan a new sprint with it,
// or send it back to the backlog. One PUT on the story does the move (the API
// takes it out of any other open sprint and sets its status); the stories
// store applies the story it returns and the dialog closes.
const props = defineProps({
    slug: { type: String, required: true },
    story: { type: Object, required: true },
});

const PICKABLE = ['proposed', 'in_progress'];

const sprintsStore = useSprintsStore();
const storiesStore = useStoriesStore();
const bucket = sprintsStore.for(props.slug);

onMounted(() => sprintsStore.load(props.slug));

const sprints = computed(() =>
    bucket.sprints
        .filter((s) => PICKABLE.includes(s.status))
        .sort((a, b) => PICKABLE.indexOf(a.status) - PICKABLE.indexOf(b.status)),
);

// The dialog's draft: which step shows, the new sprint being written and how
// the last save went.
const state = reactive({
    planning: false,
    form: { name: '', goal: '', start_date: '', end_date: '' },
    busy: false,
    error: null,
});

function messageFrom(e) {
    const errors = e instanceof ApiError ? e.body?.errors : null;
    return errors ? Object.values(errors)[0][0] : 'Could not plan the story. Please try again.';
}

async function save(write) {
    state.busy = true;
    state.error = null;
    try {
        await write();
        storiesStore.show(null);
    } catch (e) {
        state.error = messageFrom(e);
    } finally {
        state.busy = false;
    }
}

function plan(sprintSlug) {
    save(() => storiesStore.plan(props.story.slug, sprintSlug));
}

// "Plan a new sprint": propose one, then put the story in it.
function proposeSprint() {
    const { form } = state;
    save(async () => {
        const sprint = await sprintsStore.create(props.slug, { ...form, slug: slugify(form.name) });
        await storiesStore.plan(props.story.slug, sprint.slug);
    });
}

function meta(sprint) {
    const status = sprintStatusLabel(sprint.status);
    return [status.charAt(0).toUpperCase() + status.slice(1), dateRange(sprint.start_date, sprint.end_date)]
        .filter(Boolean)
        .join(' · ');
}
</script>

<template>
    <div class="modal-overlay" @click.self="storiesStore.show(null)">
        <div v-if="!state.planning" class="modal" role="dialog" aria-modal="true" aria-label="Add to sprint">
            <button type="button" class="modal__close" aria-label="Close" @click="storiesStore.show(null)">&times;</button>
            <h3 class="modal__heading">Add to sprint</h3>

            <p v-if="bucket.loading" class="row__meta">Loading sprints…</p>
            <ul class="rows modal__list">
                <li v-for="sprint in sprints" :key="sprint.id">
                    <button
                        type="button"
                        :class="['row', 'row--link', { 'row--selected': story.sprint?.slug === sprint.slug }]"
                        :aria-current="story.sprint?.slug === sprint.slug ? 'true' : undefined"
                        :disabled="state.busy"
                        data-sprint
                        @click="plan(sprint.slug)"
                    >
                        <span class="row__main">
                            <span class="row__title">{{ sprint.name }}</span>
                            <span class="row__meta">{{ meta(sprint) }}</span>
                        </span>
                    </button>
                </li>
                <li>
                    <button type="button" class="row row--link row--add" @click="state.planning = true">
                        <span class="row__title">Plan a new sprint</span>
                    </button>
                </li>
            </ul>

            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
            <div class="form__actions form__actions--split">
                <button v-if="story.sprint" type="button" class="btn" :disabled="state.busy" @click="plan(null)">Back to the backlog</button>
                <div class="form__actions__right">
                    <button type="button" class="btn" @click="storiesStore.show(null)">Cancel</button>
                </div>
            </div>
        </div>

        <div v-else class="modal" role="dialog" aria-modal="true" aria-label="Plan a new sprint">
            <button type="button" class="modal__close" aria-label="Close" @click="storiesStore.show(null)">&times;</button>
            <h3 class="modal__heading">Plan a new sprint</h3>
            <form class="form" @submit.prevent="proposeSprint">
                <label class="field">
                    <span class="field__label">Name</span>
                    <input v-model="state.form.name" class="field__input" name="name" required />
                </label>
                <label class="field">
                    <span class="field__label">Goal</span>
                    <textarea v-model="state.form.goal" class="field__input" name="goal" rows="3"></textarea>
                </label>
                <div class="columns columns--half">
                    <label class="field">
                        <span class="field__label">Start</span>
                        <input v-model="state.form.start_date" class="field__input" type="date" name="start_date" required />
                    </label>
                    <label class="field">
                        <span class="field__label">End</span>
                        <input v-model="state.form.end_date" class="field__input" type="date" name="end_date" required />
                    </label>
                </div>
                <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
                <div class="form__actions">
                    <button type="button" class="btn" @click="state.planning = false">Back</button>
                    <button type="submit" class="btn btn--primary" :disabled="state.busy">Propose sprint</button>
                </div>
            </form>
        </div>
    </div>
</template>
