// @vitest-environment node
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const root = fileURLToPath(new URL('../../../../', import.meta.url));
const scanned = ['apps/web/src', 'packages/ui/src', 'packages/api-client/src', 'packages/motion/src'];

function files(dir: string): string[] {
    return readdirSync(dir).flatMap((name) => {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) return name === '__tests__' || name === 'node_modules' ? [] : files(path);
        return /\.(vue|ts|tsx)$/.test(name) && !/\.(test|spec)\.ts$/.test(name) ? [path] : [];
    });
}

const sinks: { name: string; pattern: RegExp }[] = [
    { name: 'v-html', pattern: /\bv-html\b/ },
    { name: 'innerHTML or outerHTML', pattern: /\.(inner|outer)HTML\b/ },
    { name: 'insertAdjacentHTML', pattern: /\binsertAdjacentHTML\b/ },
    { name: 'document.write', pattern: /\bdocument\.write(ln)?\s*\(/ },
    { name: 'eval', pattern: /(?<![\w.])eval\s*\(/ },
    { name: 'new Function', pattern: /\bnew\s+Function\s*\(/ },
    { name: 'string timer', pattern: /\bset(Timeout|Interval)\s*\(\s*['"`]/ },
    { name: 'javascript: URL', pattern: /['"`]\s*javascript:/i },
    { name: 'createContextualFragment', pattern: /\bcreateContextualFragment\b/ },
    { name: 'srcdoc', pattern: /\bsrcdoc\b/ },
];

describe('no HTML injection sinks', () => {
    const sources = scanned.flatMap((dir) => files(join(root, dir)));
    const found = sources.flatMap((path) => {
        const source = readFileSync(path, 'utf8');
        return sinks.filter(({ pattern }) => pattern.test(source)).map(({ name }) => `${relative(root, path)}: ${name}`);
    });

    it('renders user text only through escaped bindings', () => {
        expect(sources.length).toBeGreaterThan(100);
        expect(found).toEqual([]);
    });
});
