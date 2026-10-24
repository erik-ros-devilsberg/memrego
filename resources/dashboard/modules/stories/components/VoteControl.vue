<script setup>
import { reactive } from 'vue';
import { useStoriesStore } from '../stores/stories.js';

// A compact up/down vote control on the story page. It writes through the
// stories store, which applies the fresh tally to the story row, so the page
// (which reads that row) shows it at once.
const props = defineProps({
    story: { type: Object, required: true },
});

const storiesStore = useStoriesStore();
const state = reactive({ busy: false });

// Clicking the already-active direction withdraws the vote; any other click
// casts (or switches to) that direction. A vote is low-stakes, so no confirm.
async function cast(direction) {
    if (state.busy) {
        return;
    }
    state.busy = true;
    try {
        if (props.story.my_vote === direction) {
            await storiesStore.withdrawVote(props.story.slug);
        } else {
            await storiesStore.vote(props.story.slug, direction);
        }
    } catch {
        // Non-critical: leave the current tally in place; the next load reconciles.
    } finally {
        state.busy = false;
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
            :disabled="state.busy"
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
            :disabled="state.busy"
            aria-label="Vote down"
            title="Vote down"
            @click="cast('down')"
        >&#9660;</button>
    </div>
</template>
