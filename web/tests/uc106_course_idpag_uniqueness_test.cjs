'use strict';

// UC-106: structural regression of the WEB payment-page reader.
// No HTTP, MySQL, SMTP or fiscal side effects.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(
  path.join(__dirname, '..', 'PagamentCursAutomatic.php'),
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

// Keep legacy behavior for a unique eligible enrollment and reject duplicates.
assert.match(source, /\$stmt->store_result\(\)/);
assert.match(source, /\$stmt->num_rows\(\)\s*==\s*1/);
assert.match(source, /\$stmt->num_rows\(\)\s*>\s*1/);
assert.match(source, /throw new Exception\('',1512\)/);
assert.ok(!/\b(?:UPDATE|INSERT|DELETE)\s+inscripcions\b/i.test(query), 'Reader must not write to enrollment');

console.log('PASS UC-106 WEB COURSE IDPAG cross-status uniqueness contract (structural)');
