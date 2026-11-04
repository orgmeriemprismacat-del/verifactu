'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Contrast de fonts: DDL declarat != esquemes o comptes verificats a hosting.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(sourcePath(path.join(root, file)), 'utf8');
let pass = 0;
function ok(value, label) { assert.ok(value, label); ++pass; }
const diagnostic = read('web/database/diagnostics/UC106_CAMPUS_OWNER_METADATA_READ_ONLY.sql');
const sql = diagnostic.split('\n').filter(line => !/^\s*--/.test(line)).join('\n');
const statements = sql.split(';').map(text => text.trim()).filter(Boolean);
ok(statements.length === 4, 'Four SELECTs');
ok(statements.every(text => /^SELECT\b/i.test(text)), 'SELECT-only');
ok(!/\b(?:INSERT|UPDATE|DELETE|DROP|ALTER|CREATE|TRUNCATE|REPLACE|GRANT|REVOKE|USE|CALL)\b/i.test(sql), 'No mutations');
ok((sql.match(/TABLE_SCHEMA\s*=\s*DATABASE\(\)/g) || []).length === 3, 'Same selected WEB schema');
ok(['COLUMNS','TABLES','STATISTICS'].every(name => sql.includes('information_schema.' + name)), 'Schema / engine / indexes');
ok(!/\b(?:DNI|CORREU|COGNOMS|ADRECA)\b/.test(sql), 'No student personal data');
for (const file of [
 'web/database/bootstrap/web_dev_2026-10-10.sql',
 'web/database/schema-next/web_dev_greenfield_2026-10-10.sql'
]) {
 const source = read(file);
 const table = source.match(/CREATE TABLE \x60inscripcions\x60\s*\(([\s\S]*?)\) ENGINE=/);
 ok(Boolean(table), 'WEB enrollment schema exists in ' + file);
 ok(/\x60usuari\x60\s+int\s+NOT NULL/i.test(table[1]), 'Numeric user contract in ' + file);
}
ok(read('web/ajax/enviarInscripcio.php').includes("$usuariBD = implode(' ', $numero[0]);"),
   'Academic writer derives legacy numeric owner');
ok(read('intranet-alumne/inc/CampusPaymentSession.php').includes('$user->username'),
   'Campus username taken from authenticated Moodle object');
const access = read('web/inc/ExistingCoursePaymentAccess.php');
ok(access.includes("self::ownerMatches($row['USUARI'] ?? null, $username)"), 'Shared owner policy used after SQL');
ok(access.includes("(is_int($owner) || is_string($owner))"), 'SQL INT and text only');
ok(access.includes("(string) $owner === $username"), 'Owner revalidated by exact textual equality');
ok(access.includes("!self::ownerMatches($row['USUARI'] ?? null, $username)"), 'Checkout uses same owner predicate');
ok(access.includes("self::idpag((string) ($row['IDPAG'] ?? ''))"), 'Canonical IDPAG');
console.log('UC106 WEB/Moodle owner: ' + pass + ' PASS / 0 FAIL (static; no MySQL)');
