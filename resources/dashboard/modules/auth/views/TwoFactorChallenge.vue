<script setup>
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../../shared/api.js';
import { useAuthStore } from '../stores/auth.js';
import AuthCard from '../components/AuthCard.vue';

// The second step of signing in: the authenticator code, or one of the
// single-use recovery codes when the device is lost.
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const recovery = ref(false);
const answer = ref('');
const error = ref(null);
const busy = ref(false);

function toggle() {
    recovery.value = !recovery.value;
    answer.value = '';
    error.value = null;
}

async function submit() {
    busy.value = true;
    error.value = null;
    const field = recovery.value ? 'recovery_code' : 'code';
    try {
        await auth.challenge({ [field]: answer.value.trim() });
        router.push(route.query.redirect || '/');
    } catch (e) {
        error.value = e instanceof ApiError && e.status === 422
            ? (e.body?.errors?.[field]?.[0] ?? e.body?.message ?? 'That code did not work.')
            : 'Could not verify the code. Please try again.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <AuthCard>
        <form class="card" @submit.prevent="submit">
            <h1 class="card__title">Two-factor check</h1>
            <label v-if="!recovery" class="field">
                <span class="field__label">Code from your authenticator app</span>
                <input v-model="answer" class="field__input" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus />
            </label>
            <label v-else class="field">
                <span class="field__label">Recovery code</span>
                <input v-model="answer" class="field__input" type="text" name="recovery_code" autocomplete="off" required autofocus />
            </label>
            <p v-if="error" class="field__error" role="alert">{{ error }}</p>
            <div class="form__actions">
                <button type="submit" class="btn btn--primary" :disabled="busy">Verify</button>
            </div>
            <!-- Its own line, not joined to Verify: they are different actions. -->
            <div>
                <button type="button" class="btn" @click="toggle">{{ recovery ? 'Use the authenticator code' : 'Use a recovery code' }}</button>
            </div>
        </form>
    </AuthCard>
</template>
