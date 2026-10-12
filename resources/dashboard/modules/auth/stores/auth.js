// The auth store — who is signed in. The SPA asks the API (`/api/whoami`) on
// boot instead of trusting server-injected data, signs in through Fortify's
// JSON endpoints, and forgets the user the moment the API says the session is
// gone (api.js `onAuthLost`).
import { defineStore } from 'pinia';
import { ref } from 'vue';
import { apiGet, apiPost } from '../../../shared/api.js';

export const useAuthStore = defineStore('auth', () => {
    const user = ref(null);
    // Whether the API has been asked yet; the router guard waits for it.
    const checked = ref(false);
    let inflight = null;

    async function fetchUser() {
        try {
            user.value = await apiGet('/api/whoami');
        } catch {
            user.value = null;
        }
        checked.value = true;
    }

    // Ask once; concurrent callers share the request.
    function boot() {
        if (checked.value) {
            return Promise.resolve();
        }
        inflight ??= fetchUser().finally(() => { inflight = null; });
        return inflight;
    }

    // Fortify answers `{ two_factor }`: true means the challenge comes next and
    // nobody is signed in yet. Always remembered: you stay signed in until you
    // sign out (the remember cookie outlives the session).
    async function signIn(email, password, remember = true) {
        const payload = await apiPost('/login', { email, password, remember });
        if (payload?.two_factor) {
            return { twoFactor: true };
        }
        await fetchUser();
        return { twoFactor: false };
    }

    // `{ code }` from the authenticator, or `{ recovery_code }`.
    async function challenge(answer) {
        await apiPost('/two-factor-challenge', answer);
        await fetchUser();
    }

    async function signOut() {
        try {
            await apiPost('/logout');
        } finally {
            user.value = null;
        }
    }

    // The answer is the same whether or not the address has an account.
    async function requestReset(email) {
        const payload = await apiPost('/forgot-password', { email });
        return payload?.message ?? '';
    }

    // `{ token, email, password, password_confirmation }` from the emailed link.
    async function resetPassword(body) {
        await apiPost('/reset-password', body);
    }

    // Two-factor is optional. Enabling makes a fresh secret and recovery codes
    // (not yet in force); confirming with a code from the app switches it on.
    async function startTwoFactor() {
        await apiPost('/user/two-factor-authentication');
        const [qr, secret, codes] = await Promise.all([
            apiGet('/user/two-factor-qr-code'),
            apiGet('/user/two-factor-secret-key'),
            apiGet('/user/two-factor-recovery-codes'),
        ]);
        return { svg: qr.svg, secret: secret.secretKey, codes };
    }

    async function confirmTwoFactor(code) {
        await apiPost('/user/confirmed-two-factor-authentication', { code });
        await fetchUser();
    }

    function lost() {
        user.value = null;
    }

    return {
        user, checked, boot, signIn, challenge, signOut, requestReset, resetPassword, startTwoFactor, confirmTwoFactor, lost,
    };
});
