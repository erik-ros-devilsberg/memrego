import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import AuditLog from '../AuditLog.vue';

const ADA = { id: 1, name: 'Ada' };
const HUB = { id: 3, slug: 'hub', name: 'Hub' };
const at = '2026-11-23T10:00:00Z';
// Newest first, as the API sends them.
const EVENTS = [
    { id: 1, action: 'token.minted', actor: ADA, actor_kind: 'session', subject_type: 'personal_access_token', subject_id: 9, subject_name: null, project: HUB, details: { name: 'laptop' }, created_at: at },
    { id: 2, action: 'member.role_changed', actor: ADA, actor_kind: 'session', subject_type: 'user', subject_id: 5, subject_name: 'Bob', project: HUB, details: { from: 'developer', to: 'stakeholder' }, created_at: at },
    { id: 3, action: 'user.deleted', actor: null, actor_id: 4, actor_kind: 'session', subject_type: 'user', subject_id: 7, subject_name: null, project: null, details: { tokens_revoked: 2 }, created_at: at },
    { id: 4, action: 'license.entered', actor: null, actor_kind: 'console', subject_type: 'installation', subject_id: 1, subject_name: null, project: null, details: { expires_on: '2027-11-23' }, created_at: at },
    { id: 5, action: 'token.revoked', actor: ADA, actor_kind: 'token', token_id: 12, subject_type: 'personal_access_token', subject_id: 9, subject_name: null, project: HUB, details: { name: 'laptop' }, created_at: at },
].map((event, i) => ({ ...event, created_at: `2026-11-23T10:0${9 - i}:00Z` }));

function mockApi(rows, status = 200) {
    global.fetch = vi.fn(async () => ({ ok: status < 400, status, json: async () => ({ data: rows }) }));
}

async function mountPage() {
    const wrapper = mount(AuditLog, { global: { stubs: { AppHeader: true } } });
    await flushPromises();
    return wrapper;
}

const rows = (wrapper) => wrapper.findAll('[data-event]');

describe('AuditLog.vue', () => {
    beforeEach(() => setActivePinia(createPinia()));
    afterEach(() => vi.restoreAllMocks());

    it('says in words what happened, by whom, where', async () => {
        mockApi(EVENTS);
        const wrapper = await mountPage();
        const text = rows(wrapper).map((r) => r.text());

        expect(text[0]).toContain('Minted token "laptop"');
        expect(text[0]).toContain('Ada');
        expect(text[0]).toContain('Hub');
        expect(text[1]).toContain('Changed Bob from developer to stakeholder');
        expect(text[2]).toContain('Deleted user #7 (2 tokens revoked)');
        expect(text[2]).toContain('Deleted user');
        expect(text[3]).toContain('Licence entered, through 2027-11-23');
        expect(text[3]).toContain('Console');
        expect(text[4]).toContain('via token #12');
    });

    it('lists nothing when there is nothing yet', async () => {
        mockApi([]);
        const wrapper = await mountPage();

        expect(wrapper.find('li').exists()).toBe(false);
        expect(wrapper.find('.field__error').exists()).toBe(false);
    });

    it('says when it cannot load', async () => {
        mockApi([], 403);
        const wrapper = await mountPage();

        expect(wrapper.find('.field__error').exists()).toBe(true);
    });
});
