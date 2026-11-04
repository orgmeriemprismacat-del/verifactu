#!/usr/bin/env node
'use strict';
// No MySQL/HTTP required. A closed OPTIONAL related pack must not hide its host pack.
// This is a source/wiring test. Live data migration is verified separately.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '..');
const read = p => fs.readFileSync(path.join(root,p), 'utf8');
const pack = read('app/InfoPack.php');
const related = read('app/Pack.php');
const edition = read('app/EdicioPack.php');
const endpoint = read('public/ajax/mostrar_pack.php');
const messages = read('app/inc/missatgesError.php');
const diagnostic = read('database/diagnostics/WEB_DEV_PACK_10025_DETAIL_READ_ONLY.sql');

assert.match(pack, /FROM info_pack WHERE ID_URL=\? AND ESTAT=1/,
  'Main pack requires an explicitly active row');
assert.match(pack, /FROM packs AS p INNER JOIN info_pack AS ip/,
  'Pack components still resolved from source relations');
assert.match(pack, /\$cursosRel\s*=\s*\[\]/,
  'Related course list starts as an empty array, never null');
assert.match(pack, /\$packsRel\s*=\s*\[\]/,
  'Related pack list starts as an empty array, never null');

const guards = [...pack.matchAll(/catch \(Exception \$exception\) \{\s*\/\/[^\n]*\n\s*if \(\(int\) \$exception->getCode\(\) !== 2624\) throw \$exception;\s*\}/g)];
assert.equal(guards.length, 2,
  'Both optional related pack lookup paths skip only 2624, not other errors');
assert.match(related, /throw new Exception\('',2624\)/,
  'Related Pack can legitimately reject a closed edition');
assert.match(edition, /return \$dataLimit > \$avui \? 1 : 0;/,
  'Edition availability result range is still 0/1');
assert.match(endpoint, /missatgeErrorPackNoDisponible\(\)/,
  'Pack detail never uses the generic course-unavailable wording');
assert.match(endpoint, /Codi diagnòstic del pack:/,
  'WEB-DEV reveals a stable numeric reason for support');
assert.match(messages, /function missatgeErrorPackNoDisponible\(\)/,
  'Pack-specific error helper exists');
assert.match(messages, /\/packs'/,
  'Pack-unavailable links back to pack catalog');
assert.match(diagnostic, /ID_PACK=10025/,
  'Diagnostic SQL focuses on the affected pack');
assert.doesNotMatch(diagnostic, /\b(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|TRUNCATE|DROP)\s+(?:INTO|TABLE|FROM|\w)/i,
  'Diagnostics must not mutate the database');

const php = process.env.PHP_BINARY || 'php';
for (const filename of [
    'app/InfoPack.php',
    'app/inc/missatgesError.php',
    'public/ajax/mostrar_pack.php'
]) {
  const execution = spawnSync(php, ['-l',path.join(root,filename)],
    {encoding:'utf8',timeout:6000});
  if (execution.error) throw execution.error;
  assert.equal(execution.status, 0,
    filename+': syntax failed: '+execution.stdout+execution.stderr);
}
console.log('WEB pack detail availability source contract and 3 PHP syntax checks PASS (no DB)');
