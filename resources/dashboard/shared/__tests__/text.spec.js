import { describe, it, expect } from 'vitest';
import { criteriaError, keptItems, slugify } from '../text.js';

describe('text', () => {
    it('slugifies a title', () => {
        expect(slugify('My First Story!')).toBe('my-first-story');
    });

    it('keeps the items worth saving, trimmed', () => {
        expect(keptItems(['  one ', '', '   ', 'two'])).toEqual(['one', 'two']);
        expect(keptItems([])).toEqual([]);
    });

    it('finds the first message on the criteria or one of their items', () => {
        expect(criteriaError({ title: ['No'], 'acceptance_criteria.1': ['Too long'] })).toBe('Too long');
        expect(criteriaError({ acceptance_criteria: ['Not a list'] })).toBe('Not a list');
        expect(criteriaError({ title: ['No'] })).toBeNull();
    });
});
