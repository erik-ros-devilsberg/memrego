import { describe, it, expect } from 'vitest';
import { pageOf } from '../paging.js';

const rows = (n) => Array.from({ length: n }, (_, i) => i + 1);

describe('pageOf', () => {
    it('gives the rows of a page and where it stands', () => {
        expect(pageOf(rows(23), 2)).toEqual({ rows: rows(20).slice(10), page: 2, lastPage: 3, range: '11–20 of 23' });
        expect(pageOf(rows(23), 3)).toMatchObject({ rows: [21, 22, 23], range: '21–23 of 23' });
    });

    it('falls back to a page that exists', () => {
        expect(pageOf(rows(12), 9).page).toBe(2);
        expect(pageOf(rows(12), 0).page).toBe(1);
        expect(pageOf(rows(12), undefined).page).toBe(1);
        expect(pageOf(rows(12), 'x').page).toBe(1);
    });

    it('says nothing about an empty list', () => {
        expect(pageOf([], 1)).toEqual({ rows: [], page: 1, lastPage: 1, range: '' });
    });
});
