<script setup>
import { reactive } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useAuthStore } from '../stores/auth.js';
import AuthCard from '../components/AuthCard.vue';

// Change your password, signed in, by giving the current one (Fortify's
// `PUT /user/password`). You stay signed in; two-factor stays as it was.
const auth = useAuthStore();

// The form's own state: the draft, whether it was saved, and how the last try went.
const state = reactive({ current: '', password: '', confirmation: '', saved: false, error: null, busy: false });

async function submit() {
    state.busy = true;
    state.error = null;
    state.saved = false;
    try {
        await auth.changePassword({
            current_password: state.current,
            password: state.password,
            password_confirmation: state.confirmation,
        });
        state.current = '';
        state.password = '';
        state.confirmation = '';
        state.saved = true;
    } catch (e) {
        const errors = e instanceof ApiError && e.status === 422 ? e.body?.errors : null;
        state.error = errors
            ? Object.values(errors)[0]?.[0]
            : 'Could not change the password. Please try again.';
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <AuthCard>
        <form class="card" @submit.prevent="submit">
            <h1 class="card__title">Change password</h1>
            <p v-if="state.saved" class="form__saved" role="status">Your password is changed.</p>
            <label class="field">
                <span class="field__label">Current password</span>
                <input v-model="state.current" class="field__input" type="password" name="current_password" autocomplete="current-password" required autofocus />
            </label>
            <label class="field">
                <span class="field__label">New password</span>
                <input v-model="state.password" class="field__input" type="password" name="password" autocomplete="new-password" required />
            </label>
            <label class="field">
                <span class="field__label">Confirm new password</span>
                <input v-model="state.confirmation" class="field__input" type="password" name="password_confirmation" autocomplete="new-password" required />
            </label>
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
            <div class="form__actions">
                <button type="submit" class="btn btn--primary" :disabled="state.busy">Change password</button>
            </div>
        </form>
    </AuthCard>
</template>
