import { describe, it, expect } from 'vitest';
import { listItems, slugify } from '../text.js';

describe('text', () => {
    it('slugifies a title', () => {
        expect(slugify('My First Story!')).toBe('my-first-story');
    });

    it('reads a markdown list into its items', () => {
        expect(listItems('- one\n- two\n  * three\n')).toEqual(['one', 'two', 'three']);
    });

    it('keeps lines that are not list items as items of their own', () => {
        expect(listItems('Intro line\n- one\n\n')).toEqual(['Intro line', 'one']);
        expect(listItems('')).toEqual([]);
        expect(listItems(null)).toEqual([]);
    });
});
