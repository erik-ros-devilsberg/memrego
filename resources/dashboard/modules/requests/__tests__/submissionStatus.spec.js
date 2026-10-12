import { describe, it, expect } from 'vitest';
import { requestPill } from '../submissionStatus.js';

describe('requestPill', () => {
    it('says one short thing: the status, never the status and the type run together', () => {
        expect(requestPill({ status: 'promoted', type: 'feature' })).toBe('Promoted');
        expect(requestPill({ status: 'new', type: 'bug' })).toBe('New');
    });
});
