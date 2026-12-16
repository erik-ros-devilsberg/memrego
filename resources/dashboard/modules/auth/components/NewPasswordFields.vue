<script setup>
// The new password, typed twice: on the change and the reset screen.
defineProps({
    autofocus: { type: Boolean, default: false },
});

const password = defineModel('password', { type: String, required: true });
const confirmation = defineModel('confirmation', { type: String, required: true });
</script>

<template>
    <label class="field">
        <span class="field__label">New password</span>
        <input v-model="password" class="field__input" type="password" name="password" autocomplete="new-password" required :autofocus="autofocus" />
    </label>
    <label class="field">
        <span class="field__label">Confirm new password</span>
        <input v-model="confirmation" class="field__input" type="password" name="password_confirmation" autocomplete="new-password" required />
    </label>
</template>
