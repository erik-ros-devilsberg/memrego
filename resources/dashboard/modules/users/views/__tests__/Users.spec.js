import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import Users from '../Users.vue';
import { useAuthStore } from '../../../auth/stores/auth.js';
import { action } from '../../../../test-find.js';

const { leave } = vi.hoisted(() => ({ leave: vi.fn() }));
vi.mock('../../../auth/leave.js', () => ({ leave }));

const ADA = { id: 1, name: 'Ada', email: 'ada@example.com', is_admin: true, projects_count: 0, can: { delete: false } };
const BOB = { id: 2, name: 'Bob', email: 'bob@example.com', is_admin: false, projects_count: 3, can: { delete: true } };

// Answers the list with `rows`, records every write and answers it with `respond`.
function mockApi(rows, respond = () => ({ ok: true, status: 204 })) {
    const writes = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        if (url.includes('/sanctum/csrf-cookie')) return { ok: true, status: 204, json: async () => null };
        if ((opts.method ?? 'GET') === 'GET') return { ok: true, status: 200, json: async () => ({ data: rows }) };
        writes.push({ method: opts.method, url });
        const answer = respond();
        return { json: async () => answer.body ?? null, ...answer };
    });
    return writes;
}

async function mountPage() {
    const wrapper = mount(Users, { global: { stubs: { AppHeader: true } } });
    await flushPromises();
    return wrapper;
}

const rows = (wrapper) => wrapper.findAll('[data-user]');

describe('Users.vue', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
        useAuthStore().user = { id: 1, name: 'Ada', is_admin: true };
    });
    afterEach(() => vi.restoreAllMocks());

    it('lists every user with their email, projects and whether they are an admin', async () => {
        mockApi([ADA, BOB]);
        const wrapper = await mountPage();

        expect(rows(wrapper).map((r) => r.find('.row__title').text())).toEqual(['Ada', 'Bob']);
        expect(rows(wrapper).map((r) => r.find('[data-admin]').exists())).toEqual([true, false]);
        expect(rows(wrapper)[1].text()).toContain('bob@example.com');
        expect(rows(wrapper)[1].text()).toContain('3 projects');
    });

    it('offers Delete only where the row allows it', async () => {
        mockApi([ADA, BOB]);
        const wrapper = await mountPage();

        expect(action(rows(wrapper)[0], 'delete').exists()).toBe(false);
        expect(action(rows(wrapper)[1], 'delete').exists()).toBe(true);
    });

    it('deletes behind a confirmation, and the user leaves the list', async () => {
        const writes = mockApi([ADA, BOB]);
        const wrapper = await mountPage();

        await action(rows(wrapper)[1], 'delete').trigger('click');
        expect(writes).toEqual([]);
        const dialog = wrapper.get('[role="alertdialog"]');
        expect(dialog.text()).toContain('Bob');

        await action(dialog, 'confirm').trigger('click');
        await flushPromises();

        expect(writes).toEqual([{ method: 'DELETE', url: '/api/users/2' }]);
        expect(rows(wrapper).map((r) => r.find('.row__title').text())).toEqual(['Ada']);
        expect(leave).not.toHaveBeenCalled();
    });

    it('signs out after an admin deletes their own account', async () => {
        mockApi([{ ...ADA, can: { delete: true } }, BOB]);
        const wrapper = await mountPage();

        await action(rows(wrapper)[0], 'delete').trigger('click');
        await action(wrapper.get('[role="alertdialog"]'), 'confirm').trigger('click');
        await flushPromises();

        expect(leave).toHaveBeenCalledWith('/login');
    });

    it('keeps the user and says why when the delete is refused', async () => {
        mockApi([ADA, BOB], () => ({ ok: false, status: 422, body: { errors: { user: ['The last admin cannot be deleted.'] } } }));
        const wrapper = await mountPage();

        await action(rows(wrapper)[1], 'delete').trigger('click');
        await action(wrapper.get('[role="alertdialog"]'), 'confirm').trigger('click');
        await flushPromises();

        expect(rows(wrapper)).toHaveLength(2);
        expect(wrapper.find('[role="alert"]').text()).toContain('Could not delete Bob');
    });

    it('says so when the list cannot be loaded', async () => {
        global.fetch = vi.fn(async () => ({ ok: false, status: 403, json: async () => ({ message: 'no' }) }));
        const wrapper = await mountPage();

        expect(wrapper.find('.field__error').exists()).toBe(true);
    });
});
