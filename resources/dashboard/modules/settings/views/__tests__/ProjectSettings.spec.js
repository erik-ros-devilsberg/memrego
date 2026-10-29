import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import { routes } from '../../../../shared/router.js';

function project(overrides = {}) {
    return {
        id: 1,
        slug: 'kopplr-werkt',
        name: 'Kopplr Werkt',
        description: 'A brand.',
        status: 'active',
        role: 'product-owner',
        repo_url: null,
        goals: '',
        priorities: '',
        config: [],
        definition_of_done: ['Tests pass'],
        can: { update: true, edit_definition_of_done: true },
        ...overrides,
    };
}

function json(body, status = 200) {
    return { ok: status < 400, status, json: async () => body };
}

// Answer the project GET with `base`, echo a PATCH back merged onto it, and
// answer the members/tokens tabs with empty rosters.
function mockApi(base = project()) {
    return vi.fn(async (url, opts = {}) => {
        const method = opts.method ?? 'GET';
        if (method === 'PATCH') {
            return json({ data: { ...base, ...JSON.parse(opts.body) } });
        }
        if (method === 'PUT' && url.endsWith('/definition-of-done')) {
            return json({ data: { ...base, definition_of_done: JSON.parse(opts.body).items } });
        }
        if (url === '/api/projects/kopplr-werkt') {
            return json({ data: base });
        }
        return json({ data: [], meta: { can_manage: false, can_create: false, assignable_roles: [] } });
    });
}

async function mountSettings() {
    const router = createRouter({ history: createMemoryHistory(), routes });
    router.push('/projects/kopplr-werkt/settings');
    await router.isReady();
    const wrapper = mount({ template: '<router-view />' }, { global: { plugins: [router] } });
    await flushPromises();
    return { wrapper, router };
}

function writes() {
    return global.fetch.mock.calls.filter(([, opts = {}]) => (opts.method ?? 'GET') !== 'GET');
}

describe('ProjectSettings.vue', () => {
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('sits in the centred column the overviews use', async () => {
        global.fetch = mockApi();
        const { wrapper } = await mountSettings();

        expect(wrapper.find('.list-page .tabs').exists()).toBe(true);
    });

    it('saves the project in place and confirms it, staying on settings', async () => {
        global.fetch = mockApi();
        const { wrapper, router } = await mountSettings();

        await wrapper.find('input[name="name"]').setValue('Renamed');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(writes()).toHaveLength(1);
        expect(router.currentRoute.value.fullPath).toBe('/projects/kopplr-werkt/settings');
        expect(wrapper.find('.form__actions [role="status"]').text()).toBe('Saved.');
        // The shared header reflects the saved name.
        expect(wrapper.find('h1').text()).toBe('Renamed');
    });

    it('moves to the new slug and stays on settings after a slug change', async () => {
        global.fetch = mockApi();
        const { wrapper, router } = await mountSettings();

        await wrapper.find('.field__readout .btn').trigger('click'); // Edit
        await wrapper.find('input[name="slug"]').setValue('kopplr');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(router.currentRoute.value.fullPath).toBe('/projects/kopplr/settings');
        // The renamed project is already in the store, so no refetch on the new slug.
        expect(global.fetch.mock.calls.filter(([url]) => url === '/api/projects/kopplr')).toHaveLength(0);
        expect(wrapper.find('nav.tabs a[aria-current="page"]').text()).toBe('Settings');
    });

    it('shows the project read-only and never writes for a viewer who cannot update', async () => {
        global.fetch = mockApi(project({ can: { update: false } }));
        const { wrapper } = await mountSettings();

        expect(wrapper.find('form').exists()).toBe(false);
        expect(wrapper.text()).toContain('Kopplr Werkt');
        expect(writes()).toHaveLength(0);
    });

    it('switches to the Authorisation tab and loads the members', async () => {
        global.fetch = mockApi();
        const { wrapper } = await mountSettings();

        const tab = wrapper.findAll('[role="tab"]').find((b) => b.text() === 'Authorisation');
        await tab.trigger('click');
        await flushPromises();

        expect(global.fetch.mock.calls.some(([url]) => url === '/api/projects/kopplr-werkt/members')).toBe(true);
    });

    describe('Definition of Done tab', () => {
        async function openTab() {
            const { wrapper } = await mountSettings();
            await wrapper.findAll('[role="tab"]').find((b) => b.text() === 'Definition of Done').trigger('click');
            return wrapper;
        }

        it('edits, adds and removes items and saves the list', async () => {
            global.fetch = mockApi();
            const wrapper = await openTab();

            const inputs = () => wrapper.findAll('input[name="dod-item"]');
            expect(inputs().map((i) => i.element.value)).toEqual(['Tests pass']);

            await wrapper.findAll('button').find((b) => b.text() === 'Add item').trigger('click');
            await inputs()[1].setValue('Docs updated');
            await wrapper.findAll('button').find((b) => b.text() === 'Add item').trigger('click');
            await inputs()[2].setValue('Dropped');
            await wrapper.findAll('button').filter((b) => b.text() === 'Remove')[2].trigger('click');
            await wrapper.find('form').trigger('submit');
            await flushPromises();

            const [url, opts] = writes()[0];
            expect(url).toBe('/api/projects/kopplr-werkt/definition-of-done');
            expect(opts.method).toBe('PUT');
            expect(JSON.parse(opts.body)).toEqual({ items: ['Tests pass', 'Docs updated'] });
            expect(wrapper.find('.form__actions [role="status"]').text()).toBe('Saved.');
        });

        it('leaves out empty items', async () => {
            global.fetch = mockApi();
            const wrapper = await openTab();

            await wrapper.findAll('button').find((b) => b.text() === 'Add item').trigger('click');
            await wrapper.find('form').trigger('submit');
            await flushPromises();

            expect(JSON.parse(writes()[0][1].body)).toEqual({ items: ['Tests pass'] });
        });

        it('is read-only for a stakeholder', async () => {
            global.fetch = mockApi(project({ can: { update: false, edit_definition_of_done: false } }));
            const wrapper = await openTab();

            expect(wrapper.find('form').exists()).toBe(false);
            expect(wrapper.findAll('li').map((li) => li.text())).toContain('Tests pass');
        });
    });
});
