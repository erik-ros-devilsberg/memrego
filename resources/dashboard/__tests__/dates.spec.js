import { describe, it, expect } from 'vitest';
import { timeAgo, shortDate } from '../dates.js';

const now = new Date('2026-10-07T12:00:00Z');

describe('dates', () => {
    it.each([
        ['2026-10-07T09:00:00Z', 'today'],
        ['2026-10-06T09:00:00Z', '1 day ago'],
        ['2026-10-04T12:00:00Z', '3 days ago'],
        ['2026-09-23T12:00:00Z', '2 weeks ago'],
        ['2026-08-01T12:00:00Z', '2 months ago'],
    ])('says how long ago %s was', (iso, expected) => {
        expect(timeAgo(iso, now)).toBe(expected);
    });

    it('has nothing to say about a missing date', () => {
        expect(timeAgo(null, now)).toBe('');
        expect(shortDate(null)).toBe('');
    });

    it('formats a short day and month', () => {
        expect(shortDate('2026-09-24T10:00:00Z')).toMatch(/24.*Sep|Sep.*24/);
    });
});
