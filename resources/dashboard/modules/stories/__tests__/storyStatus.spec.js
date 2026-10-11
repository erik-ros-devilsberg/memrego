import { describe, it, expect } from 'vitest';
import { isReady, storyProgress } from '../storyStatus.js';

describe('storyStatus', () => {
    const story = { slug: 'a', status: 'in_sprint' };
    const wp = (status, slug = 'a') => ({ status, story: { slug } });

    it('calls a story in the sprint ready when all its work packages are done', () => {
        expect(isReady(story, [wp('done'), wp('done'), wp('open', 'b')])).toBe(true);
        expect(isReady(story, [wp('done'), wp('in_progress')])).toBe(false);
    });

    it('never calls a story ready that is not in the sprint any more', () => {
        expect(isReady({ ...story, status: 'done' }, [wp('done')])).toBe(false);
        expect(isReady({ ...story, status: 'backlog' }, [wp('done')])).toBe(false);
    });
});

describe('storyProgress', () => {
    const wp = (status, slug = 'a') => ({ status, story: { slug } });

    it('says how far a story in a sprint is, never "In sprint"', () => {
        const story = { slug: 'a', status: 'in_sprint' };
        expect(storyProgress(story, [])).toBe('No work packages');
        expect(storyProgress(story, [wp('done'), wp('open'), wp('done', 'b')])).toBe('1 of 2 done');
        expect(storyProgress(story, [wp('done'), wp('done')])).toBe('Ready');
        expect(storyProgress({ slug: 'a', status: 'done' }, [wp('done')])).toBe('Done');
    });
});
