<script setup>
import { onMounted, onBeforeUnmount, useTemplateRef } from 'vue';

// A bespoke HTML confirmation dialog for destructive actions (revoke a token,
// remove a member, etc.). It is deliberately not the browser's native confirm:
// it renders in the app's own modal shell so the copy, the danger accent, and
// the focus behaviour are all under our control. The default slot holds what
// the action needs besides a yes (a password, say), below the message.
defineProps({
    // Short dialog title, e.g. "Revoke token".
    title: { type: String, required: true },
    // The body question / consequence, e.g. "This cannot be undone."
    message: { type: String, default: '' },
    // Label on the confirming button.
    confirmLabel: { type: String, default: 'Confirm' },
    // Label on the dismissing button.
    cancelLabel: { type: String, default: 'Cancel' },
    // While the slot still needs an answer, the confirming button waits.
    confirmDisabled: { type: Boolean, default: false },
});

const emit = defineEmits(['confirm', 'cancel']);

// Focus the confirm button on open so Enter confirms and Tab stays in-dialog.
const confirmButton = useTemplateRef('confirmButton');

function onKey(e) {
    if (e.key === 'Escape') {
        emit('cancel');
    }
}

onMounted(() => {
    confirmButton.value?.focus();
    document.addEventListener('keydown', onKey);
});

onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <div class="modal-overlay" @click.self="emit('cancel')">
        <div
            class="modal modal--confirm"
            role="alertdialog"
            aria-modal="true"
            :aria-label="title"
        >
            <button type="button" class="modal__close" aria-label="Close" @click="emit('cancel')">&times;</button>
            <h3 class="modal__heading">{{ title }}</h3>
            <p v-if="message" class="modal__message">{{ message }}</p>
            <slot />
            <div class="form__actions">
                <button type="button" class="btn" @click="emit('cancel')">{{ cancelLabel }}</button>
                <button
                    ref="confirmButton"
                    type="button"
                    class="btn btn--danger"
                    :disabled="confirmDisabled"
                    @click="emit('confirm')"
                >{{ confirmLabel }}</button>
            </div>
        </div>
    </div>
</template>
