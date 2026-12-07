#!/usr/bin/env node
'use strict';
// Pure source contract: diagnostic SELECT statements never depend on DATABASE()
// for selecting group contact tables, and cannot modify WEB/SIF data.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {sourcePath}=require('./support/source-tree.cjs');
const root=path.resolve(__dirname,'../..');
const sql=fs.readFileSync(sourcePath(path.join(root,
  'web/database/diagnostics/uc118_group_contact_document_preflight_readonly_2026_11_03.sql')), 'utf8');
const body=sql.replace(/--[^\n]*/g,'');
const statements=body.split(';').map(x=>x.trim()).filter(Boolean);
assert.equal(statements.length,4);
for(const stmt of statements){
  assert.match(stmt,/^SELECT\b/i);
  assert.doesNotMatch(stmt,/\b(?:INSERT|UPDATE|DELETE|ALTER|DROP|CREATE|TRUNCATE|REPLACE|CALL)\b/i);
}
assert.match(sql,/DATABASE\(\) AS bd_actual_phpmyadmin/);
assert.equal((body.match(/TABLE_SCHEMA\s*=\s*'web_dev'/g)||[]).length,2);
const tick=String.fromCharCode(96);
assert.ok(body.includes('FROM '+tick+'web_dev'+tick+'.'+tick+'respGrups'+tick));
assert.doesNotMatch(body,/FROM\s+respGrups\b/);
console.log('UC118 contact document preflight: qualified read-only SQL PASS (no MySQL).');
