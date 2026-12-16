<script setup>
import { reactive } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { refusalText } from '../../../shared/refusal.js';
import { useAuthStore } from '../stores/auth.js';
import AuthCard from '../components/AuthCard.vue';
import NewPasswordFields from '../components/NewPasswordFields.vue';

// The emailed link lands here: the token is in the path, the address in the
// query. A reset only changes the password; two-factor stays as it was.
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

// The form's own state: the draft and how the last try went.
const state = reactive({ email: route.query.email ?? '', password: '', confirmation: '', error: null, busy: false });

async function submit() {
    state.busy = true;
    state.error = null;
    try {
        await auth.resetPassword({
            token: route.params.token,
            email: state.email,
            password: state.password,
            password_confirmation: state.confirmation,
        });
        router.push({ name: 'login', query: { reset: '1' } });
    } catch (e) {
        state.error = refusalText(e, 'Could not reset the password. Please try again.');
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <AuthCard>
        <form class="card" @submit.prevent="submit">
            <h1 class="card__title">Choose a new password</h1>
            <label class="field">
                <span class="field__label">Email</span>
                <input v-model="state.email" class="field__input" type="email" name="email" autocomplete="username" required />
            </label>
            <NewPasswordFields v-model:password="state.password" v-model:confirmation="state.confirmation" autofocus />
            <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
            <div class="form__actions">
                <button type="submit" class="btn btn--primary" :disabled="state.busy" data-action="reset-password">Reset password</button>
            </div>
        </form>
    </AuthCard>
</template>
