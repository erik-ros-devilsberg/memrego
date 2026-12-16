import { ApiError } from './api.js';

const refused = (error) => error instanceof ApiError && error.status === 422;

// What the server said when it refused a save (422): the messages per field,
// `{ field: [message, ...] }`, or null when the save failed for another reason.
export function refusedFields(error) {
    return (refused(error) && error.body?.errors) || null;
}

// The first refusal in words, or `fallback` when the save failed for another reason.
export function refusalText(error, fallback) {
    const first = Object.values(refusedFields(error) ?? {}).flat()[0];
    return first || (refused(error) && error.body?.message) || fallback;
}
