#!/usr/bin/env node
/**
 * Offline audit of PrisMa CSS source assets, not their duplicated bundles.
 * Node >=18, no npm dependencies, no GitHub/hosting access needed.
 *
 * node web/tools/audit-prisma-css-incidents.mjs           # report legacy baseline
 * node web/tools/audit-prisma-css-incidents.mjs --release # BLOCK until clean
 *
 * A baseline report is NOT a release PASS. Existing malformed declarations,
 * undefined tokens and browser behavior must be corrected and visually tested.
 */
import { readFileSync, readdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const dir = join(dirname(fileURLToPath(import.meta.url)), '../public/css1619773569');
const load = name => readFileSync(join(dir, name), 'utf8');
const vars = load('variables.min.css');
const defined = new Set([...vars.matchAll(/(--[\w-]+)\s*:/g)].map(m => m[1]));

// Bundle, preview wrapper and vendor are excluded: legacy runtime does not
// load Bootstrap's --white variable, even though official v4.5 does.
const sources = readdirSync(dir).filter(name =>
  name.endsWith('.css') &&
  !name.includes('.bundle.') &&
  name !== 'estructura.min.css' &&
  name !== 'estructura-bootstrap45-preview.css'
).sort();

const missing = new Map();
for (const name of sources) {
  const source = load(name);
  for (const [, token] of source.matchAll(/var\(\s*(--[\w-]+)/g)) {
    if (!defined.has(token)) {
      if (!missing.has(token)) missing.set(token, []);
      if (!missing.get(token).includes(name)) missing.get(token).push(name);
    }
  }
}
const knownMissing = new Set([
  '--white', '--text-footer-modal', '--text-footer-frase',
  '--bg-alert-erroni', '--border-color-nou',
  '--regal-estil-1-nomcurss', '--regal-estil-2-nomcurss',
  '--regal-estil-3-nomcurss'
]);
const unexpected = [...missing].filter(([token]) => !knownMissing.has(token));

// These exact malformed snippets already occur in the original monolith in
// main and were copied to the stable fork and the experimental overrides.
const malformed = [];
for (const name of ['bootstrap4-prisma-legacy.min.css', 'prisma-bootstrap-4.5-overrides.css']) {
  const css = load(name);
  for (const [key, pattern] of [
    ['invalid-property', /height\.:auto/g],
    ['invalid-color-value', /var\(--bg-white\)3cd/g]
  ]) {
    const count = [...css.matchAll(pattern)].length;
    if (count) malformed.push({ source: name, type: key, occurrences: count });
  }
}
const result = {
  releaseReady: missing.size === 0 && malformed.length === 0,
  sourcesScanned: sources.length,
  missingTokens: Object.fromEntries(missing),
  unexpectedMissingTokens: unexpected.map(([name]) => name),
  malformedLegacyAndPreview: malformed,
  note: 'Static CSS audit only. Browser computed styles, tablets and GitHub Actions remain independent gates.'
};
console.log(JSON.stringify(result, null, 2));

if (unexpected.length) {
  throw new Error('New undeclared CSS variables found outside reviewed legacy baseline');
}
if (process.argv.includes('--release') && !result.releaseReady) {
  throw new Error('CSS release blocked: unresolved original or candidate CSS incidents');
}
