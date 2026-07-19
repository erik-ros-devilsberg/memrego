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

    it('loads a project bucket with roster, canManage and assignableRoles, cached', async () => {
        mockApi({ roster: [member()], canManage: true, assignableRoles: ['developer', 'stakeholder'] });
        const store = useMembersStore();

        await store.load('kopplr-werkt');
        await store.load('kopplr-werkt');
        const bucket = store.for('kopplr-werkt');

        expect(bucket.members).toHaveLength(1);
        expect(bucket.canManage).toBe(true);
        expect(bucket.assignableRoles).toEqual(['developer', 'stakeholder']);
        expect(global.fetch).toHaveBeenCalledTimes(1);
    });

    it('keeps buckets independent per project slug', async () => {
        mockApi({ roster: [member()] });
        const store = useMembersStore();

        await store.load('one');
        await store.load('two');

        expect(store.for('one')).not.toBe(store.for('two'));
        expect(global.fetch).toHaveBeenCalledTimes(2);
    });

    it('sets error on a failed load', async () => {
        global.fetch = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
        const store = useMembersStore();

        await store.load('kopplr-werkt');

        expect(store.for('kopplr-werkt').error).toBe(true);
    });

    it('invite posts and inserts the new member name-sorted', async () => {
        let sent = null;
        mockApi({ roster: [member({ id: 1, name: 'Mia' })], write: (w) => { sent = w; } });
        const store = useMembersStore();
        await store.load('kopplr-werkt');

        await store.invite('kopplr-werkt', { email: 'ada@example.com', name: 'Ada', role: 'developer' });

        expect(sent.method).toBe('POST');
        expect(sent.url).toBe('/api/projects/kopplr-werkt/members');
        // The store returns { name: 'Ada' } from the echoed body; it sorts before Mia.
        expect(store.for('kopplr-werkt').members.map((m) => m.name)).toEqual(['Ada', 'Mia']);
    });

    it('remove deletes and drops the member from the roster', async () => {
        let sent = null;
        mockApi({ roster: [member({ id: 1 })], write: (w) => { sent = w; } });
        const store = useMembersStore();
        await store.load('kopplr-werkt');

        await store.remove('kopplr-werkt', 1);

        expect(sent.method).toBe('DELETE');
        expect(sent.url).toBe('/api/projects/kopplr-werkt/members/1');
        expect(store.for('kopplr-werkt').members).toHaveLength(0);
    });

    it('propagates a rejected remove (e.g. last product-owner)', async () => {
        mockApi({ roster: [member({ id: 1 })] });
        // Override to reject the DELETE with a 422.
        global.fetch = vi.fn(async (url, opts = {}) => {
            const method = opts.method ?? 'GET';
            if (method === 'GET') {
                return { ok: true, status: 200, json: async () => ({ data: [member({ id: 1 })], meta: {} }) };
            }
            return { ok: false, status: 422, json: async () => ({ errors: { role: ['A project must keep at least one product-owner.'] } }) };
        });
        const store = useMembersStore();
        await store.load('kopplr-werkt');

        await expect(store.remove('kopplr-werkt', 1)).rejects.toMatchObject({ status: 422 });
        // The member stays in the roster since the delete failed.
        expect(store.for('kopplr-werkt').members).toHaveLength(1);
    });
});
