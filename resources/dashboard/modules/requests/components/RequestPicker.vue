<script setup>
import { reactive } from 'vue';
import { useSubmissionsStore } from '../stores/submissions.js';
import { requestNumber } from '../submissionStatus.js';

// Pick an open request to link to a story (the story page, product owners
// only; the API refuses anyone else). Lists the project's new requests from
// the requests store; the link goes through it, like Add to story on a request.
const props = defineProps({
    storyId: { type: Number, required: true },
});

const emit = defineEmits(['linked', 'close']);

const submissionsStore = useSubmissionsStore();
const state = reactive({ error: null });

async function link(request) {
    state.error = null;
    try {
        await submissionsStore.attachStory(request.id, props.storyId);
        emit('linked');
    } catch {
        state.error = 'Could not link the request. Please try again.';
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Link a request">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <h3 class="modal__heading">Link a request</h3>
            <p v-if="submissionsStore.loading" class="row__meta">Loading requests…</p>
            <p v-else-if="!submissionsStore.newRequests.length && !state.error" class="row__meta">No open requests.</p>
            <ul v-else class="rows modal__list">
                <li v-for="request in submissionsStore.newRequests" :key="request.id">
                    <button type="button" class="row row--stack row--link" @click="link(request)">
                        <span class="row__title">{{ request.title }}</span>
                        <span class="row__meta"><span class="row__slug">{{ requestNumber(request) }}</span></span>
                    </button>
                </li>
            </ul>
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
        </div>
    </div>
</template>
