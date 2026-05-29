// Thin fetch wrapper for the dashboard SPA. Same-origin so the Sanctum
// session cookie rides along; always asks for JSON; throws on non-2xx so
// callers can render an error state. Reused by every dashboard view.

export class ApiError extends Error {
    constructor(message, status, body) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.body = body;
    }
}

export async function apiGet(path) {
    const response = await fetch(path, {
        method: 'GET',
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        let body = null;
        try {
            body = await response.json();
        } catch {
            // non-JSON error body — leave as null
        }
        throw new ApiError(`Request to ${path} failed`, response.status, body);
    }

    return response.json();
}
