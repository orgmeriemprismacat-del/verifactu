#!/usr/bin/env node
/**
 * Main-based first phase: verify original CSS parity and isolate PHP changes.
 * Node >=18; no npm, MySQL, HTTP or hosting access required.
 *
 * node web/tests/css-core-main-parity.mjs
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createHash } from 'node:crypto';

const web = join(dirname(fileURLToPath(import.meta.url)), '..');
const css = (name) => readFileSync(join(web, 'public/css1619773569', name), 'utf8');
const standard = css('estructura.min.css');
const currentVariables = css('variables.min.css');
const legacy = css('bootstrap4-prisma-legacy.min.css');
const prisma = css('prisma-estructura.css');
const bundled = css('prisma-core-legacy.bundle.css');
const vendor = css('vendor/bootstrap-4.5.0.min.css');
const oldImport = '@import url(variables.min.css?ver=2.4);';
const header = '/* AUTO-GENERATED: Prisma legacy core bundle. No @import. DO NOT EDIT. Source: variables + legacy Bootstrap 4 fork + Prisma structure. QA-only until adopted. */\n';
assert.ok(standard.startsWith(oldImport), 'The main legacy stylesheet changed: review extraction first');
assert.equal(standard.slice(oldImport.length), legacy + prisma,
  'Extracted legacy CSS differs from original main');
for (const [name, source] of [
  ['variables.min.css', currentVariables],
  ['bootstrap4-prisma-legacy.min.css', legacy],
  ['prisma-estructura.css', prisma],
]) {
  assert.doesNotMatch(source, /url\s*\(/i,
    name + ': relative asset URLs must be reconciled before this concatenation is safe');
}

assert.equal(bundled, header + [currentVariables, legacy, prisma].join('\n') + '\n',
  'Compiled legacy CSS differs from versioned sources');
assert.doesNotMatch(bundled, /@import\s+(?:url\(|["'])/i, 'Bundle contains chained imports');
const blobSha = (value) => {
  const bytes = Buffer.from(value, 'utf8');
  return createHash('sha1').update(Buffer.from('blob ' + bytes.length + '\0')).update(bytes).digest('hex');
};
assert.equal(blobSha(bundled), 'cb0b6e725b7d66f0ae951b72ee7a4a13b45e90ee',
  'Bundle content changed without cache-key rotation');
assert.equal(blobSha(vendor), '7d2a868f578fb6f9d8febb6b2d3f3ff84a1b1086',
  'Pinned official Bootstrap 4.5.0 must stay pristine');

const parse = (s) => new Map([...s.matchAll(/(--[\w-]+)\s*:\s*([^;}]+)[;}]/g)].map(m => [m[1], m[2].trim()]));
const before = parse(currentVariables);
const legacyTokens = parse(readFileSync(
  join(web, 'tests/fixtures/css-variables-prisma-before-tokens.css'), 'utf8'
));
const expectedLegacyTokens = legacyTokens.size;
assert.equal(expectedLegacyTokens, 151, 'Original CSS token baseline must have 151 names');
assert.equal(before.size, expectedLegacyTokens + 19,
  'Unexpected number of Prisma semantic design tokens');
const resolve = (name, visited = new Set()) => {
  if (visited.has(name)) throw Error('CSS variable dependency cycle: ' + name);
  if (!before.has(name)) throw Error('Undefined token: ' + name);
  const next = new Set(visited); next.add(name);
  return before.get(name).replace(/var\((--[\w-]+)\)/g, (_, key) => resolve(key, next));
};
for (const [name] of before) resolve(name);
for (const [name, originalValue] of legacyTokens) {
  assert.equal(resolve(name), originalValue,
    name + ': semantic token value changed from the original CSS baseline');
}

const entrypoints = ['index.php','pagina_curs.php','pagina_pack.php','pagina_cursos.php','pagina_packs.php'];
for (const path of entrypoints) {
  const source = readFileSync(join(web, 'public', path), 'utf8');
  assert.equal(source.split('/css1619773569/prisma-core-legacy.bundle.css?ver=cb0b6e72').length - 1,
    1, path + ': wrong cache key or duplicate CSS core');
  assert.doesNotMatch(source, /\/css1619773569\/estructura\.min\.css/,
    path + ': main-only wrapper should no longer be linked by this entrypoint');
  assert.match(source, /headerCSS/, path + ': this QA phase intentionally preserves existing navbar behavior');
  assert.match(source, /footerCSS/, path + ': this QA phase intentionally preserves existing footer behavior');
}
const course = readFileSync(join(web, 'public/pagina_curs.php'), 'utf8');
assert.match(course, /prisma-course-lazy-video\.js\?ver=1/, 'Recent main mobile-video behavior lost');
assert.match(course, /mostrarCursPostLoad\.min\.js\?ver=web-course-lazy-20261103/,
  'Recent main post-load script lost');
console.log(JSON.stringify({
  status: 'PASS', checkedPages: entrypoints.length,
  originalLegacyCss: 'exact', bundleGitSha: blobSha(bundled),
  bootstrapOfficial: 'pristine', expectedLegacyTokens,
  qaStatus: 'static only; browser/FTP/CI gates pending'
}, null, 2));
