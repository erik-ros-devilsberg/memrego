<script setup>
import { onMounted, reactive } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useAuthStore } from '../stores/auth.js';
import AuthCard from '../components/AuthCard.vue';

// Turn on two-factor: scan the QR code (or type the secret) into an
// authenticator app, keep the recovery codes, and confirm with a code. The
// QR code is an SVG drawn by the server (Fortify), shown as is.
const auth = useAuthStore();

// The page's own state: the fresh secret (QR, key and recovery codes, shown
// once), the code being typed, and how the start and the confirmation went.
const state = reactive({ setup: null, code: '', error: null, loadError: false, busy: false });

onMounted(async () => {
    if (auth.user?.two_factor) {
        return;
    }
    try {
        state.setup = await auth.startTwoFactor();
    } catch {
        state.loadError = true;
    }
});

async function confirm() {
    state.busy = true;
    state.error = null;
    try {
        await auth.confirmTwoFactor(state.code.trim());
    } catch (e) {
        state.error = e instanceof ApiError && e.status === 422
            ? (e.body?.errors?.code?.[0] ?? 'That code did not work.')
            : 'Could not confirm. Please try again.';
    } finally {
        state.busy = false;
    }
}
</script>

<template>
    <AuthCard>
        <section class="card" aria-label="Two-factor setup">
            <h1 class="card__title">Two-factor</h1>
            <p v-if="auth.user?.two_factor" class="form__saved" role="status">Two-factor is on. Signing in now asks for a code from your app.</p>
            <p v-else-if="state.loadError" class="field__error" role="alert">Could not start the setup. Please reload and try again.</p>
            <p v-else-if="!state.setup" class="row__meta">Preparing…</p>
            <template v-else>
                <p class="prose">Scan the code with your authenticator app, or type the secret into it.</p>
                <div v-html="state.setup.svg"></div>
                <div class="secret"><code class="secret__value">{{ state.setup.secret }}</code></div>
                <p class="prose">Keep these recovery codes somewhere safe. Each one signs you in once if you lose the app.</p>
                <ul class="rows rows--plain">
                    <li v-for="item in state.setup.codes" :key="item" class="row"><code>{{ item }}</code></li>
                </ul>
                <form @submit.prevent="confirm">
                    <label class="field">
                        <span class="field__label">Code from your app</span>
                        <input v-model="state.code" class="field__input" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required />
                    </label>
                    <p v-if="state.error" class="field__error" role="alert">{{ state.error }}</p>
                    <div class="form__actions">
                        <button type="submit" class="btn btn--primary" :disabled="state.busy">Turn on two-factor</button>
                    </div>
                </form>
            </template>
        </section>
    </AuthCard>
</template>
