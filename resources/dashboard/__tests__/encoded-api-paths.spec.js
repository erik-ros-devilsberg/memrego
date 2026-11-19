import { describe, it, expect } from 'vitest';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';

// Every API path is built with `apiPath` (or `under`, for a path below one it
// built), so each slug or id in it is encoded and can never change the route
// (a story slug of `../../users/7` must not reach /api/users/7).
const ROOT = join(import.meta.dirname, '..');

function files(dir) {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) return name === '__tests__' ? [] : files(path);
        return /\.(js|vue)$/.test(name) ? [path] : [];
    });
}

const relative = (path) => path.slice(ROOT.length + 1);

describe('API paths are encoded', () => {
    it('no source builds an /api path from an untagged template literal', () => {
        const offenders = files(ROOT)
            .filter((path) => /(?<!apiPath|\))`\/api\/[^`]*\$\{/.test(readFileSync(path, 'utf8')))
            .map(relative);
        expect(offenders).toEqual([]);
    });

    it('no api call takes an untagged template literal', () => {
        const offenders = files(ROOT)
            .filter((path) => /\bapi(Get|Post|Put|Patch|Delete|Send)\(\s*(['"A-Z]*,\s*)?`/.test(readFileSync(path, 'utf8')))
            .map(relative);
        expect(offenders).toEqual([]);
    });
});
