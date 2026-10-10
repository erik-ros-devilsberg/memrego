import { describe, it, expect, afterEach, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import ProjectRoadmaps from '../ProjectRoadmaps.vue';

describe('ProjectRoadmaps.vue', () => {
    afterEach(() => vi.restoreAllMocks());

    it('is a placeholder that makes no API call', async () => {
        global.fetch = vi.fn();
        mount(ProjectRoadmaps, { props: { slug: 'kopplr-werkt' } });
        await flushPromises();

        expect(global.fetch).not.toHaveBeenCalled();
    });
});
