'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// Contracte pur: l'inventari UC-106 no ha d'executar DDL, DML ni procediments.
// No invoca MySQL, PHP, cron, SMTP, Redsys, AEAT ni cap entorn.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'database', 'diagnostics',
    'UC106_ACADEMIC_EXPIRY_INVENTORY_READ_ONLY.sql')),
  'utf8'
);
const sql = source.replace(/^\s*--[^\n]*(?:\n|$)/gm, '\n');
const statements = sql.split(';').map((statement) => statement.trim()).filter(Boolean);

assert.equal(statements.length, 5, 'Expected schema, event_scheduler, triggers, events and routines');
for (const statement of statements) {
  assert.match(statement, /^SELECT\s+/i, 'Every statement must be SELECT-only');
  assert.doesNotMatch(statement,
    /\b(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|CALL|SET|USE|GRANT|REVOKE|LOAD|INTO\s+OUTFILE)\b/i,
    'The inventory may not write or alter state');
}
assert.match(sql, /FROM\s+information_schema\.TRIGGERS\b/i);
assert.match(sql, /FROM\s+information_schema\.EVENTS\b/i);
assert.match(sql, /FROM\s+information_schema\.ROUTINES\b/i);
assert.match(sql, /TRIGGER_SCHEMA\s*=\s*DATABASE\(\)/i);
assert.match(sql, /EVENT_SCHEMA\s*=\s*DATABASE\(\)/i);
assert.match(sql, /ROUTINE_SCHEMA\s*=\s*DATABASE\(\)/i);
assert.doesNotMatch(sql, /FROM\s+inscripcions\b/i,
  'No enrollment/person data should be extracted by this inventory');

console.log('PASS UC-106 academic expiry inventory: 5 SELECT, 0 mutations (structural)');
