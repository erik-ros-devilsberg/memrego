import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import ProjectTokens from '../ProjectTokens.vue';

function token(overrides = {}) {
    return {
        id: 1,
        name: 'ci-agent',
        description: 'Nightly build.',
        owner: { id: 5, name: 'Ada Dev', email: 'ada@example.com' },
        created_at: '2026-07-18T00:00:00Z',
        expires_at: '2027-07-18T00:00:00Z',
        last_used_at: null,
        can: { revoke: true },
        ...overrides,
    };
}

// Route fetch by URL + method. The `/tokens` GET answers the list; a POST returns
// a canned token carrying a plaintext value; DELETE 204s.
function mockApi({ tokens = [], canCreate = true, write } = {}) {
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url.endsWith('/tokens')) {
            return { ok: true, status: 200, json: async () => ({ data: tokens, meta: { can_create: canCreate } }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        const body = opts.body ? JSON.parse(opts.body) : null;
        if (write) write({ url, method, body });
        if (method === 'DELETE') {
            return { ok: true, status: 204, json: async () => null };
        }
        if (method === 'PATCH') {
            return { ok: true, status: 200, json: async () => ({ data: { ...token({ id: Number(url.split('/').pop()) }), ...body } }) };
        }
        return { ok: true, status: 201, json: async () => ({ data: { ...token({ id: 99 }), ...body, plain_text_token: '99|secretplaintext' } }) };
    });
}

const newToken = (wrapper) => wrapper.find('button[aria-label="New token"]');
const openCreate = (wrapper) => newToken(wrapper).trigger('click');

describe('ProjectTokens.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('lists tokens with owner and a revoke control', async () => {
        mockApi({ tokens: [token()] });

        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        expect(wrapper.text()).toContain('ci-agent');
        expect(wrapper.text()).toContain('Ada Dev');
        expect(wrapper.find('button[aria-label="Revoke token"]').exists()).toBe(true);
    });

    it('shows when each token expires and when it was last used', async () => {
        mockApi({ tokens: [token({ last_used_at: '2026-08-01T00:00:00Z' })] });
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        const meta = wrapper.text();
        expect(meta).toContain(`expires ${new Date('2027-07-18T00:00:00Z').toLocaleDateString()}`);
        expect(meta).toContain(`last used ${new Date('2026-08-01T00:00:00Z').toLocaleDateString()}`);
    });

    it('lets the owner turn off that a human sends the sprint to review', async () => {
        const writes = [];
        mockApi({
            tokens: [token({ human_sends_to_review: true, can: { revoke: true, configure: true } })],
            write: (w) => writes.push(w),
        });
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        const toggle = wrapper.find('input[type="checkbox"][name="human_sends_to_review"]');
        expect(toggle.element.checked).toBe(true);
        expect(wrapper.text()).toContain('A human developer sends the sprint to review');
        await toggle.setValue(false);
        await flushPromises();

        expect(writes).toEqual([{ url: '/api/projects/kopplr-werkt/tokens/1', method: 'PATCH', body: { human_sends_to_review: false } }]);
    });

    it('shows the setting read-only to anyone but the owner', async () => {
        mockApi({ tokens: [token({ human_sends_to_review: true, can: { revoke: true, configure: false } })] });
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        expect(wrapper.find('input[name="human_sends_to_review"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('A human developer sends the sprint to review');
    });

    it('hides the create button when the actor cannot create', async () => {
        mockApi({ tokens: [], canCreate: false });

        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        expect(newToken(wrapper).exists()).toBe(false);
    });

    it('does not POST when the name is empty (required)', async () => {
        let sent = null;
        mockApi({ tokens: [], write: (w) => { sent = w; } });

        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await openCreate(wrapper);
        // Leave the name blank; only fill the (optional) description.
        await wrapper.get('textarea[aria-label="Token description"]').setValue('desc only');
        await wrapper.get('form').trigger('submit.prevent');
        await flushPromises();

        expect(sent).toBeNull();
    });

    it('does not POST without the current password (required)', async () => {
        let sent = null;
        mockApi({ tokens: [], write: (w) => { sent = w; } });

        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await openCreate(wrapper);
        await wrapper.get('input[aria-label="Agent name"]').setValue('ci-agent');
        await wrapper.get('form').trigger('submit.prevent');
        await flushPromises();

        expect(sent).toBeNull();
        expect(wrapper.get('input[aria-label="Current password"]').attributes('type')).toBe('password');
    });

    it('POSTs with a null description when it is left blank', async () => {
        let sent = null;
        mockApi({ tokens: [], write: (w) => { sent = w; } });

        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await openCreate(wrapper);
        await wrapper.get('input[aria-label="Agent name"]').setValue('ci-agent');
        await wrapper.get('input[aria-label=\"Current password\"]').setValue('secret');
        await wrapper.get('form').trigger('submit.prevent');
        await flushPromises();

        expect(sent.method).toBe('POST');
        expect(sent.body).toEqual({ name: 'ci-agent', description: null, password: 'secret' });
    });

    it('POSTs name and description and reveals the plaintext once', async () => {
        let sent = null;
        mockApi({ tokens: [], write: (w) => { sent = w; } });

        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await openCreate(wrapper);
        await wrapper.get('input[aria-label="Agent name"]').setValue('ci-agent');
        await wrapper.get('input[aria-label=\"Current password\"]').setValue('secret');
        await wrapper.get('textarea[aria-label="Token description"]').setValue('Nightly build.');
        await wrapper.get('form').trigger('submit.prevent');
        await flushPromises();

        expect(sent.method).toBe('POST');
        expect(sent.url).toBe('/api/projects/kopplr-werkt/tokens');
        expect(sent.body).toEqual({ name: 'ci-agent', description: 'Nightly build.', password: 'secret' });

        // The secret shows once inside the new token's card; the details stay
        // hidden until Done is clicked.
        expect(wrapper.find('.secret__value').text()).toBe('99|secretplaintext');
        expect(wrapper.text()).not.toContain('Nightly build.');

        const done = wrapper.findAll('button').find((b) => b.text() === 'Done');
        await done.trigger('click');

        expect(wrapper.find('.secret__value').exists()).toBe(false);
        expect(wrapper.text()).toContain('Nightly build.');
    });

    it('appends a newly created token to the bottom of the list', async () => {
        mockApi({ tokens: [token({ id: 1, name: 'existing' })] });

        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await openCreate(wrapper);
        await wrapper.get('input[aria-label="Agent name"]').setValue('brand-new');
        await wrapper.get('input[aria-label=\"Current password\"]').setValue('secret');
        await wrapper.get('form').trigger('submit.prevent');
        await flushPromises();

        const titles = wrapper.findAll('.row__title').map((n) => n.text());
        expect(titles).toEqual(['existing', 'brand-new']);
    });

    it('copies the revealed token to the clipboard from its secret line', async () => {
        const writeText = vi.fn().mockResolvedValue();
        Object.assign(navigator, { clipboard: { writeText } });
        mockApi({ tokens: [] });

        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await openCreate(wrapper);
        await wrapper.get('input[aria-label="Agent name"]').setValue('ci-agent');
        await wrapper.get('input[aria-label=\"Current password\"]').setValue('secret');
        await wrapper.get('form').trigger('submit.prevent');
        await flushPromises();

        // The copy button on the secret line writes the value to the clipboard.
        await wrapper.get('.secret .btn').trigger('click');
        await flushPromises();

        expect(writeText).toHaveBeenCalledWith('99|secretplaintext');
        expect(wrapper.find('.secret').text()).toContain('Copied');
    });

    it('does not DELETE until the revoke is confirmed, then drops the row', async () => {
        let sent = null;
        mockApi({ tokens: [token()], write: (w) => { sent = w; } });

        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        // Clicking Revoke opens the confirm dialog but sends nothing yet.
        await wrapper.get('button[aria-label="Revoke token"]').trigger('click');
        await flushPromises();
        expect(sent).toBeNull();
        expect(wrapper.find('.modal--confirm').exists()).toBe(true);

        // Confirming fires the DELETE and drops the row.
        await wrapper.get('.modal--confirm .btn--danger').trigger('click');
        await flushPromises();

        expect(sent.method).toBe('DELETE');
        expect(sent.url).toBe('/api/projects/kopplr-werkt/tokens/1');
        expect(wrapper.text()).not.toContain('ci-agent');
    });

    it('does not DELETE when the revoke is cancelled', async () => {
        let sent = null;
        mockApi({ tokens: [token()], write: (w) => { sent = w; } });

        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await wrapper.get('button[aria-label="Revoke token"]').trigger('click');
        await flushPromises();
        // Cancel dismisses the dialog and leaves the token in place.
        await wrapper.get('.modal--confirm .btn').trigger('click');
        await flushPromises();

        expect(sent).toBeNull();
        expect(wrapper.find('.modal--confirm').exists()).toBe(false);
        expect(wrapper.text()).toContain('ci-agent');
    });

    it('asks for the agent name and says it is how the agent shows up', async () => {
        mockApi();
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await openCreate(wrapper);
        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.text()).toContain('Agent name');
        expect(dialog.text()).toContain('how the agent shows up');
    });

    it('renames a token in place', async () => {
        const writes = [];
        mockApi({ tokens: [token({ can: { revoke: true, rename: true } })], write: (w) => writes.push(w) });
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await wrapper.get('button[aria-label="Rename token"]').trigger('click');
        const input = wrapper.get('input[aria-label="New agent name"]');
        expect(input.element.value).toBe('ci-agent');
        await input.setValue('Builder');
        await wrapper.get('form[aria-label="Rename token"]').trigger('submit.prevent');
        await flushPromises();

        expect(writes).toEqual([{ url: '/api/projects/kopplr-werkt/tokens/1', method: 'PATCH', body: { name: 'Builder' } }]);
        expect(wrapper.find('input[aria-label="New agent name"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('Builder');
    });

    it('does not send an empty name, and cancelling keeps the old one', async () => {
        const writes = [];
        mockApi({ tokens: [token({ can: { revoke: true, rename: true } })], write: (w) => writes.push(w) });
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await wrapper.get('button[aria-label="Rename token"]').trigger('click');
        await wrapper.get('input[aria-label="New agent name"]').setValue('   ');
        await wrapper.get('form[aria-label="Rename token"]').trigger('submit.prevent');
        await flushPromises();
        expect(writes).toEqual([]);

        await wrapper.findAll('button').find((b) => b.text() === 'Cancel').trigger('click');
        expect(wrapper.find('input[aria-label="New agent name"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('ci-agent');
    });

    it('offers no rename where the token does not allow it', async () => {
        mockApi({ tokens: [token({ can: { revoke: true, rename: false } })] });
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        expect(wrapper.find('button[aria-label="Rename token"]').exists()).toBe(false);
    });

    it('creates in a modal titled New agent token', async () => {
        global.fetch = vi.fn(async () => ({ ok: true, status: 200, json: async () => ({ data: [], meta: { can_create: true } }) }));
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await openCreate(wrapper);
        expect(wrapper.find('[role="dialog"][aria-label="New agent token"]').exists()).toBe(true);
    });
});

describe('ProjectTokens.vue new button', () => {
    afterEach(() => vi.restoreAllMocks());

    it('is a plain + with no label text', async () => {
        mockApi();
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();
        expect(newToken(wrapper).exists()).toBe(true);
        expect(newToken(wrapper).text()).toBe('');
    });
});
