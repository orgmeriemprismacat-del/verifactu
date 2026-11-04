#!/usr/bin/env node
/**
 * Deterministically regenerate or verify the first-phase CSS bundle.
 * Node >=18; no npm dependencies. Run from any working directory:
 *   node web/tools/build-prisma-css.mjs
 *   node web/tools/build-prisma-css.mjs --write
 *
 * The --write mode only modifies the bundle in the current checkout.
 * Run the parity test and rotate the pinned cache URL on any source change.
 */
import assert from 'node:assert/strict';
import { readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '../public/css1619773569');
const read = name => readFileSync(join(root, name), 'utf8');
const prefix = '@import url(variables.min.css?ver=2.4);';
const header = '/* Generated from the exact main CSS files for first-phase loading QA: variables.min.css + estructura.min.css without its @import. Do not edit directly. */\n';
const variables = read('variables.min.css');
const structure = read('estructura.min.css');
assert.ok(structure.startsWith(prefix), 'Unexpected original CSS import');
for (const [name, css] of [['variables.min.css', variables], ['estructura.min.css', structure.slice(prefix.length)]]) {
  assert.doesNotMatch(css, /url\s*\(/i,
    name + ': asset URL detected; relative asset paths must be reviewed');
}
const bundle = header + variables + '\n' + structure.slice(prefix.length) + '\n';
assert.doesNotMatch(bundle, /@import\s+(?:url\s*\(|["'])/i);
const path = join(root, 'prisma-core-legacy.bundle.css');
if (process.argv.includes('--write')) {
  writeFileSync(path, bundle, 'utf8');
} else {
  assert.equal(read('prisma-core-legacy.bundle.css'), bundle,
    'Bundle stale: regenerate with --write and update cache version');
}
console.log('PASS: compiled CSS bundle reproducible from original main sources');
