<script setup>
import { reactive } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../../shared/api.js';
import { useAuthStore } from '../stores/auth.js';
import AuthCard from '../components/AuthCard.vue';

// Sign in. Fortify answers whether the two-factor challenge comes next; either
// way the page the visitor asked for (`?redirect=`) travels along.
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

// The form's own state: the draft (Remember me is off unless ticked) and how
// the last try went.
const state = reactive({ email: '', password: '', remember: false, error: null, busy: false });

async function submit() {
    state.busy = true;
    state.error = null;
    const redirect = route.query.redirect;
    try {
        const { twoFactor } = await auth.signIn(state.email, state.password, state.remember);
        if (twoFactor) {
            router.push({ name: 'two-factor-challenge', query: redirect ? { redirect } : {} });
        } else {
            router.push(redirect || '/');
        }
    } catch (e) {
        if (e instanceof ApiError && e.status === 429) {
            state.error = 'Too many attempts. Wait a minute and try again.';
        } else if (e instanceof ApiError && e.status === 422) {
            state.error = e.body?.errors?.email?.[0] ?? e.body?.message ?? 'Could not sign in.';
        } else {
            state.error = 'Could not sign in. Please try again.';
        }
    } finally {
        state.busy = false;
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
                <input v-model="state.email" class="field__input" type="email" name="email" autocomplete="username" required autofocus />
            </label>
            <label class="field">
                <span class="field__label">Password</span>
                <input v-model="state.password" class="field__input" type="password" name="password" autocomplete="current-password" required />
            </label>
            <label class="checklist__item">
                <input v-model="state.remember" type="checkbox" name="remember" />
                Remember me
            </label>
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
            <div class="form__actions">
                <button type="submit" class="btn btn--primary" :disabled="state.busy">Sign in</button>
            </div>
            <router-link :to="{ name: 'forgot-password' }">Forgot password?</router-link>
        </form>
    </AuthCard>
</template>
