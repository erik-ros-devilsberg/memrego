import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import ProjectMembers from '../ProjectMembers.vue';

function member(overrides = {}) {
    return {
        id: 1,
        name: 'Ada Dev',
        email: 'ada@example.com',
        role: 'developer',
        can: { update: true, remove: true },
        ...overrides,
    };
}

// Route fetch by URL + method. The `/members` GET answers the roster; `onWrite`
// captures the last write and returns a canned resource.
function mockApi({ members = [], canManage = true, assignableRoles = [], write } = {}) {
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/members')) {
            return { ok: true, status: 200, json: async () => ({ data: members, meta: { can_manage: canManage, assignable_roles: assignableRoles } }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        // A write.
        const body = opts.body ? JSON.parse(opts.body) : null;
        if (write) write({ url, method, body });
        return { ok: true, status: method === 'DELETE' ? 204 : 200, json: async () => ({ data: { ...member(), ...body, id: 99 } }) };
    });
}

describe('ProjectMembers.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('offers only the assignable roles to a product-owner (no product-owner option)', async () => {
        mockApi({
            members: [member()],
            canManage: true,
            assignableRoles: ['developer', 'stakeholder'],
        });

        const wrapper = mount(ProjectMembers, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        const options = wrapper.find('select').findAll('option').map((o) => o.element.value);
        expect(options).toEqual(['developer', 'stakeholder']);
        expect(options).not.toContain('product-owner');
    });

    it('renders read-only with no controls for a non-manager', async () => {
        mockApi({
            members: [member({ can: { update: false, remove: false } })],
            canManage: false,
            assignableRoles: [],
        });

        const wrapper = mount(ProjectMembers, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        expect(wrapper.find('select').exists()).toBe(false);
        expect(wrapper.find('button').exists()).toBe(false);
        expect(wrapper.text()).toContain('Ada Dev');
    });

    it('PATCHes the new role when a role is changed', async () => {
        let sent = null;
        mockApi({
            members: [member()],
            assignableRoles: ['developer', 'stakeholder'],
            write: (w) => { sent = w; },
        });

        const wrapper = mount(ProjectMembers, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await wrapper.find('select').setValue('stakeholder');
        await flushPromises();

        expect(sent.method).toBe('PATCH');
        expect(sent.url).toBe('/api/projects/kopplr-werkt/members/1');
        expect(sent.body).toEqual({ role: 'stakeholder' });
    });

    it('DELETEs and drops the row when a member is removed', async () => {
        let sent = null;
        mockApi({
            members: [member()],
            assignableRoles: ['developer', 'stakeholder'],
            write: (w) => { sent = w; },
        });

        const wrapper = mount(ProjectMembers, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await wrapper.get('.btn--danger').trigger('click');
        await flushPromises();

        expect(sent.method).toBe('DELETE');
        expect(sent.url).toBe('/api/projects/kopplr-werkt/members/1');
        expect(wrapper.text()).not.toContain('Ada Dev');
    });

    it('POSTs email, name and role when a member is invited', async () => {
        let sent = null;
        mockApi({
            members: [],
            assignableRoles: ['developer', 'stakeholder'],
            write: (w) => { sent = w; },
        });

        const wrapper = mount(ProjectMembers, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        // Open the invite panel, fill it in, submit.
        await wrapper.get('.project-members__add .btn').trigger('click');
        await wrapper.get('input[aria-label="Email to invite"]').setValue('grace@example.com');
        await wrapper.get('input[aria-label="Name"]').setValue('Grace New');
        await wrapper.get('form').trigger('submit.prevent');
        await flushPromises();

        expect(sent.method).toBe('POST');
        expect(sent.url).toBe('/api/projects/kopplr-werkt/members');
        expect(sent.body).toEqual({ email: 'grace@example.com', name: 'Grace New', role: 'developer' });
    });

    it('invites a person with no name, sending null for it', async () => {
        let sent = null;
        mockApi({
            members: [],
            assignableRoles: ['developer', 'stakeholder'],
            write: (w) => { sent = w; },
        });

        const wrapper = mount(ProjectMembers, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await wrapper.get('.project-members__add .btn').trigger('click');
        await wrapper.get('input[aria-label="Email to invite"]').setValue('anon@example.com');
        await wrapper.get('form').trigger('submit.prevent');
        await flushPromises();

        expect(sent.body).toEqual({ email: 'anon@example.com', name: null, role: 'developer' });
    });
});
