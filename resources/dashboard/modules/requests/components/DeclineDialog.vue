<script setup>
import { reactive } from 'vue';
import { useSubmissionsStore } from '../stores/submissions.js';

// Decline a request, with an optional reason the requester sees. Declining is
// reversible (Back to new), so this is a plain modal rather than a ConfirmDialog.
const props = defineProps({
    submission: { type: Object, required: true },
});

const emit = defineEmits(['close']);

const submissionsStore = useSubmissionsStore();

// The draft: the reason being typed, and how the last try went.
const state = reactive({ reason: '', busy: false, failed: false });

async function decline() {
    state.busy = true;
    state.failed = false;
    try {
        await submissionsStore.decline(props.submission.id, state.reason.trim());
        emit('close');
    } catch {
        state.failed = true;
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <div class="modal-overlay" @click.self="emit('close')">
        <div class="modal" role="dialog" aria-modal="true" aria-label="Decline request">
            <button type="button" class="modal__close" aria-label="Close" @click="emit('close')">&times;</button>
            <h3 class="modal__heading">Decline request</h3>
            <p class="modal__message">It moves to declined and leaves the queue. You can reopen it later.</p>
            <label class="field">
                <span class="field__label">Reason (optional, the requester sees it)</span>
                <textarea
                    v-model="state.reason"
                    class="field__input"
                    rows="3"
                    maxlength="1000"
                    placeholder="e.g. Covered by the new sprint page, or out of scope for now"
                ></textarea>
            </label>
            <p v-if="state.failed" class="field__error" role="alert">Could not decline the request. Please try again.</p>
            <div class="form__actions">
                <button type="button" class="btn" @click="emit('close')">Cancel</button>
                <button type="button" class="btn btn--primary" :disabled="state.busy" @click="decline">Decline</button>
            </div>
        </div>
    </div>
</template>
