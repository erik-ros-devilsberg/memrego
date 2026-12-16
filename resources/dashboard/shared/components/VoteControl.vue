<script setup>
// A compact up/down vote control: both counts between the arrows, the viewer's
// own direction pressed. Clicking your own direction again asks to withdraw;
// any other click asks to vote that way. The caller writes the vote and hands
// back the new tally. A vote is low-stakes, so there is no confirmation.
const props = defineProps({
    up: { type: Number, required: true },
    down: { type: Number, required: true },
    // The viewer's own vote: 'up', 'down' or null.
    mine: { type: String, default: null },
    disabled: { type: Boolean, default: false },
});

const emit = defineEmits(['vote', 'withdraw']);

function cast(direction) {
    if (props.mine === direction) {
        emit('withdraw');
    } else {
        emit('vote', direction);
    }
}
</script>

<template>
    <div class="vote-control">
        <button
            type="button"
            class="vote-control__btn vote-control__btn--up"
            :class="{ 'vote-control__btn--active': mine === 'up' }"
            :aria-pressed="mine === 'up'"
            :disabled="disabled"
            aria-label="Vote up"
            title="Vote up"
            @click="cast('up')"
            data-action="vote-up"
        >&#9650;</button>
        <span class="vote-control__count">{{ up }}</span>
        <span class="vote-control__sep">/</span>
        <span class="vote-control__count">{{ down }}</span>
        <button
            type="button"
            class="vote-control__btn vote-control__btn--down"
            :class="{ 'vote-control__btn--active': mine === 'down' }"
            :aria-pressed="mine === 'down'"
            :disabled="disabled"
            aria-label="Vote down"
            title="Vote down"
            @click="cast('down')"
            data-action="vote-down"
        >&#9660;</button>
    </div>
</template>
