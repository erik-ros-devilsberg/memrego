import { describe, it, expect } from 'vitest';
import { STARTED_STATUSES, sprintStatusLabel } from '../sprintStatus.js';

describe('sprintStatus', () => {
    it('names each status by what its gate means', () => {
        expect(sprintStatusLabel('proposed')).toBe('proposed');
        expect(sprintStatusLabel('in_progress')).toBe('running');
        expect(sprintStatusLabel('review')).toBe('ready for review');
        expect(sprintStatusLabel('done')).toBe('done');
        expect(sprintStatusLabel('cancelled')).toBe('cancelled');
    });

    it('has no approved status: approving the plan starts the sprint', () => {
        expect(sprintStatusLabel('approved')).toBe('approved'); // no label of its own
        expect(STARTED_STATUSES).toEqual(['in_progress', 'review']);
    });
});
