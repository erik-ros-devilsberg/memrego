import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import { apiGet, apiSend, apiPost, apiPatch, apiDelete, apiPath, under, ApiError, onAuthLost, setSocketIdProvider } from '../api.js';

// Clear all cookies between tests so CSRF priming logic is exercised deterministically.
function clearCookies() {
    document.cookie.split(';').forEach((c) => {
        const name = c.split('=')[0].trim();
        if (name) document.cookie = `${name}=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/`;
    });
}

function jsonResponse(payload, { ok = true, status = 200 } = {}) {
    return {
        ok,
        status,
        json: () => Promise.resolve(payload),
    };
}

describe('api.js write layer', () => {
    beforeEach(() => clearCookies());
    afterEach(() => {
        vi.restoreAllMocks();
        clearCookies();
    });

    it('primes the CSRF cookie when XSRF-TOKEN is absent, then sends the write', async () => {
        const fetchMock = vi.fn(async (url) => {
            // Simulate Laravel setting the cookie on the priming call.
            if (url === '/sanctum/csrf-cookie') {
                document.cookie = 'XSRF-TOKEN=primed-token';
                return jsonResponse(null, { status: 204 });
            }
            return jsonResponse({ data: { id: 1 } }, { status: 201 });
        });
        global.fetch = fetchMock;

        await apiPost('/api/projects/p/stories', { title: 'X' });

        // First call primes, second call is the actual write.
        expect(fetchMock.mock.calls[0][0]).toBe('/sanctum/csrf-cookie');
        const [writeUrl, writeOpts] = fetchMock.mock.calls[1];
        expect(writeUrl).toBe('/api/projects/p/stories');
        expect(writeOpts.method).toBe('POST');
        expect(writeOpts.credentials).toBe('include');
        expect(writeOpts.headers['X-XSRF-TOKEN']).toBe('primed-token');
        expect(JSON.parse(writeOpts.body)).toEqual({ title: 'X' });
    });

    it('skips priming when an XSRF-TOKEN cookie already exists and URL-decodes it', async () => {
        document.cookie = `XSRF-TOKEN=${encodeURIComponent('tok/with+special=chars')}`;
        const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ data: {} }));
        global.fetch = fetchMock;

        await apiPatch('/api/projects/p/stories/s', { status: 'shaping' });

        expect(fetchMock).toHaveBeenCalledTimes(1); // no priming call
        const [, opts] = fetchMock.mock.calls[0];
        expect(opts.method).toBe('PATCH');
        expect(opts.headers['X-XSRF-TOKEN']).toBe('tok/with+special=chars');
    });

    it('throws ApiError carrying the parsed body on a 422', async () => {
        document.cookie = 'XSRF-TOKEN=t';
        global.fetch = vi.fn().mockResolvedValue(
            jsonResponse({ message: 'invalid', errors: { slug: ['taken'] } }, { ok: false, status: 422 }),
        );

        const err = await apiSend('POST', '/api/projects/p/stories', { slug: 'dup' }).catch((e) => e);

        expect(err).toBeInstanceOf(ApiError);
        expect(err.status).toBe(422);
        expect(err.body.errors.slug).toEqual(['taken']);
    });

    it('apiDelete sends DELETE with the CSRF header and no body', async () => {
        document.cookie = 'XSRF-TOKEN=t';
        const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ data: {} }));
        global.fetch = fetchMock;

        await apiDelete('/api/projects/p/stories/s');

        const [, opts] = fetchMock.mock.calls[0];
        expect(opts.method).toBe('DELETE');
        expect(opts.headers['X-XSRF-TOKEN']).toBe('t');
        expect(opts.body).toBeUndefined();
    });

    it('sends FormData as it is, leaving the content type to the browser', async () => {
        document.cookie = 'XSRF-TOKEN=t';
        const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ data: {} }));
        global.fetch = fetchMock;
        const form = new FormData();
        form.append('image', new Blob(['x'], { type: 'image/png' }), 'shot.png');

        await apiPost('/api/projects/p/submissions/1/images', form);

        const [, opts] = fetchMock.mock.calls[0];
        expect(opts.body).toBe(form);
        expect(opts.headers['Content-Type']).toBeUndefined();
        expect(opts.headers['X-XSRF-TOKEN']).toBe('t');
    });
});

describe('api.js lost session', () => {
    beforeEach(() => clearCookies());
    afterEach(() => {
        vi.restoreAllMocks();
        onAuthLost(null);
        clearCookies();
    });

    it('tells the handler on a 401 or 419, and still throws', async () => {
        const lost = vi.fn();
        onAuthLost(lost);
        document.cookie = 'XSRF-TOKEN=t';

        global.fetch = vi.fn(async () => jsonResponse({}, { ok: false, status: 401 }));
        await expect(apiGet('/api/projects')).rejects.toBeInstanceOf(ApiError);
        global.fetch = vi.fn(async () => jsonResponse({}, { ok: false, status: 419 }));
        await expect(apiPost('/api/projects', {})).rejects.toBeInstanceOf(ApiError);

        expect(lost).toHaveBeenCalledTimes(2);
    });

    it('leaves other errors alone', async () => {
        const lost = vi.fn();
        onAuthLost(lost);
        global.fetch = vi.fn(async () => jsonResponse({}, { ok: false, status: 403 }));

        await expect(apiGet('/api/projects')).rejects.toBeInstanceOf(ApiError);
        expect(lost).not.toHaveBeenCalled();
    });
});

describe('api.js live socket', () => {
    beforeEach(() => {
        document.cookie = 'XSRF-TOKEN=tok';
    });
    afterEach(() => {
        vi.restoreAllMocks();
        setSocketIdProvider(() => null);
        clearCookies();
    });

    it('sends the live socket id on a write, so this tab does not hear its own change', async () => {
        setSocketIdProvider(() => '123.456');
        const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ data: {} }));
        global.fetch = fetchMock;

        await apiPost('/api/projects/p/submissions', { title: 'x' });

        expect(fetchMock.mock.calls[0][1].headers['X-Socket-ID']).toBe('123.456');
    });

    it('sends no socket id while not connected', async () => {
        setSocketIdProvider(() => null);
        const fetchMock = vi.fn().mockResolvedValue(jsonResponse({ data: {} }));
        global.fetch = fetchMock;

        await apiPost('/api/projects/p/submissions', { title: 'x' });

        expect(fetchMock.mock.calls[0][1].headers).not.toHaveProperty('X-Socket-ID');
    });
});

describe('apiPath', () => {
    it('encodes every interpolated segment and leaves the literal parts alone', () => {
        const slug = '../../../users/7?';
        expect(apiPath`/api/projects/${'alpha'}/stories/${slug}`).toBe('/api/projects/alpha/stories/..%2F..%2F..%2Fusers%2F7%3F');
        expect(apiPath`/api/projects/${'a b'}/tokens/${12}`).toBe('/api/projects/a%20b/tokens/12');
    });

    it('refuses a dot segment, which a URL would resolve away', () => {
        expect(() => apiPath`/api/projects/${'alpha'}/stories/${'..'}`).toThrow();
        expect(() => apiPath`/api/projects/${'.'}/stories`).toThrow();
    });

    it('extends a path it built with under()', () => {
        const base = apiPath`/api/projects/${'alpha'}/stories`;
        expect(under(base)`/${'x/y'}/accept`).toBe('/api/projects/alpha/stories/x%2Fy/accept');
    });
});
