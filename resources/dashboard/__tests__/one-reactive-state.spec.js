import { describe, it, expect } from 'vitest';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';

// The shape every module follows (docs/system.md, "The requests store"): a
// store is a Pinia options store (`state`/`getters`/`actions`), and a
// component keeps its own state in one reactive `state` object and reads the
// stores through computed; `ref()` has no place in it. Story 61 brought the
// last modules onto it; these guards keep them there.
const ROOT = join(import.meta.dirname, '..');
const MODULES = ['modules/requests', 'modules/stories', 'modules/sprints', 'modules/settings', 'modules/projects', 'modules/live', 'modules/auth', 'shared'];

function files(dir, extension) {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) return name === '__tests__' ? [] : files(path, extension);
        return name.endsWith(extension) ? [path] : [];
    });
}

const relative = (path) => path.slice(ROOT.length + 1);

describe('components keep their state in one reactive object', () => {
    MODULES.forEach((module) => {
        it(`${module} imports no ref from vue`, () => {
            const offenders = files(join(ROOT, module), '.vue')
                .filter((path) => /import\s*{[^}]*\bref\b[^}]*}\s*from\s*'vue'/.test(readFileSync(path, 'utf8')))
                .map(relative);
            expect(offenders).toEqual([]);
        });
    });
});

describe('stores are options stores', () => {
    it('every store under modules defines state, getters and actions, never a setup function', () => {
        const offenders = files(join(ROOT, 'modules'), '.js')
            .filter((path) => path.includes('/stores/'))
            .filter((path) => /defineStore\(\s*'[^']+'\s*,\s*\(\)\s*=>/.test(readFileSync(path, 'utf8')))
            .map(relative);
        expect(offenders).toEqual([]);
    });
});
