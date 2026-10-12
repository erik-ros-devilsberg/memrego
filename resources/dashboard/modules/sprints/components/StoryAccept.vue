<script setup>
import { ref } from 'vue';
import { useStoriesStore } from '../../stories/stores/stories.js';
import AcceptStoryDialog from './AcceptStoryDialog.vue';

// Accept on a ready story: the primary button and the Definition of Done check
// behind it. One flow wherever a story can be accepted (the sprint backlog, the
// Sprints fold-out, the sign-off dialog); the accepted story is emitted.
const props = defineProps({
    slug: { type: String, required: true },
    story: { type: Object, required: true },
    definitionOfDone: { type: Array, default: () => [] },
});

const emit = defineEmits(['accepted']);

const storiesStore = useStoriesStore();

const checking = ref(false);
const busy = ref(false);
const error = ref(null);

function start() {
    error.value = null;
    checking.value = true;
}

async function accept() {
    busy.value = true;
    error.value = null;
    try {
        const accepted = await storiesStore.accept(props.slug, props.story.slug);
        checking.value = false;
        emit('accepted', accepted);
    } catch {
        error.value = 'Could not accept the story. Please try again.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <!-- Once accepted it stays where it was, saying so. -->
    <button v-if="story.status === 'done'" type="button" class="btn" disabled>Accepted</button>
    <!-- Plain: it repeats on every ready story, and the row's ready stripe already marks it. -->
    <button v-else type="button" class="btn" @click="start">Accept</button>
    <AcceptStoryDialog
        v-if="checking"
        :story="story"
        :items="definitionOfDone"
        :busy="busy"
        :error="error"
        @confirm="accept"
        @cancel="checking = false"
    />
</template>
