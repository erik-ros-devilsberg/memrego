import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount as mountBare } from '@vue/test-utils';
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
        can: { rename: true, revoke: true, remove: true, configure: true },
        ...overrides,
    };
}

// Route fetch by URL + method: the `/tokens` GET answers the list, `/api/tokens`
// my `own`; PUT links one of those; DELETE 204s. Nothing here creates a token.
function mockApi({ tokens = [], own = [], canLink = true, write } = {}) {
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'GET' && url === '/api/tokens') {
            return { ok: true, status: 200, json: async () => ({ data: own }) };
        }
        if (method === 'GET' && url.endsWith('/tokens')) {
            return { ok: true, status: 200, json: async () => ({ data: tokens, meta: { can_link: canLink } }) };
        }
        if (url.includes('/sanctum/csrf-cookie')) {
            return { ok: true, status: 204, json: async () => null };
        }
        const body = opts.body ? JSON.parse(opts.body) : null;
        if (write) write({ url, method, body });
        if (method === 'DELETE') {
            return { ok: true, status: 204, json: async () => null };
        }
        if (method === 'PUT') {
            return { ok: true, status: 200, json: async () => ({ data: own.find((t) => url.endsWith(`/${t.id}`)) }) };
        }
        throw new Error(`unexpected ${method} ${url}`);
    });
}

const mount = (component, options) => mountBare(component, { ...options, global: { stubs: { RouterLink: { template: '<a><slot /></a>' } } } });

describe('ProjectTokens.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('lists tokens with owner and a remove control', async () => {
        mockApi({ tokens: [token()] });

        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        expect(wrapper.text()).toContain('ci-agent');
        expect(wrapper.text()).toContain('Ada Dev');
        expect(wrapper.find('button[aria-label="Remove from this project"]').exists()).toBe(true);
    });

    it('shows when each token expires and when it was last used', async () => {
        mockApi({ tokens: [token({ last_used_at: '2026-08-01T00:00:00Z' })] });
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        const meta = wrapper.text();
        expect(meta).toContain(`expires ${new Date('2027-07-18T00:00:00Z').toLocaleDateString()}`);
        expect(meta).toContain(`last used ${new Date('2026-08-01T00:00:00Z').toLocaleDateString()}`);
    });

});

describe('ProjectTokens.vue new button', () => {
    afterEach(() => vi.restoreAllMocks());

    it('removes a token from the project only once confirmed', async () => {
        const sent = [];
        mockApi({ tokens: [token()], write: (w) => sent.push([w.method, w.url]) });
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await wrapper.find('button[aria-label="Remove from this project"]').trigger('click');
        expect(sent).toEqual([]);
        await wrapper.findAll('button').filter((b) => b.text() === 'Cancel').at(-1).trigger('click');
        expect(wrapper.text()).toContain('ci-agent');

        await wrapper.find('button[aria-label="Remove from this project"]').trigger('click');
        await wrapper.findAll('button').filter((b) => b.text() === 'Remove').at(-1).trigger('click');
        await flushPromises();

        expect(sent).toEqual([['DELETE', '/api/projects/kopplr-werkt/tokens/1']]);
        expect(wrapper.text()).not.toContain('ci-agent');
    });

    it('offers no rename and no review setting here, and revoke only on someone else\'s token', async () => {
        const sent = [];
        mockApi({
            tokens: [token(), token({ id: 2, name: 'theirs', can: { rename: false, revoke: true, remove: true, configure: false } })],
            write: (w) => sent.push([w.method, w.url]),
        });
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        expect(wrapper.find('button[aria-label="Rename token"]').exists()).toBe(false);
        expect(wrapper.find('input[type="checkbox"]').exists()).toBe(false);
        const revokes = wrapper.findAll('button[aria-label="Revoke token"]');
        expect(revokes).toHaveLength(1);

        await revokes[0].trigger('click');
        expect(wrapper.text()).toContain('Revoke “theirs” on every project?');
        await wrapper.findAll('button').filter((b) => b.text() === 'Revoke').at(-1).trigger('click');
        await flushPromises();
        expect(sent).toEqual([['DELETE', '/api/tokens/2']]);
    });

    it('links one of my tokens that is not on the project yet', async () => {
        const sent = [];
        mockApi({ tokens: [token()], own: [token(), token({ id: 7, name: 'Laptop' })], write: (w) => sent.push([w.method, w.url]) });
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        await wrapper.find('button[aria-label="Add one of your tokens"]').trigger('click');
        await flushPromises();
        const select = wrapper.find('select[name="token"]');
        expect(select.findAll('option').map((o) => o.text())).toEqual(['Choose a token', 'Laptop']);

        await select.setValue(7);
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(sent).toEqual([['PUT', '/api/projects/kopplr-werkt/tokens/7']]);
        expect(wrapper.find('select[name="token"]').exists()).toBe(false);
        expect(wrapper.findAll('.row__title').map((n) => n.text())).toEqual(['ci-agent', 'Laptop']);
    });

    it('only adds tokens here, it never creates one', async () => {
        mockApi({ tokens: [] });
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        expect(wrapper.find('button[aria-label="New token"]').exists()).toBe(false);
        await wrapper.find('button[aria-label="Add one of your tokens"]').trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('You have no other tokens to add.');
        expect(wrapper.text()).toContain('your account page');
    });

    it('offers no add where the actor may not', async () => {
        mockApi({ canLink: false });
        const wrapper = mount(ProjectTokens, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        expect(wrapper.find('button[aria-label="Add one of your tokens"]').exists()).toBe(false);
    });
});
