<script setup>
import { ref } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useAuthStore } from '../stores/auth.js';
import AuthCard from '../components/AuthCard.vue';

// Ask for a reset link. The answer is the same whether or not the address has
// an account, so the screen never tells who is registered.
const auth = useAuthStore();

const email = ref('');
const sent = ref('');
const error = ref(null);
const busy = ref(false);

async function submit() {
    busy.value = true;
    error.value = null;
    sent.value = '';
    try {
        sent.value = await auth.requestReset(email.value);
    } catch (e) {
        error.value = e instanceof ApiError && e.status === 422
            ? (e.body?.errors?.email?.[0] ?? e.body?.message ?? 'Check the address.')
            : 'Could not send the link. Please try again.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <AuthCard>
        <form class="card" @submit.prevent="submit">
            <h1 class="card__title">Forgot password</h1>
            <label class="field">
                <span class="field__label">Email</span>
                <input v-model="email" class="field__input" type="email" name="email" autocomplete="username" required autofocus />
            </label>
            <p v-if="error" class="field__error" role="alert">{{ error }}</p>
            <p v-if="sent" class="form__saved" role="status">{{ sent }}</p>
            <div class="form__actions">
                <button type="submit" class="btn btn--primary" :disabled="busy">Send reset link</button>
            </div>
            <router-link :to="{ name: 'login' }">Back to sign in</router-link>
        </form>
    </AuthCard>
</template>
