<script setup>
import { computed, reactive } from 'vue';
import VoteControl from '../../../shared/components/VoteControl.vue';
import { useSubmissionsStore } from '../stores/submissions.js';

// The votes in a request's row. Any member votes up or down on an open (new or
// promoted) request where the server allows it (`can.vote`: not in an archived
// project); otherwise it shows its tally only.
const props = defineProps({
    submission: { type: Object, required: true },
});

const submissionsStore = useSubmissionsStore();

// The component's own state: whether a vote is on its way.
const state = reactive({ voting: false });
const votable = computed(() => props.submission.can?.vote === true && ['new', 'promoted'].includes(props.submission.status));

async function cast(write) {
    state.voting = true;
    try {
        await write();
    } catch {
        // Non-critical: the tally stays; the next load reconciles.
    } finally {
        state.voting = false;
    }
}
</script>

<template>
    <VoteControl
        :up="submission.up_votes ?? 0"
        :down="submission.down_votes ?? 0"
        :mine="submission.my_vote ?? null"
        :disabled="!votable || state.voting"
        @vote="(direction) => cast(() => submissionsStore.vote(submission.id, direction))"
        @withdraw="cast(() => submissionsStore.withdrawVote(submission.id))"
    />
</template>
