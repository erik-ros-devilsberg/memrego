<script setup>
import { ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ApiError } from '../../../shared/api.js';
import { useAuthStore } from '../stores/auth.js';
import AuthCard from '../components/AuthCard.vue';

// The emailed link lands here: the token is in the path, the address in the
// query. A reset only changes the password; two-factor stays as it was.
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

const email = ref(route.query.email ?? '');
const password = ref('');
const confirmation = ref('');
const error = ref(null);
const busy = ref(false);

async function submit() {
    busy.value = true;
    error.value = null;
    try {
        await auth.resetPassword({
            token: route.params.token,
            email: email.value,
            password: password.value,
            password_confirmation: confirmation.value,
        });
        router.push({ name: 'login', query: { reset: '1' } });
    } catch (e) {
        const errors = e instanceof ApiError && e.status === 422 ? e.body?.errors : null;
        error.value = errors
            ? Object.values(errors)[0]?.[0]
            : 'Could not reset the password. Please try again.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <AuthCard>
        <form class="card" @submit.prevent="submit">
            <h1 class="card__title">Choose a new password</h1>
            <label class="field">
                <span class="field__label">Email</span>
                <input v-model="email" class="field__input" type="email" name="email" autocomplete="username" required />
            </label>
            <label class="field">
                <span class="field__label">New password</span>
                <input v-model="password" class="field__input" type="password" name="password" autocomplete="new-password" required autofocus />
            </label>
            <label class="field">
                <span class="field__label">Confirm new password</span>
                <input v-model="confirmation" class="field__input" type="password" name="password_confirmation" autocomplete="new-password" required />
            </label>
            <p v-if="error" class="field__error" role="alert">{{ error }}</p>
            <div class="form__actions">
                <button type="submit" class="btn btn--primary" :disabled="busy">Reset password</button>
            </div>
        </form>
    </AuthCard>
</template>
