<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { ApiError } from '../api.js';
import { dateRange } from '../dates.js';
import { sprintStatusLabel } from '../sprintStatus.js';
import { useSprintsStore } from '../stores/sprints.js';
import { useStoriesStore } from '../stores/stories.js';
import { slugify } from '../text.js';

// Plan a story: pick a proposed or running sprint, plan a new sprint with it,
// or send it back to the backlog. One PUT on the story does the move (the API
// takes it out of any other open sprint and sets its status), so a save emits
// the fresh story with its new sprint.
const props = defineProps({
    slug: { type: String, required: true },
    story: { type: Object, required: true },
});

const emit = defineEmits(['saved', 'close']);

const PICKABLE = ['proposed', 'in_progress', 'approved'];

const sprintsStore = useSprintsStore();
const storiesStore = useStoriesStore();
const bucket = sprintsStore.for(props.slug);

onMounted(() => sprintsStore.load(props.slug));

const sprints = computed(() =>
    bucket.sprints
        .filter((s) => PICKABLE.includes(s.status))
        .sort((a, b) => PICKABLE.indexOf(a.status) - PICKABLE.indexOf(b.status)),
);

const busy = ref(false);
const error = ref(null);

function messageFrom(e) {
    const errors = e instanceof ApiError ? e.body?.errors : null;
    return errors ? Object.values(errors)[0][0] : 'Could not plan the story. Please try again.';
}

async function plan(sprintSlug) {
    busy.value = true;
    error.value = null;
    try {
        emit('saved', await storiesStore.plan(props.slug, props.story.slug, sprintSlug));
    } catch (e) {
        error.value = messageFrom(e);
    } finally {
        busy.value = false;
    }
}

// "Plan a new sprint": propose one, then put the story in it.
const planning = ref(false);
const form = reactive({ name: '', goal: '', start_date: '', end_date: '' });

async function proposeSprint() {
    busy.value = true;
    error.value = null;
    try {
        const sprint = await sprintsStore.create(props.slug, { ...form, slug: slugify(form.name) });
        emit('saved', await storiesStore.plan(props.slug, props.story.slug, sprint.slug));
    } catch (e) {
        error.value = messageFrom(e);
    } finally {
        busy.value = false;
    }
}

function meta(sprint) {
    const status = sprintStatusLabel(sprint.status);
    return [status.charAt(0).toUpperCase() + status.slice(1), dateRange(sprint.start_date, sprint.end_date)]
        .filter(Boolean)
        .join(' · ');
}
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div v-if="!planning" class="modal" role="dialog" aria-modal="true" aria-label="Add to sprint">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <h3 class="modal__heading">Add to sprint</h3>

            <p v-if="bucket.loading" class="row__meta">Loading sprints…</p>
            <ul class="rows modal__list">
                <li v-for="sprint in sprints" :key="sprint.id">
                    <button
                        type="button"
                        :class="['row', 'row--link', { 'row--selected': story.sprint?.slug === sprint.slug }]"
                        :aria-current="story.sprint?.slug === sprint.slug ? 'true' : undefined"
                        :disabled="busy"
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
                    <button type="button" class="row row--link row--add" @click="planning = true">
                        <span class="row__main">
                            <span class="row__title">Plan a new sprint</span>
                            <span class="row__meta">Start one with this story</span>
                        </span>
                    </button>
                </li>
            </ul>

            <p v-if="error" class="field__error" role="alert">{{ error }}</p>
            <div class="form__actions form__actions--split">
                <button v-if="story.sprint" type="button" class="btn" :disabled="busy" @click="plan(null)">Back to the backlog</button>
                <div class="form__actions__right">
                    <button type="button" class="btn" @click="emit('close')">Cancel</button>
                </div>
            </div>
        </div>

        <div v-else class="modal" role="dialog" aria-modal="true" aria-label="Plan a new sprint">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <h3 class="modal__heading">Plan a new sprint</h3>
            <form class="form" @submit.prevent="proposeSprint">
                <label class="field">
                    <span class="field__label">Name</span>
                    <input v-model="form.name" class="field__input" name="name" required />
                </label>
                <label class="field">
                    <span class="field__label">Goal</span>
                    <textarea v-model="form.goal" class="field__input" name="goal" rows="3"></textarea>
                </label>
                <div class="sprint-detail__dates">
                    <label class="field">
                        <span class="field__label">Start</span>
                        <input v-model="form.start_date" class="field__input" type="date" name="start_date" required />
                    </label>
                    <label class="field">
                        <span class="field__label">End</span>
                        <input v-model="form.end_date" class="field__input" type="date" name="end_date" required />
                    </label>
                </div>
                <p v-if="error" class="field__error" role="alert">{{ error }}</p>
                <div class="form__actions">
                    <button type="button" class="btn" @click="planning = false">Back</button>
                    <button type="submit" class="btn btn--primary" :disabled="busy">Propose sprint</button>
                </div>
            </form>
        </div>
    </div>
</template>
