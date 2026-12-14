<script setup>
import { computed, reactive } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { today } from '../../../shared/dates.js';
import { useSprintsStore } from '../stores/sprints.js';
import { useStoriesStore } from '../../stories/stores/stories.js';
import { slugify } from '../../../shared/text.js';
import { storyPill } from '../../stories/storyStatus.js';
import { moveRefusal } from '../moves.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';

// Plan a new sprint from the Sprints page: name, goal, dates, and optionally
// stories from the backlog. It is proposed; the product owner approves it,
// which starts it. It is the sprints store's `new` dialog and closes through
// the store; the created sprint is emitted so the page opens it. A picked story
// in another proposed sprint is taken out of it only once confirmed: a warning
// naming that sprint asks first, and Continue proposes again with the move.
const emit = defineEmits(['created']);

const sprintsStore = useSprintsStore();
const close = () => sprintsStore.show(null);
// The project's stories are the stories store's, loaded with the project.
const storiesStore = useStoriesStore();

// Only stories nobody has planned yet can join a new sprint; each shows its
// status, as a product owner may plan one that is not ready yet on purpose.
const offered = computed(() => storiesStore.items.filter((s) => ['backlog', 'shaping', 'ready'].includes(s.status)));

// The dialog's draft: what is typed, how the last save went, and the warning
// of a move waiting for confirmation. Both dates start on today.
const state = reactive({
    form: { name: '', goal: '', start_date: today(), end_date: today(), stories: [] },
    busy: false,
    error: null,
    move: null,
});

function confirmMove() {
    state.move = null;
    propose(true);
}

async function propose(move = false) {
    const { form } = state;
    state.busy = true;
    state.error = null;
    try {
        const sprint = await sprintsStore.create({
            name: form.name,
            slug: slugify(form.name),
            goal: form.goal,
            start_date: form.start_date,
            end_date: form.end_date,
            stories: form.stories,
            ...(move ? { move: true } : {}),
        });
        close();
        emit('created', sprint);
    } catch (e) {
        const errors = e instanceof ApiError ? e.body?.errors : null;
        state.move = moveRefusal(e);
        if (!state.move) {
            state.error = errors ? Object.values(errors)[0][0] : 'Could not plan the sprint. Please try again.';
        }
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="close">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Plan a new sprint">
            <button type="button" class="modal__close" aria-label="Close" @click="close">&times;</button>
            <h3 class="modal__heading">Plan a new sprint</h3>
            <form class="form" @submit.prevent="propose()">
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
                        <input v-model="state.form.start_date" class="field__input" type="date" name="start_date" />
                    </label>
                    <label class="field">
                        <span class="field__label">End</span>
                        <input v-model="state.form.end_date" class="field__input" type="date" name="end_date" />
                    </label>
                </div>
                <fieldset v-if="offered.length" class="checklist">
                    <legend class="field__label">Stories from the backlog</legend>
                    <label v-for="story in offered" :key="story.slug" class="checklist__item">
                        <input v-model="state.form.stories" type="checkbox" :value="story.slug" />
                        <span class="row__main"><span>{{ story.title }}</span><span class="row__slug">{{ story.slug }}</span></span>
                        <span class="badge">{{ storyPill(story.status) }}</span>
                    </label>
                </fieldset>
                <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
                <div class="form__actions">
                    <button type="button" class="btn" @click="close">Cancel</button>
                    <button type="submit" class="btn btn--primary" :disabled="state.busy">Propose sprint</button>
                </div>
            </form>
        </div>

        <ConfirmDialog
            v-if="state.move"
            title="Move story"
            :message="state.move"
            confirm-label="Continue"
            cancel-label="Cancel"
            @confirm="confirmMove"
            @cancel="state.move = null"
        />
    </div>
</template>
