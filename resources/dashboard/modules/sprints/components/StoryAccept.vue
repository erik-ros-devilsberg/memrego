<script setup>
import { reactive } from 'vue';
import { useStoriesStore } from '../../stories/stores/stories.js';
import AcceptStoryDialog from './AcceptStoryDialog.vue';

// Accept on a ready story: the primary button and the Definition of Done check
// behind it. One flow wherever a story can be accepted (the sprint backlog, the
// sign-off dialog, the story page). The stories store takes the accepted story,
// so wherever it shows, it shows done.
const props = defineProps({
    story: { type: Object, required: true },
    definitionOfDone: { type: Array, default: () => [] },
});

const storiesStore = useStoriesStore();

// Whether the check is open, and how the last accept went.
const state = reactive({ checking: false, busy: false, error: null });

function start() {
    state.error = null;
    state.checking = true;
}

async function accept(ticks) {
    state.busy = true;
    state.error = null;
    try {
        await storiesStore.accept(props.story.slug, ticks);
        state.checking = false;
    } catch {
        state.error = 'Could not accept the story. Please try again.';
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <!-- Once accepted it stays where it was, saying so. -->
    <button v-if="story.status === 'done'" type="button" class="btn" disabled data-action="accepted">Accepted</button>
    <!-- Plain: it repeats on every ready story, and the row's ready stripe already marks it. -->
    <button v-else type="button" class="btn" data-action="accept" @click="start">Accept</button>
    <AcceptStoryDialog
        v-if="state.checking"
        :story="story"
        :items="definitionOfDone"
        :busy="state.busy"
        :error="state.error"
        @confirm="accept"
        @cancel="state.checking = false"
    />
</template>
