<script setup>
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../../shared/api.js';
import { useAuthStore } from '../stores/auth.js';
import AuthCard from '../components/AuthCard.vue';

// Sign in. Fortify answers whether the two-factor challenge comes next; either
// way the page the visitor asked for (`?redirect=`) travels along.
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const email = ref('');
const password = ref('');
const error = ref(null);
const busy = ref(false);

async function submit() {
    busy.value = true;
    error.value = null;
    const redirect = route.query.redirect;
    try {
        const { twoFactor } = await auth.signIn(email.value, password.value);
        if (twoFactor) {
            router.push({ name: 'two-factor-challenge', query: redirect ? { redirect } : {} });
        } else {
            router.push(redirect || '/');
        }
    } catch (e) {
        if (e instanceof ApiError && e.status === 429) {
            error.value = 'Too many attempts. Wait a minute and try again.';
        } else if (e instanceof ApiError && e.status === 422) {
            error.value = e.body?.errors?.email?.[0] ?? e.body?.message ?? 'Could not sign in.';
        } else {
            error.value = 'Could not sign in. Please try again.';
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <AuthCard>
        <form class="card" @submit.prevent="submit">
            <h1 class="card__title">Sign in</h1>
            <p v-if="route.query.reset" class="form__saved" role="status">Your password is changed. Sign in with the new one.</p>
            <label class="field">
                <span class="field__label">Email</span>
                <input v-model="email" class="field__input" type="email" name="email" autocomplete="username" required autofocus />
            </label>
            <label class="field">
                <span class="field__label">Password</span>
                <input v-model="password" class="field__input" type="password" name="password" autocomplete="current-password" required />
            </label>
            <p v-if="error" class="field__error" role="alert">{{ error }}</p>
            <div class="form__actions">
                <button type="submit" class="btn btn--primary" :disabled="busy">Sign in</button>
            </div>
            <router-link :to="{ name: 'forgot-password' }">Forgot password?</router-link>
        </form>
    </AuthCard>
</template>
