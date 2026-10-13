'use strict';
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const manifestPath = 'documentacio-pendent-validacio/consolidacio-prs/2026-10-13-790-234-271/manifest.json';
const manifest = JSON.parse(fs.readFileSync(path.join(root, manifestPath), 'utf8'));
if (manifest.kind !== 'INERT_SOURCE_CONSOLIDATION' || manifest.runtime_cutover_authorized !== false) throw new Error('Manifest governance mismatch');
const seen = new Set();
const expected = {790:44,234:70,271:15};
let passed=0;
for (const source of manifest.sources) {
  if (source.source_files !== expected[source.pr] || source.files.length !== expected[source.pr]) throw new Error('Incomplete source '+source.pr);
  for (const file of source.files) {
    const p = file.archive_path;
    if (!p.startsWith('documentacio-pendent-validacio/consolidacio-prs/2026-10-13-790-234-271/sources/pr-'+source.pr+'/') || !p.endsWith('.source.txt') || p.includes('..') || seen.has(p)) throw new Error('Unsafe/duplicate path '+p);
    seen.add(p);
    const bytes=fs.readFileSync(path.join(root,p));
    const h=crypto.createHash('sha1').update('blob '+bytes.length+'\0').update(bytes).digest('hex');
    if (h!==file.source_blob_sha) throw new Error('Blob mismatch '+p);
    ++passed;
  }
}
if (passed!==129 || seen.size!==129) throw new Error('Source count mismatch');
console.log('PR 790/234/271 source blob integrity PASS: '+passed+'/129. Functional or deploy readiness NOT established.');
