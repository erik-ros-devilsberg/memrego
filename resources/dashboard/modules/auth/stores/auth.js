// The auth store: who is signed in. The SPA asks the API (`/api/whoami`) on
// boot instead of trusting server-injected data, signs in through Fortify's
// JSON endpoints, and forgets the user the moment the API says the session is
// gone (api.js `onAuthLost`).
import { defineStore } from 'pinia';
import { apiDelete, apiGet, apiPost, apiPut, apiPath } from '../../../shared/api.js';

// The boot in flight per store, so concurrent callers share one request.
const inflight = new WeakMap();

export const useAuthStore = defineStore('auth', {
    state: () => ({
        user: null,
        // Whether the API has been asked yet; the router guard waits for it.
        checked: false,
    }),

    actions: {
        async fetchUser() {
            try {
                this.user = await apiGet('/api/whoami');
            } catch {
                this.user = null;
            }
            this.checked = true;
        },

        // Ask once; concurrent callers share the request.
        boot() {
            if (this.checked) {
                return Promise.resolve();
            }
            if (!inflight.has(this)) {
                inflight.set(this, this.fetchUser().finally(() => inflight.delete(this)));
            }
            return inflight.get(this);
        },

        // Fortify answers `{ two_factor }`: true means the challenge comes next and
        // nobody is signed in yet. `remember` (opt-in) keeps you signed in past the
        // session, for the server's `REMEMBER_DAYS`.
        async signIn(email, password, remember = false) {
            const payload = await apiPost('/login', { email, password, remember });
            if (payload?.two_factor) {
                return { twoFactor: true };
            }
            await this.fetchUser();
            return { twoFactor: false };
        },

        // `{ code }` from the authenticator, or `{ recovery_code }`.
        async challenge(answer) {
            await apiPost('/two-factor-challenge', answer);
            await this.fetchUser();
        },

        // Light or dark, saved on the account; the answer is the whoami shape.
        async setColourMode(mode) {
            this.user = await apiPut('/api/colour-mode', { colour_mode: mode });
        },

        // The original or Memrego 2027, saved on the account; the answer is the whoami shape.
        async setTheme(theme) {
            this.user = await apiPut('/api/theme', { theme });
        },

        async signOut() {
            try {
                await apiPost('/logout');
            } finally {
                this.user = null;
            }
        },

        // Delete your own account; the API signs you out with it. Throws on a
        // refusal (the last admin) so the menu shows it.
        // Your own account goes only with your current password.
        async deleteAccount(password) {
            await apiDelete(apiPath`/api/users/${this.user.id}`, { password });
            this.user = null;
        },

        // The answer is the same whether or not the address has an account.
        async requestReset(email) {
            const payload = await apiPost('/forgot-password', { email });
            return payload?.message ?? '';
        },

        // `{ current_password, password, password_confirmation }`, signed in.
        async changePassword(body) {
            await apiPut('/user/password', body);
        },

        // `{ token, email, password, password_confirmation }` from the emailed link.
        async resetPassword(body) {
            await apiPost('/reset-password', body);
        },

        // Managing two-factor needs a recent password confirmation (a 423 says
        // one is due); confirming opens it for `auth.password_timeout`.
        async confirmPassword(password) {
            await apiPost('/user/confirm-password', { password });
        },

        // Two-factor is optional. Enabling makes a fresh secret and recovery codes
        // (not yet in force); confirming with a code from the app switches it on.
        async startTwoFactor() {
            await apiPost('/user/two-factor-authentication');
            const [qr, secret, codes] = await Promise.all([
                apiGet('/user/two-factor-qr-code'),
                apiGet('/user/two-factor-secret-key'),
                apiGet('/user/two-factor-recovery-codes'),
            ]);
            return { svg: qr.svg, secret: secret.secretKey, codes };
        },

        async confirmTwoFactor(code) {
            await apiPost('/user/confirmed-two-factor-authentication', { code });
            await this.fetchUser();
        },

        lost() {
            this.user = null;
        },
    },
});
