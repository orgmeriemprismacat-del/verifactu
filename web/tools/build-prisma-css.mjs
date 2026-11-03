#!/usr/bin/env node
/**
 * Deterministic CSS bundles for WEB. Node >=18; no npm/CLI on the hosting.
 *
 * Usage:
 *   node web/tools/build-prisma-css.mjs           # verify committed bundles
 *   node web/tools/build-prisma-css.mjs --write   # regenerate for git/FTP
 *
 * Individual CSS sources remain separate to simplify migration to Bootstrap 5.3/6.
 * Production pages keep loading estructura.min.css until visual QA approves a bundle.
 */
import assert from 'node:assert/strict';
import { readFileSync, writeFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const root = join(dirname(fileURLToPath(import.meta.url)), '../public/css1619773569');
const read = file => readFileSync(join(root,file), 'utf8');
const build = {
  'prisma-core-legacy.bundle.css': {
    header: '/* AUTO-GENERATED: Prisma legacy core bundle. No @import. DO NOT EDIT. Source: variables + legacy Bootstrap 4 fork + Prisma structure. QA-only until adopted. */\n',
    sources: ['variables.min.css','bootstrap4-prisma-legacy.min.css','prisma-estructura.css'],
  },
  'prisma-core-bootstrap45-preview.bundle.css': {
    header: '/* AUTO-GENERATED: Prisma Bootstrap 4.5.0 official preview core bundle. No @import. DO NOT EDIT. QA-only, not visually certified. */\n',
    sources: ['vendor/bootstrap-4.5.0.min.css','variables.min.css','prisma-bootstrap-4.5-overrides.css','prisma-estructura.css'],
  },
};
function blobSha(s) {
  const b=Buffer.from(s,'utf8');
  return createHash('sha1').update(Buffer.from('blob '+b.length+'\0')).update(b).digest('hex');
}
assert.equal(blobSha(read('vendor/bootstrap-4.5.0.min.css')),'7d2a868f578fb6f9d8febb6b2d3f3ff84a1b1086','Vendor CSS modified');
for(const [name, specification] of Object.entries(build)) {
  const input=specification.sources.map(name => {
    const css=read(name);
    assert.doesNotMatch(css, /@import\s+(?:url|["'])/i, name+' has nested imports');
    return css;
  });
  const result=specification.header+input.join('\n')+'\n';
  assert.doesNotMatch(result, /@import\s+(?:url|["'])/i, 'Unexpected @import in '+name);
  if(process.argv.includes('--write')) {
    writeFileSync(join(root,name),result,'utf8');
  } else {
    assert.equal(read(name),result,'CSS bundle stale: run with --write and commit it: '+name);
  }
  console.log(name+': '+Buffer.byteLength(result,'utf8')+' bytes, '+specification.sources.length+' sources, no @import: OK');
}
console.log('Build check PASS. Browser visual/HTTP QA still required.');
