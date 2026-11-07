import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import Installation from '../Installation.vue';

const LOGO = { url: '/api/installation/logo?v=logo-abc', width: 400, height: 100 };

// Answers reads with `brand`, records every write and answers it with `respond(write)`.
function mockApi(brand, respond = () => ({ status: 200, data: brand })) {
    const writes = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        if ((opts.method ?? 'GET') === 'GET') return { ok: true, status: 200, json: async () => ({ data: brand }) };
        const write = { method: opts.method, url, body: opts.body };
        writes.push(write);
        const answer = respond(write);
        return { ok: answer.status < 400, status: answer.status, json: async () => ({ data: answer.data, message: 'no' }) };
    });
    return writes;
}

async function mountPage() {
    const wrapper = mount(Installation, { global: { stubs: { AppHeader: true } }, attachTo: document.body });
    await flushPromises();
    return wrapper;
}

const button = (scope, label) => scope.findAll('button').find((b) => b.text() === label);
const colour = (wrapper, name) => wrapper.findAll('[data-colour]').find((row) => row.attributes('data-colour') === name);

describe('Installation.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => { vi.restoreAllMocks(); document.body.innerHTML = ''; document.head.innerHTML = ''; });

    it('names each colour for what it paints', async () => {
        mockApi({ palette: {}, logo: null, can: { update: true } });
        const wrapper = await mountPage();
        const name = (token) => colour(wrapper, token).find('.row__title').text();

        expect(name('pitch-black')).toBe('Text');
        expect(name('pale-oak')).toBe('Highlight');
        expect(name('rosy-copper')).toBe('Danger button');
        expect(name('oak-brown')).toBe('Primary button');
    });

    it('lists the four brand colours, saying which are set', async () => {
        mockApi({ palette: { 'oak-brown': '#123456' }, logo: null, can: { update: true } });
        const wrapper = await mountPage();

        expect(wrapper.findAll('[data-colour]').map((row) => row.attributes('data-colour')))
            .toEqual(['pitch-black', 'pale-oak', 'rosy-copper', 'oak-brown']);
        expect(colour(wrapper, 'oak-brown').text()).toContain('Set');
        expect(colour(wrapper, 'oak-brown').find('input[type="color"]').element.value).toBe('#123456');
        expect(colour(wrapper, 'pale-oak').text()).toContain('Default');
        expect(button(colour(wrapper, 'pale-oak'), 'Reset')).toBeUndefined();
    });

    it('saves the colours picked and reset', async () => {
        const writes = mockApi({ palette: { 'oak-brown': '#123456' }, logo: null, can: { update: true } },
            (write) => ({ status: 200, data: { palette: JSON.parse(write.body).palette, logo: null, can: { update: true } } }));
        const wrapper = await mountPage();

        await colour(wrapper, 'rosy-copper').find('input[type="color"]').setValue('#ff0000');
        expect(colour(wrapper, 'rosy-copper').text()).toContain('Set');
        await button(colour(wrapper, 'oak-brown'), 'Reset').trigger('click');
        await button(wrapper, 'Save').trigger('click');
        await flushPromises();

        expect(writes).toHaveLength(1);
        expect(writes[0].url).toBe('/api/installation');
        expect(JSON.parse(writes[0].body)).toEqual({ palette: { 'rosy-copper': '#ff0000' } });
        expect(wrapper.text()).toContain('Saved.');
        expect(document.getElementById('brand').textContent).toBe('html:root{--rosy-copper:#ff0000}');
    });

    it('resets every colour to the default look', async () => {
        const writes = mockApi({ palette: { 'oak-brown': '#123456', 'oak-brown': '#222222' }, logo: null, can: { update: true } },
            () => ({ status: 200, data: { palette: {}, logo: null, can: { update: true } } }));
        const wrapper = await mountPage();

        await button(wrapper, 'Reset all').trigger('click');
        await button(wrapper, 'Save').trigger('click');
        await flushPromises();

        expect(JSON.parse(writes[0].body)).toEqual({ palette: {} });
    });

    it('shows a refused save', async () => {
        mockApi({ palette: {}, logo: null, can: { update: true } }, () => ({ status: 422, data: null }));
        const wrapper = await mountPage();

        await colour(wrapper, 'oak-brown').find('input[type="color"]').setValue('#123456');
        await button(wrapper, 'Save').trigger('click');
        await flushPromises();

        expect(wrapper.find('[role="alert"]').text()).toBe('Could not save the colours. Please try again.');
    });

    it('uploads a logo and shows it', async () => {
        const writes = mockApi({ palette: {}, logo: null, can: { update: true } },
            () => ({ status: 201, data: { palette: {}, logo: LOGO, can: { update: true } } }));
        const wrapper = await mountPage();
        expect(wrapper.text()).toContain('The Memrego logo');

        const input = wrapper.find('input[type="file"]');
        const file = new File(['x'], 'logo.png', { type: 'image/png' });
        Object.defineProperty(input.element, 'files', { value: [file] });
        await input.trigger('change');
        await flushPromises();

        expect(writes[0].method).toBe('POST');
        expect(writes[0].url).toBe('/api/installation/logo');
        expect(wrapper.find('img[data-logo]').attributes('src')).toBe(LOGO.url);
    });

    it('removes the logo only after confirming', async () => {
        const writes = mockApi({ palette: {}, logo: LOGO, can: { update: true } },
            () => ({ status: 200, data: { palette: {}, logo: null, can: { update: true } } }));
        const wrapper = await mountPage();

        await button(wrapper, 'Remove logo').trigger('click');
        expect(writes).toHaveLength(0);
        const dialog = wrapper.find('[role="alertdialog"]');
        await button(dialog, 'Remove').trigger('click');
        await flushPromises();

        expect(writes[0].method).toBe('DELETE');
        expect(wrapper.find('img[data-logo]').exists()).toBe(false);
        expect(wrapper.text()).toContain('The Memrego logo');
    });

    it('says whether the installation is licensed and through when', async () => {
        mockApi({ palette: {}, logo: null, license: { active: true, expires_on: '2027-11-07' }, can: { update: false } });
        const wrapper = await mountPage();
        const license = wrapper.get('[aria-label="License"]');

        expect(license.text()).toContain('Licensed through 2027-11-07');
        expect(button(license, 'Remove license')).toBeUndefined();
    });

    it('says when a license expired, or that there is none', async () => {
        mockApi({ palette: {}, logo: null, license: { active: false, expires_on: '2026-11-01' }, can: {} });
        expect((await mountPage()).get('[aria-label="License"]').text()).toContain('Expired on 2026-11-01');

        mockApi({ palette: {}, logo: null, license: { active: false, expires_on: null }, can: {} });
        expect((await mountPage()).get('[aria-label="License"]').text()).toContain('No license');
    });

    it('lets an admin remove the license only after confirming', async () => {
        const writes = mockApi({ palette: {}, logo: null, license: { active: true, expires_on: '2027-11-07' }, can: { update: true } },
            () => ({ status: 200, data: { palette: {}, logo: null, license: { active: false, expires_on: null }, can: { update: true } } }));
        const wrapper = await mountPage();

        await button(wrapper, 'Remove license').trigger('click');
        expect(writes).toHaveLength(0);
        await button(wrapper.find('[role="alertdialog"]'), 'Remove').trigger('click');
        await flushPromises();

        expect(writes).toEqual([{ method: 'DELETE', url: '/api/installation/license', body: undefined }]);
        expect(wrapper.get('[aria-label="License"]').text()).toContain('No license');
    });

    it('reads only for someone who may not change it', async () => {
        mockApi({ palette: {}, logo: null, can: { update: false } });
        const wrapper = await mountPage();

        expect(wrapper.text()).toContain('Only an admin changes the brand.');
        expect(button(wrapper, 'Save')).toBeUndefined();
        expect(wrapper.find('input').exists()).toBe(false);
    });
});
