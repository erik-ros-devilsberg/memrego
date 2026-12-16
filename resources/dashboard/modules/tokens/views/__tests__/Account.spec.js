import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { useProjectsStore } from '../../../projects/stores/projects.js';
import Account from '../Account.vue';
import { action } from '../../../../test-find.js';

const alpha = { slug: 'alpha', name: 'Alpha', human_sends_to_review: true };
const can = { rename: true, revoke: true };
const token = (overrides = {}) => ({ id: 1, name: 'Laptop', owner: { name: 'Ada' }, created_at: '2026-07-18T00:00:00Z', projects: [alpha], can, ...overrides });
const ok = (data, status = 200) => ({ ok: true, status, json: async () => data });

function mockApi(list, fail = false) {
    const sent = [];
    global.fetch = vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (url.includes('/sanctum/csrf-cookie')) return ok(null, 204);
        if (method === 'GET') return ok({ data: list });
        const body = opts.body ? JSON.parse(opts.body) : null;
        sent.push([method, url, body]);
        if (fail) return { ok: false, status: 500, json: async () => ({}) };
        if (method === 'DELETE') return ok(null, 204);
        if (method === 'POST') return ok({ data: { ...token({ id: 9 }), name: body.name, plain_text_token: '9|plain' } }, 201);
        return ok({ data: { ...list[0], human_sends_to_review: true, ...body } });
    });
    return sent;
}

async function page() {
    const projects = useProjectsStore();
    projects.loaded = true;
    projects.byId = {
        1: { id: 1, slug: 'alpha', name: 'Alpha', status: 'active' },
        2: { id: 2, slug: 'beta', name: 'Beta', status: 'active' },
        3: { id: 3, slug: 'old', name: 'Old', status: 'archived' },
    };
    const wrapper = mount(Account, { global: { stubs: { AppHeader: { template: '<div><slot /></div>' } } } });
    await flushPromises();
    return wrapper;
}

const confirm = (wrapper) => action(wrapper.get('[role="alertdialog"]'), 'confirm').trigger('click');

describe('Account.vue', () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        document.cookie = 'XSRF-TOKEN=test-token';
    });
    afterEach(() => vi.restoreAllMocks());

    it('lists my tokens with their projects, one without projects too', async () => {
        mockApi([token(), token({ id: 2, name: 'Spare', projects: [] })]);
        const wrapper = await page();

        expect(wrapper.text()).toContain('Laptop');
        expect(wrapper.find('[data-token-project="alpha"]').text()).toContain('Alpha');
        expect(wrapper.text()).toContain('Spare');
        expect(wrapper.findAll('[data-token-project]')).toHaveLength(1);
    });

    it('offers the projects the token is not on yet, not archived ones, and adds one', async () => {
        const sent = mockApi([token()]);
        const wrapper = await page();

        const select = wrapper.find('select[name="project"]');
        expect(select.findAll('option').map((o) => o.text()).slice(1)).toEqual(['Beta']);

        await select.setValue('beta');
        await flushPromises();

        expect(sent).toEqual([['PUT', '/api/projects/beta/tokens/1', null]]);
        expect(wrapper.find('[data-token-project="beta"]').exists()).toBe(true);
    });

    it('removes a project only once confirmed', async () => {
        const sent = mockApi([token()]);
        const wrapper = await page();

        await action(wrapper, 'remove-from').trigger('click');
        expect(sent).toEqual([]);

        await confirm(wrapper);
        await flushPromises();
        expect(sent).toEqual([['DELETE', '/api/projects/alpha/tokens/1', null]]);
    });

    it('sets who sends the sprint to review per project, and puts the box back on failure', async () => {
        const sent = mockApi([token()], true);
        const wrapper = await page();

        const box = wrapper.find('[data-token-project="alpha"] input[type="checkbox"]');
        await box.setValue(false);
        await flushPromises();

        expect(sent).toEqual([['PATCH', '/api/projects/alpha/tokens/1', { human_sends_to_review: false }]]);
        expect(box.element.checked).toBe(true);
        expect(wrapper.text()).toContain('Could not save.');
    });

    it('renames in place and revokes on every project once confirmed', async () => {
        const sent = mockApi([token()]);
        const wrapper = await page();

        await action(wrapper, 'rename-token').trigger('click');
        await wrapper.find('input[name="name"]').setValue('Desktop');
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(wrapper.find('.row__title').text()).toBe('Desktop');

        await action(wrapper, 'revoke-token').trigger('click');
        await confirm(wrapper);
        await flushPromises();

        expect(sent).toEqual([['PATCH', '/api/tokens/1', { name: 'Desktop' }], ['DELETE', '/api/tokens/1', null]]);
        expect(wrapper.text()).not.toContain('Desktop');
    });

    it('creates a token for the projects I pick and shows its value once', async () => {
        const sent = mockApi([]);
        const wrapper = await page();

        await action(wrapper, 'new-token').trigger('click');
        const form = wrapper.find('[data-dialog="new-token"] form');
        expect(form.findAll('input[name="projects"]').map((i) => i.element.value)).toEqual(['alpha', 'beta']);

        await form.find('input[name="name"]').setValue('Desktop');
        await form.find('input[name="password"]').setValue('secret');
        await form.trigger('submit');
        expect(sent).toEqual([]);
        expect(form.text()).toContain('Choose at least one project.');

        await form.find('input[value="alpha"]').setValue(true);
        await form.trigger('submit');
        await flushPromises();

        expect(sent).toEqual([['POST', '/api/tokens', { name: 'Desktop', description: null, password: 'secret', projects: ['alpha'] }]]);
        const hub = window.location.origin;
        expect(wrapper.findAll('pre').map((n) => n.text())).toEqual([
            `mkdir -p ~/.config/memrego\necho '${hub} 9|plain' >> ~/.config/memrego/credentials\nchmod 600 ~/.config/memrego/credentials`,
            `AGILE_AGENTIC_API_URL=${hub}\nAGILE_AGENTIC_PROJECT=alpha`,
        ]);
        const writeText = vi.fn(async () => {});
        vi.stubGlobal('navigator', { clipboard: { writeText } });
        await action(wrapper, 'copy').trigger('click');
        expect(writeText.mock.calls[0][0]).toContain(`echo '${hub} 9|plain'`);
        vi.unstubAllGlobals();
        expect(wrapper.find('[data-dialog="new-token"]').exists()).toBe(false);

        await action(wrapper, 'done').trigger('click');
        expect(wrapper.text()).not.toContain('9|plain');
        expect(wrapper.find('[data-token-project="alpha"]').exists()).toBe(true);
    });
});
