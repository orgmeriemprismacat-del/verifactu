'use strict';

// Offline FK validation and dependency order for the *data-only* replay.
// Foreign key rows come from information_schema.KEY_COLUMN_USAGE exports.
// No DB connections. Any dependency on an unimported/cross-schema parent,
// or a cycle/self-reference, requires independent reconciliation.
function planForeignKeys(pkg, data) {
 if(!pkg||!Array.isArray(pkg.scripts))throw Error('INVALID_DELTA_PACKAGE');
 for(const k of ['stageForeignKeys','webForeignKeys','gestioForeignKeys']){
  if(!Array.isArray(data?.[k]))throw Error('MISSING_FK_EXPORT:'+k);
 }
 const scripts=pkg.scripts.slice();
 const members=new Map(scripts.map((s,i)=>[s.target,{script:s,index:i}]));
 if(members.size!==scripts.length)throw Error('DUPLICATE_TARGET_SCRIPT');
 const deps=new Map(scripts.map(s=>[s.target,new Set()]));
 const blockers=[];
 for(const [schema,rows] of [
  [pkg.target_web_schema,data.webForeignKeys],
  [pkg.target_gestio_schema,data.gestioForeignKeys]
 ]) {
  for(const row of rows){
   const child=schema+'.'+row.TABLE_NAME;
   if(!members.has(child))continue;
   const refSchema=row.REFERENCED_TABLE_SCHEMA;
   const refName=row.REFERENCED_TABLE_NAME;
   if(!row.CONSTRAINT_NAME||!row.COLUMN_NAME||!refName
    ||!row.REFERENCED_COLUMN_NAME||!row.ORDINAL_POSITION){
    blockers.push({source:child,code:'INVALID_FOREIGN_KEY_METADATA'});
    continue;
   }
   if(refSchema!==schema) {
    blockers.push({source:child,code:'FK_CROSS_SCHEMA_REQUIRES_REVIEW',
     foreign_key:row.CONSTRAINT_NAME});
    continue;
   }
   const parent=refSchema+'.'+refName;
   if(parent===child){
    blockers.push({source:child,code:'FK_SELF_REFERENCE_REQUIRES_REVIEW',
     foreign_key:row.CONSTRAINT_NAME});
   }else if(!members.has(parent)){
    blockers.push({source:child,code:'FK_PARENT_NOT_IN_DELTA_PACKAGE',
     parent,foreign_key:row.CONSTRAINT_NAME});
   }else{
    deps.get(child).add(parent);
   }
  }
 }
 if(blockers.length)return {scripts,blockers,foreign_key_edges:0};
 const ordered=[],done=new Set();
 while(ordered.length<scripts.length) {
  const next=scripts.find(s=>!done.has(s.target)
   &&[...deps.get(s.target)].every(parent=>done.has(parent)));
  if(!next){
   blockers.push({source:'PACKAGE',code:'FK_CYCLE_REQUIRES_REVIEW',
    involved:scripts.filter(s=>!done.has(s.target)).map(s=>s.target)});
   break;
  }
  done.add(next.target);
  ordered.push(next);
 }
 const edges=[...deps.values()].reduce((n,set)=>n+set.size,0);
 return {scripts:blockers.length?scripts:ordered,blockers,foreign_key_edges:edges,
  snapshot_fk_rows:data.stageForeignKeys.length};
}
module.exports={planForeignKeys};
