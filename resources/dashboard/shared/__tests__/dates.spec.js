import { describe, it, expect } from 'vitest';
import { timeAgo, shortDate, dayDate, dateRange, daysLeft, today } from '../dates.js';

const now = new Date('2026-10-07T12:00:00Z');

describe('dates', () => {
    it('gives today as a local Y-m-d date, padded', () => {
        expect(today(new Date(2027, 0, 5, 23, 59))).toBe('2027-01-05');
    });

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

    it('formats a sprint date range from plain dates', () => {
        expect(dateRange('2026-09-28', '2026-10-02')).toMatch(/28.*Sep.*–.*2.*Oct|Sep.*28.*–.*Oct.*2/);
        expect(dateRange(null, '2026-10-02')).toBe('');
    });

    it.each([
        ['2026-10-09', '2 days left'],
        ['2026-10-08', '1 day left'],
        ['2026-10-07', 'last day'],
        ['2026-10-05', '2 days over'],
        [null, ''],
    ])('says how many days are left until %s', (end, expected) => {
        expect(daysLeft(end, new Date('2026-10-07T15:00:00'))).toBe(expected);
    });

    it('reads a plain date with its year, on the day it names', () => {
        expect(dayDate('2027-01-15')).toMatch(/15.*Jan.*2027|Jan.*15.*2027/);
        expect(dayDate(null)).toBe('');
    });
});
