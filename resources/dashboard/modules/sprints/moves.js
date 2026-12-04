import { ApiError } from '../../shared/api.js';

// A story is in one sprint at most. The API refuses to take one out of the
// proposed sprint it is in until the write confirms the move (`move: true`):
// a 422 on `move` whose message names that sprint. This returns the message,
// for the page to warn with before it resends; null for any other failure.
export function moveRefusal(e) {
    return (e instanceof ApiError && e.status === 422 && e.body?.errors?.move?.[0]) || null;
}
