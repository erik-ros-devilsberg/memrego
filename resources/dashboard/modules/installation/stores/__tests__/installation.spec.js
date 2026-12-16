import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { useInstallationStore } from '../installation.js';

const LOGO = { url: '/api/installation/logo?v=logo-abc', width: 400, height: 100 };

function shell(brand) {
    const tag = document.createElement('script');
    tag.type = 'application/json';
    tag.id = 'installation';
    tag.textContent = JSON.stringify(brand);
    document.head.appendChild(tag);
}

function answer(data, status = 200) {
    global.fetch = vi.fn(async (url) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        return { ok: status < 400, status, json: async () => ({ data }) };
    });
}

const brandStyle = () => document.getElementById('brand');
const lastCall = () => global.fetch.mock.calls.filter(([url]) => !url.includes('csrf')).at(-1);

describe('installation store', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.head.innerHTML = ''; });

    it('starts from the brand the shell carries', () => {
        shell({ palette: { 'oak-brown': '#123456' }, logo: LOGO });
        setActivePinia(createPinia());

        const store = useInstallationStore();
        expect(store.palette).toEqual({ 'oak-brown': '#123456' });
        expect(store.logoUrl).toBe(LOGO.url);
    });

    it('starts with the default look without a shell brand', () => {
        const store = useInstallationStore();

        expect(store.palette).toEqual({});
        expect(store.logoUrl).toBeNull();
    });

    it('loads the brand with what the viewer may do', async () => {
        answer({ palette: {}, logo: null, can: { update: true } });
        const store = useInstallationStore();

        await store.load();

        expect(store.can.update).toBe(true);
        expect(store.loaded).toBe(true);
    });

    it('saves the palette and applies it to the page at once', async () => {
        answer({ palette: { 'oak-brown': '#123456', 'pitch-black': '#0a0b0c' }, logo: null, can: { update: true } });
        const store = useInstallationStore();

        await store.savePalette({ 'oak-brown': '#123456', 'pitch-black': '#0a0b0c' });

        const [url, opts] = lastCall();
        expect(url).toBe('/api/installation');
        expect(opts.method).toBe('PATCH');
        expect(JSON.parse(opts.body)).toEqual({ palette: { 'oak-brown': '#123456', 'pitch-black': '#0a0b0c' } });
        expect(brandStyle().textContent).toBe('html:root{--oak-brown:#123456;--pitch-black:#0a0b0c}');
    });

    it('drops the brand style when the palette is reset', async () => {
        shell({ palette: { 'oak-brown': '#123456' }, logo: null });
        const style = document.createElement('style');
        style.id = 'brand';
        style.textContent = 'html:root{--oak-brown:#123456}';
        document.head.appendChild(style);
        setActivePinia(createPinia());
        answer({ palette: {}, logo: null, can: { update: true } });

        await useInstallationStore().savePalette({});

        expect(brandStyle()).toBeNull();
    });

    it('uploads a logo as a form and removes it again', async () => {
        answer({ palette: {}, logo: LOGO, can: { update: true } }, 201);
        const store = useInstallationStore();
        const file = new File(['x'], 'logo.png', { type: 'image/png' });

        await store.uploadLogo(file);

        const [url, opts] = lastCall();
        expect(url).toBe('/api/installation/logo');
        expect(opts.method).toBe('POST');
        expect(opts.body.get('logo')).toBe(file);
        expect(store.logoUrl).toBe(LOGO.url);

        answer({ palette: {}, logo: null, can: { update: true } });
        await store.removeLogo();
        expect(lastCall()[1].method).toBe('DELETE');
        expect(store.logoUrl).toBeNull();
    });

    it('starts from the licence the shell carries, unlicensed when it says so', () => {
        shell({ palette: {}, logo: null, license: { active: false, expires_on: '2026-11-01' } });
        setActivePinia(createPinia());

        const store = useInstallationStore();
        expect(store.license).toEqual({ active: false, expires_on: '2026-11-01' });
        expect(store.unlicensed).toBe(true);
    });

    it('takes the image size cap from the shell and from each answer, 3 MB while unknown', async () => {
        expect(useInstallationStore().imageMaxMb).toBe(3);

        shell({ palette: {}, logo: null, uploads: { image_max_mb: 5 } });
        setActivePinia(createPinia());
        const store = useInstallationStore();
        expect(store.imageMaxMb).toBe(5);

        answer({ palette: {}, logo: null, licence: null, uploads: { image_max_mb: 8 }, can: {} });
        await store.load();
        expect(store.imageMaxMb).toBe(8);
    });

    it('is not unlicensed while it does not know', () => {
        expect(useInstallationStore().unlicensed).toBe(false);
    });

    it('gets the installation code, enters and removes a licence, taking each answer', async () => {
        const store = useInstallationStore();
        const licensed = { palette: {}, logo: null, license: { active: true, expires_on: '2027-11-07' }, can: {} };

        answer(licensed);
        await store.enterLicense('BCCQU', '2026-12-16');
        expect(lastCall()[0]).toBe('/api/installation/license');
        expect(lastCall()[1].method).toBe('PUT');
        expect(JSON.parse(lastCall()[1].body)).toEqual({ code: 'BCCQU', date: '2026-12-16' });
        expect(store.unlicensed).toBe(false);

        answer({ ...licensed, code: 'KRTBNW' });
        await store.loadCode();
        expect(lastCall()[0]).toBe('/api/installation/code');
        expect(lastCall()[1].method).toBe('POST');
        expect(store.code).toBe('KRTBNW');

        answer({ ...licensed, license: { active: false, expires_on: null } });
        await store.removeLicense();
        expect(lastCall()[0]).toBe('/api/installation/license');
        expect(lastCall()[1].method).toBe('DELETE');
        expect(store.unlicensed).toBe(true);
    });

    it('throws on a refusal and keeps what it had', async () => {
        answer(null, 422);
        const store = useInstallationStore();

        await expect(store.savePalette({ 'oak-brown': '#123456' })).rejects.toThrow();
        expect(store.palette).toEqual({});
    });
});
