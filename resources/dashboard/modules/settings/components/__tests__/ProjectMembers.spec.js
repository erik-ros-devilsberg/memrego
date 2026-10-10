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

const openInvite = (wrapper) => wrapper.findAll('button').find((b) => b.text() === 'Invite member').trigger('click');

describe('ProjectMembers.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('offers only the assignable roles in the invite form (no product-owner option)', async () => {
        mockApi({
            members: [member()],
            canManage: true,
            assignableRoles: ['developer', 'stakeholder'],
        });

        const wrapper = mount(ProjectMembers, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        // The role is read-only on the card; the constrained roles appear in the invite form.
        await openInvite(wrapper);
        const options = wrapper.get('select[aria-label="Role to assign"]').findAll('option').map((o) => o.element.value);
        expect(options).toEqual(['developer', 'stakeholder']);
        expect(options).not.toContain('product-owner');
    });

    it('shows the role as read-only text on the card (no select)', async () => {
        mockApi({
            members: [member({ role: 'developer' })],
            canManage: true,
            assignableRoles: ['developer', 'stakeholder'],
        });

        const wrapper = mount(ProjectMembers, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        // No inline role editor on the roster; the role is plain text.
        expect(wrapper.find('.rows select').exists()).toBe(false);
        expect(wrapper.text()).toContain('Developer');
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

    it('does not DELETE until the removal is confirmed, then drops the row', async () => {
        let sent = null;
        mockApi({
            members: [member()],
            assignableRoles: ['developer', 'stakeholder'],
            write: (w) => { sent = w; },
        });

        const wrapper = mount(ProjectMembers, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        // Clicking Remove opens the confirm dialog but sends nothing yet.
        await wrapper.get('button[aria-label="Remove member"]').trigger('click');
        await flushPromises();
        expect(sent).toBeNull();
        expect(wrapper.find('.modal--confirm').exists()).toBe(true);

        // Confirming fires the DELETE and drops the row.
        await wrapper.get('.modal--confirm .btn--danger').trigger('click');
        await flushPromises();

        expect(sent.method).toBe('DELETE');
        expect(sent.url).toBe('/api/projects/kopplr-werkt/members/1');
        expect(wrapper.text()).not.toContain('Ada Dev');
    });

    it('does not DELETE when the removal is cancelled', async () => {
        let sent = null;
        mockApi({
            members: [member()],
            assignableRoles: ['developer', 'stakeholder'],
            write: (w) => { sent = w; },
        });

        const wrapper = mount(ProjectMembers, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await wrapper.get('button[aria-label="Remove member"]').trigger('click');
        await flushPromises();
        // Cancel dismisses the dialog and leaves the member in place.
        await wrapper.get('.modal--confirm .btn').trigger('click');
        await flushPromises();

        expect(sent).toBeNull();
        expect(wrapper.find('.modal--confirm').exists()).toBe(false);
        expect(wrapper.text()).toContain('Ada Dev');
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
        await openInvite(wrapper);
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

        await openInvite(wrapper);
        await wrapper.get('input[aria-label="Email to invite"]').setValue('anon@example.com');
        await wrapper.get('form').trigger('submit.prevent');
        await flushPromises();

        expect(sent.body).toEqual({ email: 'anon@example.com', name: null, role: 'developer' });
    });

    it('invites in a modal that explains how a new person gets in', async () => {
        global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: [], meta: { can_manage: true, assignable_roles: ['developer'] } }) }));
        const wrapper = mount(ProjectMembers, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await openInvite(wrapper);
        const dialog = wrapper.get('[role="dialog"][aria-label="Invite member"]');
        expect(dialog.text()).toContain('Forgot password');
    });
});
