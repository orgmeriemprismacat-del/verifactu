#!/usr/bin/env node
/**
 * Standalone CSS core parity regression for PR #1549.
 * Requires Node >=18; no npm, database, GitHub Actions or network access.
 * Run: node web/tests/css-core-main-parity.mjs
 *
 * The exact main snapshot used to produce this first-phase candidate is pinned
 * by Git blob SHA. Changing a baseline file requires a fresh review and cache
 * version, never a silent rebuild.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createHash } from 'node:crypto';

const web = join(dirname(fileURLToPath(import.meta.url)), '..');
const css = name => readFileSync(join(web, 'public/css1619773569', name), 'utf8');
const blobSha = value => {
  const bytes = Buffer.from(value, 'utf8');
  return createHash('sha1')
    .update(Buffer.from('blob ' + bytes.length + '\0'))
    .update(bytes)
    .digest('hex');
};

const oldImport = '@import url(variables.min.css?ver=2.4);';
const header = '/* Generated from the exact main CSS files for first-phase loading QA: variables.min.css + estructura.min.css without its @import. Do not edit directly. */\n';
const variables = css('variables.min.css');
const structure = css('estructura.min.css');
const bundle = css('prisma-core-legacy.bundle.css');
assert.equal(blobSha(variables), '3f005e3d619c1e3f4487f9e5046b27e2476b973e',
  'Historical variables changed: re-evaluate CSS before adoption');
assert.equal(blobSha(structure), '6b9812f0785d123245a6e8d75fb8dff4cd4960b4',
  'Historical structure changed: review the source and regenerate');
assert.ok(structure.startsWith(oldImport), 'Unexpected original CSS import');
const expected = header + variables + '\n' + structure.slice(oldImport.length) + '\n';
assert.equal(bundle, expected, 'CSS bundle differs from its exact sources');
assert.equal(blobSha(bundle), '69f2b0c85d8e935114dfebd4f0eb6cfa060412e0',
  'Bundle SHA differs from the versioned URL');
assert.doesNotMatch(bundle, /@import\s+(?:url\s*\(|["'])/i,
  'Rendering CSS bundle must have no import chain');
assert.doesNotMatch(variables + structure.slice(oldImport.length), /url\s*\(/i,
  'CSS source has asset URLs which may need rewriting when bundled');
const tokens = [...variables.matchAll(/--[\w-]+\s*:/g)];
assert.equal(tokens.length, 151, 'Original CSS has changed number of variables');

const core = '/css1619773569/prisma-core-legacy.bundle.css?ver=69f2b0c8';
const pages = {
  'index.php': {
    original: '/css1619773569/estructura.min.css?ver=6.3',
    sha: '20c51b0deac3a2729a17fef9ccae0a7f28642c28'
  },
  'pagina_curs.php': {
    original: '/css1619773569/estructura.min.css?ver=6.0',
    sha: '6b7ec5172508806e66cf502317965b425e7a7c24'
  },
  'pagina_pack.php': {
    original: '/css1619773569/estructura.min.css?ver=5.5',
    sha: 'e8ce93fa91c8a5ce52fc6bcb2d60cd75023ee759'
  },
  'pagina_cursos.php': {
    original: '/css1619773569/estructura.min.css?ver=6.4',
    sha: '7f122cb0abe2149da3b8bb919880c2fa1c51754f'
  },
  'pagina_packs.php': {
    original: '/css1619773569/estructura.min.css?ver=6.4',
    sha: 'd9b2e1de1c0569c131f7f65a70a098619cee2b72'
  }
};
for (const [name, baseline] of Object.entries(pages)) {
  const php = readFileSync(join(web, 'public', name), 'utf8');
  assert.equal(php.split(core).length - 1, 1,
    name + ': missing/duplicated core or wrong cache version');
  assert.equal(blobSha(php.replace(core, baseline.original)), baseline.sha,
    name + ': changed more than the single approved CSS URL');
}
console.log(JSON.stringify({
  status: 'PASS', checkedPhpFiles: Object.keys(pages).length,
  historicalVariables: tokens.length,
  exactBundleSha: blobSha(bundle),
  result: 'Static parity only; browser and FTP QA remain mandatory'
}, null, 2));
