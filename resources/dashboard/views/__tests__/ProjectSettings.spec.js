import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import { routes } from '../../router.js';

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
        can: { update: true },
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

    it('saves the project in place and confirms it, staying on settings', async () => {
        global.fetch = mockApi();
        const { wrapper, router } = await mountSettings();

        await wrapper.find('input[name="name"]').setValue('Renamed');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(writes()).toHaveLength(1);
        expect(router.currentRoute.value.fullPath).toBe('/projects/kopplr-werkt/settings');
        expect(wrapper.text()).toContain('Saved.');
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
});
