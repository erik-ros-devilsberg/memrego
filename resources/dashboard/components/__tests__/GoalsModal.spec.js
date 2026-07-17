import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import GoalsModal from '../GoalsModal.vue';

function project(overrides = {}) {
    return {
        slug: 'kopplr-werkt',
        goals: 'Long-term direction.',
        priorities: 'What matters now.',
        can: { update: true },
        ...overrides,
    };
}

const mountOpts = (props = {}) => ({
    props: { project: project(), ...props },
});

describe('GoalsModal.vue', () => {
    // A primed XSRF cookie so writes skip the /sanctum/csrf-cookie round-trip.
    beforeEach(() => { document.cookie = 'XSRF-TOKEN=test-token'; });
    afterEach(() => vi.restoreAllMocks());

    it('saves edited goals and priorities and emits the updated project', async () => {
        let sent = null;
        global.fetch = vi.fn(async (url, opts = {}) => {
            if ((opts.method ?? 'GET') === 'PATCH') {
                sent = JSON.parse(opts.body);
                return {
                    ok: true,
                    status: 200,
                    json: async () => ({ data: { ...project(), ...sent } }),
                };
            }
            throw new Error(`unexpected ${opts.method} ${url}`);
        });

        const wrapper = mount(GoalsModal, mountOpts());

        await wrapper.find('textarea[name="goals"]').setValue('New goals');
        await wrapper.find('textarea[name="priorities"]').setValue('New priorities');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        // Wrote to the project update endpoint with both fields.
        expect(global.fetch).toHaveBeenCalledWith(
            '/api/projects/kopplr-werkt',
            expect.objectContaining({ method: 'PATCH' }),
        );
        expect(sent).toEqual({ goals: 'New goals', priorities: 'New priorities' });

        // Emits the saved project and closes.
        expect(wrapper.emitted('saved')[0][0]).toMatchObject({ goals: 'New goals' });
        expect(wrapper.emitted('close')).toBeTruthy();
    });

    it('renders read-only for a viewer who cannot update and never writes', async () => {
        global.fetch = vi.fn();

        const wrapper = mount(GoalsModal, mountOpts({
            project: project({ can: { update: false } }),
        }));

        // No editable inputs, and the prose is shown.
        expect(wrapper.find('textarea').exists()).toBe(false);
        expect(wrapper.text()).toContain('Long-term direction.');
        expect(wrapper.text()).toContain('What matters now.');

        // Nothing to submit — no write attempted.
        expect(wrapper.find('form').exists()).toBe(false);
        expect(global.fetch).not.toHaveBeenCalled();
    });
});
