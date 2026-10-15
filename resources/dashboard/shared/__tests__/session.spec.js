import { describe, it, expect, vi } from 'vitest';
import { nextTick } from 'vue';
import { sessionRef } from '../session.js';

describe('sessionRef', () => {
    it('starts on the fallback and remembers a change for the session', async () => {
        const tab = sessionRef('tab', 'backlog');
        expect(tab.value).toBe('backlog');

        tab.value = 'details';
        await nextTick();

        expect(sessionRef('tab', 'backlog').value).toBe('details');
    });

    it('keeps working in memory when storage is not available', async () => {
        vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new Error('blocked'); });
        vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => { throw new Error('blocked'); });

        const tab = sessionRef('tab', 'backlog');
        tab.value = 'details';
        await nextTick();

        expect(tab.value).toBe('details');
        vi.restoreAllMocks();
    });
});
