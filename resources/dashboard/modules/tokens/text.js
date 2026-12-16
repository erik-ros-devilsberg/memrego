// The words the account page and a project's Agent tokens tab share.
import { ApiError } from '../../shared/api.js';

export const removeMessage = (token, project = 'this project') => `Remove “${token.name}” from ${project}? An agent using it can no longer reach ${project}. If it is on other projects, it keeps working there.`;

export const revokeMessage = (token) => `Revoke “${token.name}” on every project? Any agent using it stops working immediately. This cannot be undone.`;

// The first field error of a refused write, or a plain sentence.
export function saveError(e) {
    const errors = e instanceof ApiError ? e.body?.errors : null;
    return (errors && Object.values(errors)[0]?.[0]) ?? 'Could not save.';
}
