'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const {audit}=require('../compare_sif_migration_ledger.cjs');
const HEX_A='a'.repeat(64),HEX_B='b'.repeat(64),SHA='a'.repeat(40);
const catalog=[{file:'a.sql',sha256:HEX_A},{file:'b.sql',sha256:HEX_B}];
const row=(f,hash)=>({MIGRATION_FILE:f,SHA256:hash});
test('ledger all hash-verified, none pending',()=>{
 const r=audit(catalog,[row('a.sql',HEX_A),row('b.sql',HEX_B)],'sif_dev',SHA);
 assert.equal(r.applied_hash_valid_count,2);
 assert.equal(r.missing_from_ledger_count,0);
 assert.equal(r.blocked_by_ledger,false);
});
test('missing ledger entry is NOT proof that DDL is absent',()=>{
 const r=audit(catalog,[row('a.sql',HEX_A)],'sif_dev',SHA);
 assert.deepEqual(r.missing_from_ledger,['b.sql']);
 assert.equal(r.blocked_by_ledger,false);
 assert.match(r.next_step,/Physical DDL/i);
});
test('changed SHA of applied migration blocks',()=>{
 const r=audit(catalog,[row('a.sql',HEX_B)],'sif_dev',SHA);
 assert.equal(r.blocked_by_ledger,true);
 assert.equal(r.hash_mismatches[0].file,'a.sql');
});
test('unknown ledger migration blocks',()=>{
 const r=audit(catalog,[row('obsolete.sql',HEX_A)],'sif_dev',SHA);
 assert.equal(r.blocked_by_ledger,true);
 assert.equal(r.unknown_ledger_count,1);
});
test('duplicate ledger rows fail before emitting a report',()=>{
 assert.throws(()=>audit(catalog,[row('a.sql',HEX_A),row('a.sql',HEX_A)],'sif_dev'),
   /DUPLICATE_LEDGER_ROW/);
});
test('unrecognized schema and SHA cannot be represented as verified',()=>{
 assert.throws(()=>audit(catalog,[],'factures'),/UNAUTHORIZED_SCHEMA/);
 assert.throws(()=>audit(catalog,[],'sif_dev','not-sha'),/INVALID_BASELINE_SHA/);
});
test('duplicate manifest migration names fail closed',()=>{
 assert.throws(()=>audit([...catalog,catalog[0]],[],'sif_dev'),/DUPLICATE_CATALOG_FILE/);
});
test('invalid SHA in ledger or manifest fails closed',()=>{
 assert.throws(()=>audit(catalog,[row('a.sql','bad')],'sif_dev'),/INVALID_LEDGER_ROW/);
 assert.throws(()=>audit([{file:'a.sql',sha256:'wrong'}],[],'sif_dev'),/INVALID_CATALOG_ROW/);
});
