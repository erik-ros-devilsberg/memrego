import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useAuthStore } from '../auth.js';

const ERIK = { id: 1, name: 'Erik', email: 'erik@devilsberg.com', is_admin: true, auth: 'session' };
const json = (data, status = 200) => ({ ok: status < 400, status, json: async () => data });

// Route by method + path; `answers` maps "METHOD path" to a response.
function mockApi(answers) {
    global.fetch = vi.fn(async (url, opts = {}) => {
        const key = `${opts.method ?? 'GET'} ${url}`;
        if (url === '/sanctum/csrf-cookie') return json(null, 204);
        if (!(key in answers)) throw new Error(`unexpected ${key}`);
        return answers[key];
    });
}

describe('auth store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=t';
    });
    afterEach(() => vi.restoreAllMocks());

    it('learns the signed-in user from whoami, once', async () => {
        mockApi({ 'GET /api/whoami': json(ERIK) });
        const auth = useAuthStore();

        await auth.boot();
        await auth.boot();

        expect(auth.user.name).toBe('Erik');
        expect(auth.checked).toBe(true);
        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('is signed out when whoami answers 401', async () => {
        mockApi({ 'GET /api/whoami': json({}, 401) });
        const auth = useAuthStore();

        await auth.boot();

        expect(auth.user).toBe(null);
        expect(auth.checked).toBe(true);
    });

    it('signs in and loads the user', async () => {
        mockApi({ 'POST /login': json({ two_factor: false }), 'GET /api/whoami': json(ERIK) });
        const auth = useAuthStore();

        const result = await auth.signIn('erik@devilsberg.com', 'secret', false);

        expect(result).toEqual({ twoFactor: false });
        expect(auth.user.id).toBe(1);
        expect(JSON.parse(global.fetch.mock.calls.find(([u]) => u === '/login')[1].body))
            .toEqual({ email: 'erik@devilsberg.com', password: 'secret', remember: false });
    });

    it('asks for the challenge without signing in yet', async () => {
        mockApi({ 'POST /login': json({ two_factor: true }) });
        const auth = useAuthStore();

        expect(await auth.signIn('erik@devilsberg.com', 'secret')).toEqual({ twoFactor: true });
        expect(auth.user).toBe(null);
    });

    it('completes the challenge with a code or a recovery code', async () => {
        mockApi({ 'POST /two-factor-challenge': json(null, 204), 'GET /api/whoami': json(ERIK) });
        const auth = useAuthStore();

        await auth.challenge({ code: '123456' });

        expect(auth.user.name).toBe('Erik');
        expect(JSON.parse(global.fetch.mock.calls.find(([u]) => u === '/two-factor-challenge')[1].body)).toEqual({ code: '123456' });
    });

    it('signs out', async () => {
        mockApi({ 'GET /api/whoami': json(ERIK), 'POST /logout': json(null, 204) });
        const auth = useAuthStore();
        await auth.boot();

        await auth.signOut();

        expect(auth.user).toBe(null);
    });

    it('forgets the user when the session is lost', async () => {
        mockApi({ 'GET /api/whoami': json(ERIK) });
        const auth = useAuthStore();
        await auth.boot();

        auth.lost();

        expect(auth.user).toBe(null);
    });
});

describe('auth store password reset', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=t';
    });
    afterEach(() => vi.restoreAllMocks());

    it('asks for a reset link and returns the message', async () => {
        mockApi({ 'POST /forgot-password': json({ message: 'We have emailed your password reset link.' }) });

        const message = await useAuthStore().requestReset('erik@devilsberg.com');

        expect(message).toBe('We have emailed your password reset link.');
        expect(JSON.parse(global.fetch.mock.calls.find(([u]) => u === '/forgot-password')[1].body)).toEqual({ email: 'erik@devilsberg.com' });
    });

    it('changes the password with the current one', async () => {
        mockApi({ 'PUT /user/password': json(null) });

        await useAuthStore().changePassword({ current_password: 'old', password: 'new', password_confirmation: 'new' });

        expect(JSON.parse(global.fetch.mock.calls.find(([u]) => u === '/user/password')[1].body))
            .toEqual({ current_password: 'old', password: 'new', password_confirmation: 'new' });
    });

    it('resets the password with the token', async () => {
        mockApi({ 'POST /reset-password': json({ message: 'Your password has been reset.' }) });

        await useAuthStore().resetPassword({ token: 'tok', email: 'e@x', password: 'p', password_confirmation: 'p' });

        expect(JSON.parse(global.fetch.mock.calls.find(([u]) => u === '/reset-password')[1].body))
            .toEqual({ token: 'tok', email: 'e@x', password: 'p', password_confirmation: 'p' });
    });
});

describe('auth store two-factor setup', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=t';
    });
    afterEach(() => vi.restoreAllMocks());

    it('confirms the password, for the two-factor calls that need a recent one', async () => {
        mockApi({ 'POST /user/confirm-password': json(null, 201) });

        await useAuthStore().confirmPassword('secret');

        expect(JSON.parse(global.fetch.mock.calls.find(([u]) => u === '/user/confirm-password')[1].body)).toEqual({ password: 'secret' });
    });

    it('enables two-factor and gathers what the authenticator needs', async () => {
        mockApi({
            'POST /user/two-factor-authentication': json(null, 200),
            'GET /user/two-factor-qr-code': json({ svg: '<svg/>', url: 'otpauth://x' }),
            'GET /user/two-factor-secret-key': json({ secretKey: 'ABC' }),
            'GET /user/two-factor-recovery-codes': json(['a', 'b']),
        });

        expect(await useAuthStore().startTwoFactor()).toEqual({ svg: '<svg/>', secret: 'ABC', codes: ['a', 'b'] });
    });

    it('confirms with a code and refreshes the user', async () => {
        mockApi({
            'POST /user/confirmed-two-factor-authentication': json(null, 200),
            'GET /api/whoami': json({ ...ERIK, two_factor: true }),
        });
        const auth = useAuthStore();

        await auth.confirmTwoFactor('123456');

        expect(auth.user.two_factor).toBe(true);
        expect(JSON.parse(global.fetch.mock.calls.find(([u]) => u === '/user/confirmed-two-factor-authentication')[1].body)).toEqual({ code: '123456' });
    });
});
