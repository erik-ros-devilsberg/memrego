<script setup>
import { ref } from 'vue';
import { useStoriesStore } from '../stores/stories.js';

// A compact up/down vote control shared by the story list rows and the story
// detail view. It owns its writes through the stories store (which folds the
// fresh tally back into the cached list) and emits the returned story so a
// parent holding a local copy — the detail view — can re-hydrate.
const props = defineProps({
    slug: { type: String, required: true },
    story: { type: Object, required: true },
});
const emit = defineEmits(['updated']);

const storiesStore = useStoriesStore();
const busy = ref(false);

// Clicking the already-active direction withdraws the vote; any other click
// casts (or switches to) that direction. A vote is low-stakes, so no confirm.
async function cast(direction) {
    if (busy.value) {
        return;
    }
    busy.value = true;
    try {
        const fresh = props.story.my_vote === direction
            ? await storiesStore.withdrawVote(props.slug, props.story.slug)
            : await storiesStore.vote(props.slug, props.story.slug, direction);
        emit('updated', fresh);
    } catch {
        // Non-critical: leave the current tally in place; the next load reconciles.
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="vote-control">
        <button
            type="button"
            class="vote-control__btn vote-control__btn--up"
            :class="{ 'vote-control__btn--active': story.my_vote === 'up' }"
            :aria-pressed="story.my_vote === 'up'"
            :disabled="busy"
            aria-label="Vote up"
            title="Vote up"
            @click="cast('up')"
        >&#9650;</button>
        <span class="vote-control__count">{{ story.up_votes }}</span>
        <span class="vote-control__sep">/</span>
        <span class="vote-control__count">{{ story.down_votes }}</span>
        <button
            type="button"
            class="vote-control__btn vote-control__btn--down"
            :class="{ 'vote-control__btn--active': story.my_vote === 'down' }"
            :aria-pressed="story.my_vote === 'down'"
            :disabled="busy"
            aria-label="Vote down"
            title="Vote down"
            @click="cast('down')"
        >&#9660;</button>
    </div>
</template>
