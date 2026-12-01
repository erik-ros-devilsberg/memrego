import { describe, it, expect } from 'vitest';
import { criteriaError, keptItems, slugify, writtenBy } from '../text.js';

describe('text', () => {
    it('names who wrote something: the person, or the agent with its person', () => {
        expect(writtenBy({ author: { id: 1, name: 'Ada' }, agent: null })).toBe('Ada');
        expect(writtenBy({ author: { id: 1, name: 'Ada' }, agent: 'Builder' })).toBe('Builder for Ada');
        expect(writtenBy({ author: null, agent: null })).toBe('Deleted user');
        expect(writtenBy({ author: null, agent: 'Builder' })).toBe('Builder for Deleted user');
        expect(writtenBy({ author: null }, 'A former member')).toBe('A former member');
    });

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
