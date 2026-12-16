<script setup>
import { computed, reactive } from 'vue';
import { useSprintsStore } from '../stores/sprints.js';
import { useStoriesStore } from '../../stories/stores/stories.js';
import AcceptanceChecklist from './AcceptanceChecklist.vue';
import PopUp from '../../../shared/components/PopUp.vue';

// Signing off (closing) a sprint: every story not accepted goes back to the
// backlog, and work packages stay with the closed sprint. This dialog holds
// the whole decision: it lists what is not accepted; on each ready story,
// Accept unfolds the acceptance checklist in the row (no second dialog), so a
// finished story is never sent back by accident; Back to the backlog moves a
// story out of the sprint at once. It is the sprints store's `close` dialog:
// it closes through the store and shows the store's last failure. An accepted
// or moved story is the stories store's (and the sprint's list follows), so it
// leaves the list.
const props = defineProps({
    sprint: { type: Object, required: true },
    // The sprint's stories, the stories store's rows.
    stories: { type: Array, default: () => [] },
    // Stories whose work packages are all done (storyStatus.js isReady).
    readySlugs: { type: Array, default: () => [] },
    definitionOfDone: { type: Array, default: () => [] },
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['confirm']);

const sprintsStore = useSprintsStore();
const storiesStore = useStoriesStore();
const cancel = () => sprintsStore.show(null);

const returning = computed(() => props.stories.filter((s) => s.status !== 'done'));
const isReady = (story) => props.readySlugs.includes(story.slug);
const anyReady = computed(() => returning.value.some(isReady));

// The one row with its checklist unfolded (by slug), whether its ticks are
// complete and which boxes are ticked, the story being written, and the last
// refusal per story.
const state = reactive({ checking: null, complete: false, ticks: null, busy: null, errors: {} });

const criteria = (story) => story.acceptance_criteria ?? [];
const hasChecks = (story) => criteria(story).length > 0 || props.definitionOfDone.length > 0;

function startAccept(story) {
    state.errors[story.slug] = null;
    if (!hasChecks(story)) {
        accept(story);
        return;
    }
    state.checking = story.slug;
    state.complete = false;
}

function fold() {
    state.checking = null;
}

async function accept(story) {
    const ticks = state.checking === story.slug ? state.ticks : undefined;
    if (await write(story, () => storiesStore.accept(story.slug, ticks), 'Could not accept the story. Please try again.')) {
        fold();
    }
}

// Out of the sprint at once: the dialog is the decision, no second confirmation.
function sendBack(story) {
    return write(story, () => storiesStore.plan(story.slug, null), 'Could not move the story. Please try again.');
}

async function write(story, call, failure) {
    state.busy = story.slug;
    state.errors[story.slug] = null;
    try {
        await call();
        return true;
    } catch {
        state.errors[story.slug] = failure;
        return false;
    } finally {
        state.busy = null;
    }
}
</script>

<template>
    <PopUp :title="`Sign off ${sprint.name}`" data-dialog="sign-off" @close="cancel">
        <template v-if="returning.length">
            <p class="modal__message">
                These stories are not accepted.
                <template v-if="anyReady">Accept the ready ones to keep them, or send</template>
                <template v-else>Send</template>
                a story back to the backlog now; signing off sends back the rest.
            </p>
            <ul class="rows rows--plain">
                <li v-for="s in returning" :key="s.slug" class="row" :class="{ 'row--ready': state.checking === s.slug }">
                    <span class="row__title">{{ s.title }}</span>
                    <span class="row__end">
                        <template v-if="state.checking === s.slug">
                            <button type="button" class="btn" data-action="not-yet" @click="fold">Not yet</button>
                            <button
                                type="button"
                                class="btn btn--primary"
                                :disabled="!state.complete || state.busy === s.slug"
                                @click="accept(s)"
                                data-action="accept"
                            >Accept</button>
                        </template>
                        <!-- Plain: they repeat on every story; the dialog's one primary is Sign off. -->
                        <template v-else>
                            <button type="button" class="btn" :disabled="state.busy === s.slug" data-action="back-to-the-backlog" @click="sendBack(s)">Back to the backlog</button>
                            <button v-if="isReady(s)" type="button" class="btn" :disabled="state.busy === s.slug" data-action="accept" @click="startAccept(s)">Accept</button>
                        </template>
                    </span>
                    <AcceptanceChecklist
                        v-if="state.checking === s.slug"
                        :key="s.slug"
                        v-model:complete="state.complete"
                        v-model:ticks="state.ticks"
                        :criteria="criteria(s)"
                        :items="definitionOfDone"
                    />
                    <p v-if="state.errors[s.slug]" class="field__error" role="alert">{{ state.errors[s.slug] }}</p>
                </li>
            </ul>
        </template>
        <p v-else class="modal__message">Every story is accepted.</p>

        <p v-if="sprintsStore.failure" class="field__error" role="alert">{{ sprintsStore.failure }}</p>

        <div class="form__actions">
            <button type="button" class="btn" data-action="keep-open" @click="cancel">Keep open</button>
            <button type="button" class="btn btn--primary" :disabled="busy" data-action="sign-off" @click="emit('confirm')">Sign off</button>
        </div>
    </PopUp>
</template>
