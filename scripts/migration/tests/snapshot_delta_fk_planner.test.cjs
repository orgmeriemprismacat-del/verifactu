'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const {planForeignKeys}=require('../snapshot_delta_fk_planner.cjs');
const script=table=>({target:'web_dev.'+table,source:'web_snapshot_20261013_reviewed.'+table});
const pkg=()=>({
 target_web_schema:'web_dev',target_gestio_schema:'gestio_dev',
 scripts:[script('child'),script('parent'),script('unrelated')]
});
const empty=()=>({stageForeignKeys:[],webForeignKeys:[],gestioForeignKeys:[]});
function fk(table,refSchema='web_dev',parent='parent'){
 return {TABLE_NAME:table,CONSTRAINT_NAME:'fk_child_parent',COLUMN_NAME:'PARENT_ID',
  REFERENCED_TABLE_SCHEMA:refSchema,REFERENCED_TABLE_NAME:parent,
  REFERENCED_COLUMN_NAME:'ID',ORDINAL_POSITION:'1'};
}
test('empty explicit FK metadata keeps manifest source order',()=>{
 const result=planForeignKeys(pkg(),empty());
 assert.equal(result.blockers.length,0);
 assert.equal(result.foreign_key_edges,0);
 assert.deepEqual(result.scripts.map(x=>x.target),
  ['web_dev.child','web_dev.parent','web_dev.unrelated']);
});
test('child follows parent in data INSERT application order',()=>{
 const data=empty();data.webForeignKeys.push(fk('child'));
 const result=planForeignKeys(pkg(),data);
 assert.deepEqual(result.blockers,[]);
 assert.equal(result.foreign_key_edges,1);
 assert.ok(result.scripts.findIndex(x=>x.target==='web_dev.parent')
    < result.scripts.findIndex(x=>x.target==='web_dev.child'));
});
test('foreign key to production or other database blocks all builds',()=>{
 const data=empty();data.webForeignKeys.push(fk('child','gestio'));
 const result=planForeignKeys(pkg(),data);
 assert.ok(result.blockers.some(x=>x.code==='FK_CROSS_SCHEMA_REQUIRES_REVIEW'));
});
test('foreign key to target not covered by legacy replay blocks',()=>{
 const data=empty();data.webForeignKeys.push(fk('child','web_dev','operational_outbox'));
 const result=planForeignKeys(pkg(),data);
 assert.ok(result.blockers.some(x=>x.code==='FK_PARENT_NOT_IN_DELTA_PACKAGE'));
});
test('self-reference and cycles require manual reconciliation',()=>{
 const self=empty();self.webForeignKeys.push(fk('child','web_dev','child'));
 assert.ok(planForeignKeys(pkg(),self).blockers.some(x=>x.code==='FK_SELF_REFERENCE_REQUIRES_REVIEW'));
 const cycle=empty();cycle.webForeignKeys.push(fk('child','web_dev','parent'));
 cycle.webForeignKeys.push(fk('parent','web_dev','child'));
 assert.ok(planForeignKeys(pkg(),cycle).blockers.some(x=>x.code==='FK_CYCLE_REQUIRES_REVIEW'));
});
test('truncated/missing target FK metadata does not qualify as absent FK',()=>{
 const data=empty();delete data.webForeignKeys;
 assert.throws(()=>planForeignKeys(pkg(),data),/MISSING_FK_EXPORT/);
 const invalid=empty();invalid.webForeignKeys.push({...fk('child'),ORDINAL_POSITION:''});
 assert.ok(planForeignKeys(pkg(),invalid).blockers.some(x=>x.code==='INVALID_FOREIGN_KEY_METADATA'));
});
test('source snapshot FK metadata stays audit-only, not a target insert dependency',()=>{
 const data=empty();data.stageForeignKeys.push(fk('old_legacy','gestio','factures'));
 const result=planForeignKeys(pkg(),data);
 assert.deepEqual(result.blockers,[]);
 assert.equal(result.snapshot_fk_rows,1);
});
