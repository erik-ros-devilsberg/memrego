import { describe, it, expect } from 'vitest';
import { SPRINT_STATUSES, SPRINT_STEPS, STARTED_STATUSES, sprintStatusLabel, sprintStep } from '../sprintStatus.js';

describe('sprintStatus', () => {
    it('names each status by what its gate means', () => {
        expect(sprintStatusLabel('proposed')).toBe('proposed');
        expect(sprintStatusLabel('in_progress')).toBe('running');
        expect(sprintStatusLabel('review')).toBe('ready for review');
        expect(sprintStatusLabel('done')).toBe('done');
        expect(sprintStatusLabel('cancelled')).toBe('cancelled');
    });

    it('has no approved status: approving the plan starts the sprint', () => {
        expect(SPRINT_STATUSES).toEqual(['proposed', 'in_progress', 'review', 'done', 'cancelled']);
        expect(STARTED_STATUSES).toEqual(['in_progress', 'review']);
    });

    it('lays the lifecycle out as four steps', () => {
        expect(SPRINT_STEPS.map((s) => s.label)).toEqual(['Proposed', 'Running', 'Ready for review', 'Done']);
    });

    it('places a status on its step, and a cancelled sprint on none', () => {
        expect(sprintStep('proposed')).toBe(0);
        expect(sprintStep('in_progress')).toBe(1);
        expect(sprintStep('done')).toBe(3);
        expect(sprintStep('cancelled')).toBe(-1);
    });
});
