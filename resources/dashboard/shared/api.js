// Thin fetch wrapper for the dashboard SPA. Auth is Sanctum SPA (cookie/session)
// mode — the SPA and API are sibling subdomains, so requests use
// `credentials: 'include'` to carry the session cookie. Always asks for JSON;
// throws on non-2xx so callers can render an error state.
//
// Writes (POST/PUT/PATCH/DELETE) are CSRF-protected the Laravel way: prime the
// `XSRF-TOKEN` cookie via `/sanctum/csrf-cookie`, then echo it back as the
// `X-XSRF-TOKEN` header. We read the cookie with a tiny inline helper rather
// than pulling in a cookie library.

export class ApiError extends Error {
    constructor(message, status, body) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.body = body;
    }
}

// Read a single cookie value, URL-decoded. Laravel URL-encodes the XSRF-TOKEN
// value, so callers get the raw token back ready to use as a header.
function readCookie(name) {
    const escaped = name.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1');
    const match = document.cookie.match(new RegExp(`(?:^|; )${escaped}=([^;]*)`));
    return match ? decodeURIComponent(match[1]) : null;
}

// Ensure the XSRF-TOKEN cookie exists before a write. If it is already present
// (set by a prior request) we skip the round-trip; otherwise we prime it.
async function ensureCsrfCookie() {
    if (readCookie('XSRF-TOKEN')) {
        return;
    }
    await fetch('/sanctum/csrf-cookie', { credentials: 'include' });
}

// A 401 (no session) or 419 (stale CSRF token, so the session is gone) means
// the user is signed out. The auth module registers what happens then (forget
// the user, go to sign in); the error is still thrown to the caller.
let authLost = null;

export function onAuthLost(handler) {
    authLost = handler;
}

// The live socket's id (live.js registers it), sent on every write as
// `X-Socket-ID` so the server does not push the change back to this tab.
let socketId = () => null;

export function setSocketIdProvider(provider) {
    socketId = provider;
}

async function parseError(response, path) {
    if ((response.status === 401 || response.status === 419) && authLost) {
        authLost();
    }
    let body = null;
    try {
        body = await response.json();
    } catch {
        // non-JSON error body — leave as null
    }
    return new ApiError(`Request to ${path} failed`, response.status, body);
}

// Build an API path as a tagged template: every interpolated value (a slug, an
// id) is one encoded path segment, so it can never change the route. A dot
// segment is refused: a URL resolves `..` away even when encoded.
//   apiPath`/api/projects/${slug}/stories/${storySlug}`
function segment(value) {
    const text = String(value);
    if (text === '.' || text === '..') {
        throw new Error(`Refusing the path segment "${text}"`);
    }
    return encodeURIComponent(text);
}

export function apiPath(strings, ...values) {
    return strings.reduce((path, part, i) => path + part + (i < values.length ? segment(values[i]) : ''), '');
}

// A path below one apiPath already built: under(base)`/${id}/messages`.
export const under = (base) => (strings, ...values) => base + apiPath(strings, ...values);

export async function apiGet(path) {
    const response = await fetch(path, {
        method: 'GET',
        credentials: 'include',
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        throw await parseError(response, path);
    }

    return response.json();
}

// Perform a state-changing request. Primes CSRF, attaches the token header, and
// sends `body` as JSON when provided (FormData goes as it is, an upload, and the
// browser sets its content type). Returns the parsed JSON body, or null for an
// empty (204) response.
export async function apiSend(method, path, body = null) {
    await ensureCsrfCookie();

    const headers = { Accept: 'application/json' };
    const token = readCookie('XSRF-TOKEN');
    if (token) {
        headers['X-XSRF-TOKEN'] = token;
    }
    const socket = socketId();
    if (socket) {
        headers['X-Socket-ID'] = socket;
    }
    const form = body instanceof FormData;
    if (body !== null && !form) {
        headers['Content-Type'] = 'application/json';
    }

    const response = await fetch(path, {
        method,
        credentials: 'include',
        headers,
        body: body === null ? undefined : (form ? body : JSON.stringify(body)),
    });

    if (!response.ok) {
        throw await parseError(response, path);
    }

    return response.status === 204 ? null : response.json();
}

export const apiPost = (path, body) => apiSend('POST', path, body);
export const apiPut = (path, body) => apiSend('PUT', path, body);
export const apiPatch = (path, body) => apiSend('PATCH', path, body);
export const apiDelete = (path, body = null) => apiSend('DELETE', path, body);
