// The auth module's screens. `meta.public` lets a signed-out visitor in; the
// guard keeps a signed-in user off them.
import ChangePassword from './views/ChangePassword.vue';
import ForgotPassword from './views/ForgotPassword.vue';
import ResetPassword from './views/ResetPassword.vue';
import SignIn from './views/SignIn.vue';
import TwoFactorChallenge from './views/TwoFactorChallenge.vue';
import TwoFactorSetup from './views/TwoFactorSetup.vue';

export const authRoutes = [
    { path: '/login', name: 'login', component: SignIn, meta: { public: true } },
    { path: '/two-factor-challenge', name: 'two-factor-challenge', component: TwoFactorChallenge, meta: { public: true } },
    { path: '/forgot-password', name: 'forgot-password', component: ForgotPassword, meta: { public: true } },
    // The emailed link: /reset-password/<token>?email=<address>.
    { path: '/reset-password/:token', name: 'reset-password', component: ResetPassword, meta: { public: true } },
    // Signed in: turn on two-factor (optional).
    { path: '/two-factor/setup', name: 'two-factor-setup', component: TwoFactorSetup },
    // Signed in: change your password with the current one.
    { path: '/password', name: 'change-password', component: ChangePassword },
];
