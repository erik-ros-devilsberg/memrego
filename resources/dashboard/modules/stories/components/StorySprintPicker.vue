<script setup>
import { computed, reactive } from 'vue';
import { dateRange } from '../../../shared/dates.js';
import { sprintStatusLabel } from '../../sprints/sprintStatus.js';
import { useSprintsStore } from '../../sprints/stores/sprints.js';
import { useStoriesStore } from '../stores/stories.js';
import { moveRefusal } from '../../sprints/moves.js';
import { refusalText } from '../../../shared/refusal.js';
import ConfirmDialog from '../../../shared/components/ConfirmDialog.vue';
import PopUp from '../../../shared/components/PopUp.vue';
import SprintForm from '../../sprints/components/SprintForm.vue';

// Plan a story: pick a proposed or running sprint, plan a new sprint with it,
// or send it back to the backlog. One PUT on the story does the move (the API
// takes it out of the sprint it is in and sets its status); the stories store
// applies the story it returns and the dialog closes. Out of a proposed sprint
// the API wants the move confirmed: a warning naming that sprint asks first,
// and Continue sends the same write again with the move confirmed.
const props = defineProps({
    story: { type: Object, required: true },
});

const PICKABLE = ['proposed', 'in_progress'];

// The project's sprints are the sprints store's, loaded with the project.
const sprintsStore = useSprintsStore();
const storiesStore = useStoriesStore();

const sprints = computed(() =>
    sprintsStore.items
        .filter((s) => PICKABLE.includes(s.status))
        .sort((a, b) => PICKABLE.indexOf(a.status) - PICKABLE.indexOf(b.status)),
);

// The dialog's own state: which step shows, how the last save went, and the
// move waiting for confirmation (its warning and the write to send again).
const state = reactive({
    planning: false,
    busy: false,
    error: null,
    move: null,
});

// `write(move)` sends the plan, `move` confirming a move out of a proposed sprint.
async function save(write, move = false) {
    state.busy = true;
    state.error = null;
    try {
        await write(move);
        storiesStore.show(null);
    } catch (e) {
        const warning = moveRefusal(e);
        if (warning) {
            state.move = { warning, write };
        } else {
            state.error = refusalText(e, 'Could not plan the story. Please try again.');
        }
    } finally {
        state.busy = false;
    }
}

function confirmMove() {
    const { write } = state.move;
    state.move = null;
    save(write, true);
}

function plan(sprintSlug) {
    save((move) => storiesStore.plan(props.story.slug, sprintSlug, move));
}

// A new sprint is proposed: the story goes in it. The form makes way for the
// list, which then holds the sprint, so a refused or cancelled move proposes
// nothing twice.
function planned(sprint) {
    state.planning = false;
    plan(sprint.slug);
}

function meta(sprint) {
    const status = sprintStatusLabel(sprint.status);
    return [status.charAt(0).toUpperCase() + status.slice(1), dateRange(sprint.start_date, sprint.end_date)]
        .filter(Boolean)
        .join(' · ');
}
</script>

<template>
    <PopUp :title="state.planning ? 'Plan a new sprint' : 'Add to sprint'" @close="storiesStore.show(null)">
        <SprintForm v-if="state.planning" :fields="['name', 'goal', 'dates']" cancel-label="Back" @saved="planned" @cancel="state.planning = false" />
        <template v-else>
            <p v-if="sprintsStore.loading" class="row__meta">Loading sprints…</p>
            <ul class="rows modal__list">
                <li v-for="sprint in sprints" :key="sprint.id">
                    <button
                        type="button"
                        :class="['row', 'row--link', { 'row--selected': story.sprint?.slug === sprint.slug }]"
                        :aria-current="story.sprint?.slug === sprint.slug ? 'true' : undefined"
                        :disabled="state.busy"
                        :data-sprint="sprint.slug"
                        @click="plan(sprint.slug)"
                    >
                        <span class="row__main">
                            <span class="row__title">{{ sprint.name }}</span>
                            <span class="row__meta">{{ meta(sprint) }}</span>
                        </span>
                    </button>
                </li>
                <li>
                    <button type="button" class="row row--link row--add" data-action="plan-a-new-sprint" @click="state.planning = true">
                        <span class="row__title">Plan a new sprint</span>
                    </button>
                </li>
            </ul>

            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
            <div class="form__actions form__actions--split">
                <button v-if="story.sprint" type="button" class="btn" :disabled="state.busy" data-action="back-to-the-backlog" @click="plan(null)">Back to the backlog</button>
                <div class="form__actions__right">
                    <button type="button" class="btn" data-action="cancel" @click="storiesStore.show(null)">Cancel</button>
                </div>
            </div>
        </template>

        <ConfirmDialog
            v-if="state.move"
            title="Move story"
            :message="state.move.warning"
            confirm-label="Continue"
            @confirm="confirmMove"
            @cancel="state.move = null"
        />
    </PopUp>
</template>
