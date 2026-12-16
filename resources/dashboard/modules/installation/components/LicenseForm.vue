<script setup>
import { reactive } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { today } from '../../../shared/dates.js';
import { useInstallationStore } from '../stores/installation.js';

// The licence code and the licence date from the Memrego website, typed or
// given (the return page passes them on). A refusal shows the server's reason
// and keeps what was typed.
const props = defineProps({
    code: { type: String, default: '' },
    date: { type: String, default: '' }, // Y-m-d; today when not given
});
const emit = defineEmits(['licensed']);

const installation = useInstallationStore();
const state = reactive({ code: props.code, date: props.date || today(), busy: false, error: null });

async function submit() {
    state.busy = true;
    state.error = null;
    try {
        await installation.enterLicense(state.code, state.date);
        emit('licensed');
    } catch (e) {
        const errors = e instanceof ApiError ? e.body?.errors : null;
        state.error = errors?.code?.[0] ?? errors?.date?.[0] ?? 'Could not use this code. Please try again.';
    } finally {
        state.busy = false;
    }
}

defineExpose({ submit });
</script>

<template>
    <form class="form" @submit.prevent="submit">
        <label class="field">
            <span class="field__label">Licence code</span>
            <input v-model="state.code" class="field__input" name="code" maxlength="255" required autocomplete="off" spellcheck="false">
        </label>
        <label class="field">
            <span class="field__label">Licence date</span>
            <input v-model="state.date" class="field__input" type="date" name="date" required>
        </label>
        <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
        <div class="form__actions">
            <button type="submit" class="btn" :disabled="state.busy">Use code</button>
        </div>
    </form>
</template>
