import { describe, it, expect } from 'vitest';
import { timeAgo, shortDate, dateRange, daysLeft, timebox } from '../dates.js';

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

    describe('timebox', () => {
        const at = (day) => new Date(`${day}T15:00:00`);

        it('counts the day of the sprint and the days left, both ends included', () => {
            expect(timebox('2026-10-05', '2026-10-09', at('2026-10-07'))).toEqual({
                day: 3, total: 5, left: 2, before: 0, over: 0, percent: 60,
            });
        });

        it('is the last day on the end date', () => {
            expect(timebox('2026-10-05', '2026-10-09', at('2026-10-09'))).toMatchObject({ day: 5, left: 0, over: 0, percent: 100 });
        });

        it('says how many days until a sprint starts', () => {
            expect(timebox('2026-10-05', '2026-10-09', at('2026-10-02'))).toMatchObject({ day: 0, before: 3, percent: 0 });
        });

        it('says how many days a sprint is past its end', () => {
            expect(timebox('2026-10-05', '2026-10-09', at('2026-10-12'))).toMatchObject({ day: 5, left: 0, over: 3, percent: 100 });
        });

        it('is null without both dates', () => {
            expect(timebox(null, '2026-10-09')).toBeNull();
            expect(timebox('2026-10-05', null)).toBeNull();
        });
    });
});
