import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { setActivePinia, createPinia } from 'pinia';
import { useMembersStore } from '../members.js';

function member(overrides = {}) {
    return { id: 1, name: 'Ada Dev', email: 'ada@example.com', role: 'developer', can: { remove: true }, ...overrides };
}

// Route by URL + method: /members GET answers the roster + meta; POST echoes the
// body as a new member; DELETE 204s.
function mockApi({ roster = [], canManage = true, assignableRoles = [], write } = {}) {
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/members')) {
            return { ok: true, status: 200, json: async () => ({ data: roster, meta: { can_manage: canManage, assignable_roles: assignableRoles } }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        const body = opts.body ? JSON.parse(opts.body) : null;
        if (write) write({ url, method, body });
        if (method === 'DELETE') {
            return { ok: true, status: 204, json: async () => null };
        }
        return { ok: true, status: 200, json: async () => ({ data: { ...member({ id: 99 }), ...body } }) };
    });
}

describe('members store', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('loads the open project\'s roster once, by id and name-sorted, with its meta', async () => {
        mockApi({ roster: [member({ id: 2, name: 'Mia' }), member({ id: 1, name: 'Ada' })], canManage: true, assignableRoles: ['developer', 'stakeholder'] });
        const store = useMembersStore();

        await store.load('kopplr-werkt');
        await store.load('kopplr-werkt');

        expect(store.items.map((m) => m.name)).toEqual(['Ada', 'Mia']);
        expect(store.canManage).toBe(true);
        expect(store.assignableRoles).toEqual(['developer', 'stakeholder']);
        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('replaces the roster when another project is loaded', async () => {
        mockApi({ roster: [member()] });
        const store = useMembersStore();

        await store.load('one');
        await store.load('two');

        expect(store.project).toBe('two');
        expect(global.fetch).toHaveBeenCalledTimes(2);
    });

    it('reloads silently: no loading flag, the roster replaced, a failure keeps it', async () => {
        mockApi({ roster: [member({ id: 1 })] });
        const store = useMembersStore();
        await store.load('kopplr-werkt');

        mockApi({ roster: [member({ id: 1 }), member({ id: 2, name: 'Bo' })] });
        const reload = store.load('kopplr-werkt', { silent: true });
        expect(store.loading).toBe(false);
        await reload;
        expect(store.items).toHaveLength(2);

        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        await store.load('kopplr-werkt', { silent: true });
        expect(store.items).toHaveLength(2);
        expect(store.error).toBe(false);
    });

    it('sets error on a failed load', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const store = useMembersStore();

        await store.load('kopplr-werkt');

        expect(store.error).toBe(true);
    });

    it('invite posts and the new member joins the roster', async () => {
        let sent = null;
        mockApi({ roster: [member({ id: 1, name: 'Mia' })], write: (w) => { sent = w; } });
        const store = useMembersStore();
        await store.load('kopplr-werkt');

        await store.invite({ email: 'ada@example.com', name: 'Ada', role: 'developer' });

        expect(sent.method).toBe('POST');
        expect(sent.url).toBe('/api/projects/kopplr-werkt/members');
        expect(store.items.map((m) => m.name)).toEqual(['Ada', 'Mia']);
    });

    it('destroy deletes and drops the member from the roster', async () => {
        let sent = null;
        mockApi({ roster: [member({ id: 1 })], write: (w) => { sent = w; } });
        const store = useMembersStore();
        await store.load('kopplr-werkt');

        await store.destroy(1);

        expect(sent.method).toBe('DELETE');
        expect(sent.url).toBe('/api/projects/kopplr-werkt/members/1');
        expect(store.items).toHaveLength(0);
    });

    it('propagates a rejected destroy (e.g. last product-owner) and keeps the member', async () => {
        global.fetch = vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (method === 'GET') {
                return { ok: true, status: 200, json: async () => ({ data: [member({ id: 1 })], meta: {} }) };
            }
            return { ok: false, status: 422, json: async () => ({ errors: { role: ['A project must keep at least one product-owner.'] } }) };
        });
        const store = useMembersStore();
        await store.load('kopplr-werkt');

        await expect(store.destroy(1)).rejects.toMatchObject({ status: 422 });
        expect(store.items).toHaveLength(1);
    });
});
