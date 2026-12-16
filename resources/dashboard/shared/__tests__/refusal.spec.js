import { describe, it, expect } from 'vitest';
import { ApiError } from '../api.js';
import { refusalText, refusedFields } from '../refusal.js';

const refused = new ApiError('x', 422, { errors: { name: ['Name is taken.', 'Too long.'], url: ['Not a URL.'] } });

describe('refusal.js', () => {
    it('gives the messages per field of a refused save', () => {
        expect(refusedFields(refused)).toEqual({ name: ['Name is taken.', 'Too long.'], url: ['Not a URL.'] });
        expect(refusalText(refused, 'Failed.')).toBe('Name is taken.');
    });

    it('gives the message of a refusal that names no field', () => {
        expect(refusalText(new ApiError('x', 422, { message: 'That code is wrong.' }), 'Failed.')).toBe('That code is wrong.');
    });

    it('gives nothing, or the fallback, for any other failure', () => {
        for (const error of [new ApiError('x', 500, { errors: { name: ['x'] } }), new ApiError('x', 422, null), new Error('offline')]) {
            expect(refusedFields(error)).toBeNull();
            expect(refusalText(error, 'Failed.')).toBe('Failed.');
        }
    });
});
