<script setup>
import { reactive } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../../shared/api.js';
import { useAuthStore } from '../stores/auth.js';
import AuthCard from '../components/AuthCard.vue';

// The second step of signing in: the authenticator code, or one of the
// single-use recovery codes when the device is lost.
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

// The form's own state: which code is asked for, the answer, and how the last
// try went.
const state = reactive({ recovery: false, answer: '', error: null, busy: false });

function toggle() {
    state.recovery = !state.recovery;
    state.answer = '';
    state.error = null;
}

async function submit() {
    state.busy = true;
    state.error = null;
    const field = state.recovery ? 'recovery_code' : 'code';
    try {
        await auth.challenge({ [field]: state.answer.trim() });
        router.push(route.query.redirect || '/');
    } catch (e) {
        state.error = e instanceof ApiError && e.status === 422
            ? (e.body?.errors?.[field]?.[0] ?? e.body?.message ?? 'That code did not work.')
            : 'Could not verify the code. Please try again.';
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <AuthCard>
        <form class="card" @submit.prevent="submit">
            <h1 class="card__title">Two-factor check</h1>
            <label v-if="!state.recovery" class="field">
                <span class="field__label">Code from your authenticator app</span>
                <input v-model="state.answer" class="field__input" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus />
            </label>
            <label v-else class="field">
                <span class="field__label">Recovery code</span>
                <input v-model="state.answer" class="field__input" type="text" name="recovery_code" autocomplete="off" required autofocus />
            </label>
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
            <div class="form__actions">
                <button type="submit" class="btn btn--primary" :disabled="state.busy">Verify</button>
            </div>
            <!-- Its own line, not joined to Verify: they are different actions. -->
            <div>
                <button type="button" class="btn" @click="toggle">{{ state.recovery ? 'Use the authenticator code' : 'Use a recovery code' }}</button>
            </div>
        </form>
    </AuthCard>
</template>
