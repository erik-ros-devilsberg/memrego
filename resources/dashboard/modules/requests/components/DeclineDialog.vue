<script setup>
import { reactive } from 'vue';
import { useSubmissionsStore } from '../stores/submissions.js';
import PopUp from '../../../shared/components/PopUp.vue';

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
    <PopUp title="Decline request" @close="emit('close')">
        <p class="modal__message">It moves to declined and leaves the queue. You can reopen it later.</p>
        <label class="field">
            <span class="field__label">Reason (optional, the requester sees it)</span>
            <textarea
                name="reason"
                v-model="state.reason"
                class="field__input"
                rows="3"
                maxlength="1000"
                placeholder="e.g. Covered by the new sprint page, or out of scope for now"
            ></textarea>
        </label>
        <p v-if="state.failed" class="field__error" role="alert">Could not decline the request. Please try again.</p>
        <div class="form__actions">
            <button type="button" class="btn" data-action="cancel" @click="emit('close')">Cancel</button>
            <button type="button" class="btn btn--primary" :disabled="state.busy" data-action="decline" @click="decline">Decline</button>
        </div>
    </PopUp>
</template>
