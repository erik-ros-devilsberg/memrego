<script setup>
import { reactive } from 'vue';
import { refusalText } from '../../../shared/refusal.js';
import { useAuthStore } from '../stores/auth.js';
import AuthCard from '../components/AuthCard.vue';

// Ask for a reset link. The answer is the same whether or not the address has
// an account, so the screen never tells who is registered.
const auth = useAuthStore();

// The form's own state: the address, the server's answer, and how the last
// try went.
const state = reactive({ email: '', sent: '', error: null, busy: false });

async function submit() {
    state.busy = true;
    state.error = null;
    state.sent = '';
    try {
        state.sent = await auth.requestReset(state.email);
    } catch (e) {
        state.error = refusalText(e, 'Could not send the link. Please try again.');
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <AuthCard>
        <form class="card" @submit.prevent="submit">
            <h1 class="card__title">Forgot password</h1>
            <label class="field">
                <span class="field__label">Email</span>
                <input v-model="state.email" class="field__input" type="email" name="email" autocomplete="username" required autofocus />
            </label>
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
            <p v-if="state.sent" class="form__saved" role="status">{{ state.sent }}</p>
            <div class="form__actions">
                <button type="submit" class="btn btn--primary" :disabled="state.busy" data-action="send-reset-link">Send reset link</button>
            </div>
            <router-link :to="{ name: 'login' }">Back to sign in</router-link>
        </form>
    </AuthCard>
</template>
