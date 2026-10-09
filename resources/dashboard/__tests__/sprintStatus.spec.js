import { describe, it, expect } from 'vitest';
import { SPRINT_STEPS, sprintStatusLabel, sprintStep } from '../sprintStatus.js';

describe('sprintStatus', () => {
    it('names each status by what its gate means', () => {
        expect(sprintStatusLabel('proposed')).toBe('proposed');
        expect(sprintStatusLabel('approved')).toBe('plan approved');
        expect(sprintStatusLabel('in_progress')).toBe('running');
        expect(sprintStatusLabel('review')).toBe('ready for review');
        expect(sprintStatusLabel('done')).toBe('done');
        expect(sprintStatusLabel('cancelled')).toBe('cancelled');
    });

    it('lays the lifecycle out as five steps', () => {
        expect(SPRINT_STEPS.map((s) => s.label)).toEqual(['Proposed', 'Plan approved', 'Running', 'Ready for review', 'Done']);
    });

    it('places a status on its step, and a cancelled sprint on none', () => {
        expect(sprintStep('proposed')).toBe(0);
        expect(sprintStep('in_progress')).toBe(2);
        expect(sprintStep('done')).toBe(4);
        expect(sprintStep('cancelled')).toBe(-1);
    });
});
