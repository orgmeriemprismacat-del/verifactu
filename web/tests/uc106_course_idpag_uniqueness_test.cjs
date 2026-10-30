'use strict';
const {sourcePath} = require('./support/source-tree.cjs');

// UC-106: structural regression of the WEB payment-page reader.
// No HTTP, MySQL, SMTP or fiscal side effects.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'PagamentCursAutomatic.php')),
  'utf8'
);
const match = source.match(/\$cnsInsc\s*=\s*"(SELECT\s+ID,\s*ANY[\s\S]*?FROM\s+inscripcions[\s\S]*?)";/);
assert.ok(match, 'Course payment lookup must be a prepared SELECT on inscripcions');
const query = match[1];
assert.match(query, /WHERE\s+IDPAG\s*=\s*\?/i);
assert.match(query, /`INSC CURS`\s*=\s*'0'/);
assert.match(query, /`INSC CURS`\s*=\s*'1'/);
assert.match(query, /`INSC CURS`\s*=\s*'M'/);
assert.match(query, /\bNOT\s+EXISTS\s*\(\s*SELECT\s+1\s+FROM\s+inscripcions\s+AS\s+other/i);
assert.match(query, /other\.IDPAG\s*=\s*inscripcions\.IDPAG/);
assert.match(query, /other\.ID\s*<>\s*inscripcions\.ID/);
assert.doesNotMatch(query, /other\.`INSC CURS`/, 'Inactive sibling must also make IDPAG ambiguous');
assert.match(query, /AND\s+\(TIPUS_INSC IS NULL OR TIPUS_INSC\s*<>\s*'T'\)/,
  'TALLER enrollments must not enter a CURS-only payment view');

// Keep legacy behavior for a unique eligible enrollment and reject duplicates.
assert.match(source, /\$stmt->store_result\(\)/);
assert.doesNotMatch(source, /\$stmt->num_rows\s*\(/, 'mysqli_stmt num_rows is a property, never a method');
assert.match(source, /\$stmt->bind_param\("s",\s*\$idPag\)/, 'IDPAG must be bound without float conversion');
assert.doesNotMatch(source, /^\s*echo\s+\$idPag\s*;/m, 'Raw IDPAG must not leak into checkout markup');
assert.match(source, /\$stmt->num_rows\s*==\s*1/);
assert.match(source, /\$stmt->num_rows\s*>\s*1/);
assert.match(source, /throw new Exception\('',1512\)/);
assert.ok(!/\b(?:UPDATE|INSERT|DELETE)\s+inscripcions\b/i.test(query), 'Reader must not write to enrollment');


// Direct checkout POST must apply the same uniqueness rule as the WEB view
// and PAY/SIF: navigating around the payment page cannot bypass this guard.
const gateSource = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'inc', 'JasomNovicePaymentGate.php')),
  'utf8'
);
const gateMatch = gateSource.match(/"SELECT i\.ID,[\s\S]*?FROM inscripcions i[\s\S]*?LIMIT 2"/);
assert.ok(gateMatch, 'Course checkout must use the legacy prepared enrollment gate');
const gateSql = gateMatch[0];
assert.match(gateSql, /WHERE i\.IDPAG\s*=\s*\?/);
assert.match(gateSql, /i\.\x60INSC CURS\x60 IN \('0', '1', 'M'\)/);
assert.match(gateSql, /\bNOT EXISTS\s*\(\s*SELECT 1 FROM inscripcions other/i);
assert.match(gateSql, /other\.IDPAG\s*=\s*i\.IDPAG/);
assert.match(gateSql, /other\.ID\s*<>\s*i\.ID/);
assert.doesNotMatch(gateSql, /other\.\x60INSC CURS\x60/, 'Inactive sibling cannot rebind durable IDPAG');
assert.match(gateSql, /AND\s+\(i\.TIPUS_INSC IS NULL OR i\.TIPUS_INSC\s*<>\s*'T'\)/,
  'Direct CURS POST must exclude TALLER enrollments even with unique IDPAG');
assert.match(gateSource, /\$stmt->num_rows\s*!==\s*1/);
assert.doesNotMatch(source, /procés de reserva de la plaça/i, 'UC-115 is paused; do not promise reserved seats');


// The AJAX selector must not route an ambiguous original IDPAG to either
// CURS or TALLER by silently using the first matching enrollment.
const selectorSource = fs.readFileSync(
  sourcePath(path.join(__dirname, '..', 'ajax', 'mostrar_pagina_pagament_automatic.php')),
  'utf8'
);
const selectorMatch = selectorSource.match(/\$cnsInsc\s*=\s*"(SELECT TIPUS_INSC[\s\S]*?LIMIT 2)";/);
assert.ok(selectorMatch, 'AJAX payment selector must read a bounded enrollment query');
const selectorSql = selectorMatch[1];
assert.match(selectorSql, /WHERE IDPAG=\?/);
assert.match(selectorSql, /`INSC CURS`='M'\s+AND\s+\(TIPUS_INSC\s*<>\s*'T'\s+OR\s+TIPUS_INSC\s+IS\s+NULL\)/,
  'M state is eligible only for CURS, not paused TALLER checkout');
assert.match(selectorSql, /\bNOT EXISTS\s*\(\s*SELECT 1 FROM inscripcions other/i);
assert.match(selectorSql, /other\.IDPAG\s*=\s*inscripcions\.IDPAG/);
assert.match(selectorSql, /other\.ID\s*<>\s*inscripcions\.ID/);
assert.doesNotMatch(selectorSql, /other\.\x60INSC CURS\x60/, 'Inactive historical sibling must block');
assert.match(selectorSource, /\$stmt->bind_param\("s", \$originalIdPag\)/);
assert.match(selectorSource, /\$stmt->store_result\(\)/);
assert.match(selectorSource, /\$stmt->num_rows\s*!==\s*1/);
assert.match(selectorSource, /PAYMENT_ENROLLMENT_NOT_UNIQUE/);

console.log('PASS UC-106 WEB COURSE IDPAG cross-status uniqueness contract (structural)');
