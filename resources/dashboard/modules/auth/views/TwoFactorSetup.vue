<script setup>
import { onMounted, ref } from 'vue';
import { ApiError } from '../../../shared/api.js';
import { useAuthStore } from '../stores/auth.js';
import AuthCard from '../components/AuthCard.vue';

// Turn on two-factor: scan the QR code (or type the secret) into an
// authenticator app, keep the recovery codes, and confirm with a code. The
// QR code is an SVG drawn by the server (Fortify), shown as is.
const auth = useAuthStore();

const setup = ref(null);
const code = ref('');
const error = ref(null);
const loadError = ref(false);
const busy = ref(false);

onMounted(async () => {
    if (auth.user?.two_factor) {
        return;
    }
    try {
        setup.value = await auth.startTwoFactor();
    } catch {
        loadError.value = true;
    }
});

async function confirm() {
    busy.value = true;
    error.value = null;
    try {
        await auth.confirmTwoFactor(code.value.trim());
    } catch (e) {
        error.value = e instanceof ApiError && e.status === 422
            ? (e.body?.errors?.code?.[0] ?? 'That code did not work.')
            : 'Could not confirm. Please try again.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <AuthCard>
        <section class="card" aria-label="Two-factor setup">
            <h1 class="card__title">Two-factor</h1>
            <p v-if="auth.user?.two_factor" class="form__saved" role="status">Two-factor is on. Signing in now asks for a code from your app.</p>
            <p v-else-if="loadError" class="field__error" role="alert">Could not start the setup. Please reload and try again.</p>
            <p v-else-if="!setup" class="row__meta">Preparing…</p>
            <template v-else>
                <p class="prose">Scan the code with your authenticator app, or type the secret into it.</p>
                <div v-html="setup.svg"></div>
                <div class="secret"><code class="secret__value">{{ setup.secret }}</code></div>
                <p class="prose">Keep these recovery codes somewhere safe. Each one signs you in once if you lose the app.</p>
                <ul class="rows rows--plain">
                    <li v-for="item in setup.codes" :key="item" class="row"><code>{{ item }}</code></li>
                </ul>
                <form @submit.prevent="confirm">
                    <label class="field">
                        <span class="field__label">Code from your app</span>
                        <input v-model="code" class="field__input" type="text" name="code" inputmode="numeric" autocomplete="one-time-code" required />
                    </label>
                    <p v-if="error" class="field__error" role="alert">{{ error }}</p>
                    <div class="form__actions">
                        <button type="submit" class="btn btn--primary" :disabled="busy">Turn on two-factor</button>
                    </div>
                </form>
            </template>
        </section>
    </AuthCard>
</template>
