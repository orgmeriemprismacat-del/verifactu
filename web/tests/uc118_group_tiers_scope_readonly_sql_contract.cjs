#!/usr/bin/env node
'use strict';
// No MySQL, HTTP, personal data, payment or mutation.
// Guard the targeted UC118 diagnostic's read-only nature and focus.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const root = path.resolve(__dirname, '../..');
const sql = fs.readFileSync(sourcePath(path.join(root,
  'web/database/diagnostics/uc118_tarifes_curs_dol_scope_readonly_2026_11_03.sql')), 'utf8');
const queryText = sql.replace(/--[^\n]*/g, '');
const statements = queryText.split(';').map(x => x.trim()).filter(Boolean);
assert.equal(statements.length, 5, 'four scoped diagnostics plus database-clock check');
for (const [i, stmt] of statements.entries()) {
  assert.match(stmt, /^(?:SELECT|WITH)\b/i, 'statement ' + i + ' must be read-only');
  assert.doesNotMatch(stmt, /\b(?:INSERT|UPDATE|DELETE|ALTER|DROP|TRUNCATE|CREATE|REPLACE|CALL|SET|GRANT|REVOKE|LOAD|INTO\s+OUTFILE)\b/i,
    'statement ' + i + ' must not mutate data');
}
assert.match(sql, /descompte-curs-grup\/acompanyar-infants-adolescents-perdues-dol/);
assert.match(sql, /LEFT JOIN descomptes_grup/);
assert.match(sql, /DATE_ADD\(c\.DATAI, INTERVAL 8 DAY\)/);
assert.match(sql, /NUM_ALUMN_MAX, 0/);
assert.match(sql, /ABAST_APLICABLE/);
assert.match(sql, /ABAST_ALIE_A_LA_CANDIDATA/);
assert.match(sql, /DOS_TRAMS_APLICABLES_VERIFICAR_AMBIGUITAT/);
assert.match(sql, /SOLAPAMENT_ENTRE_ABASTS_REVISAR_LECTOR/);
assert.match(sql, /CURRENT_TIMESTAMP/);
console.log('UC118 scope diagnostic SQL: static read-only PASS; no MySQL run.');
