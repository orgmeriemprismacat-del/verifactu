'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const {compile,validateColumns,columnsByTable,primaryByTable,ident}=
 require('../snapshot_delta_planner.cjs');
const sha='c'.repeat(64),main='a'.repeat(40);
const col=(table,name,type='int',nullable='NO',extra='')=>({
 TABLE_NAME:table,COLUMN_NAME:name,COLUMN_TYPE:type,DATA_TYPE:type.split('(')[0],
 IS_NULLABLE:nullable,COLUMN_DEFAULT:null,EXTRA:extra,
 CHARACTER_SET_NAME:null,COLLATION_NAME:null
});
const idx=(table,name='ID')=>({
 TABLE_NAME:table,INDEX_NAME:'PRIMARY',NON_UNIQUE:'0',
 SEQ_IN_INDEX:'1',COLUMN_NAME:name,SUB_PART:null
});
function ctx() {
 return {stageDb:'web_snapshot_20261013_private',targetDb:'web_dev',
  from:'inscripcions',to:'inscripcions',sourceDumpSha:sha,baselineSha:main,
  sourceColumns:[col('inscripcions','ID'),col('inscripcions','IDPAG'),
    col('inscripcions','ENTITAT','varchar(50)','YES')],
  targetColumns:[col('inscripcions','ID'),col('inscripcions','IDPAG'),
    col('inscripcions','ENTITAT','varchar(50)','YES'),
    {...col('inscripcions','CREATED_AT','datetime','NO'),COLUMN_DEFAULT:'CURRENT_TIMESTAMP'}],
  sourceIndexes:[idx('inscripcions')],targetIndexes:[idx('inscripcions')]};
}
test('complete guarded SQL inserts only absent source PK rows',()=>{
 const q=compile(ctx());
 assert.match(q.sql,/INSERT INTO \x60web_dev\x60\.\x60inscripcions\x60/);
 assert.match(q.sql,/LEFT JOIN \x60web_dev\x60\.\x60inscripcions\x60 AS d/);
 assert.match(q.sql,/WHERE d\.\x60ID\x60 IS NULL/);
 assert.match(q.sql,/AND NOT EXISTS \(SELECT 1/);
 assert.match(q.sql,/DATABASE\(\) = 'web_dev'/);
 assert.match(q.sql,/@WEB_SNAPSHOT_DELTA_APPROVED = 'APPROVE_WEB_DEV_SNAPSHOT_DELTA'/);
 assert.match(q.sql,/@PRISMA_SOURCE_DUMP_SHA256 = '[c]{64}'/);
 assert.doesNotMatch(q.sql,/^\s*(?:UPDATE|DELETE|DROP|TRUNCATE|REPLACE)\b/im);
 assert.equal(q.state,'PREPARED_NOT_EXECUTED');
});
test('legacy replay requires strict session modes and preserves zero-valued IDs',()=>{
 const q=compile(ctx());
 assert.match(q.sql,/@@SESSION\.sql_mode AS sql_mode/);
 assert.match(q.sql,/FIND_IN_SET\('STRICT_ALL_TABLES', @@SESSION\.sql_mode\) > 0/);
 assert.match(q.sql,/FIND_IN_SET\('NO_AUTO_VALUE_ON_ZERO', @@SESSION\.sql_mode\) > 0/);
 assert.match(q.sql,/@@SESSION\.foreign_key_checks = 1/);
 assert.match(q.sql,/@@SESSION\.unique_checks = 1/);
 assert.doesNotMatch(q.sql,/^\\s*SET\\s+(?:SESSION|@)/im);
});
test('ENTITAT nullable is allowed and no snapshot price is invented',()=>{
 const q=compile(ctx());
 assert.ok(q.sql.includes('\x60ENTITAT\x60'));
 assert.ok(!q.sql.includes('commercial_operation'));
 assert.ok(!q.sql.includes('fiscal_queue'));
});
test('numeric leading quoted fields 1T-4T supported safely',()=>{
 assert.equal(ident('1T'),'\x601T\x60');
 assert.equal(ident('OBS CERT'),'\x60OBS CERT\x60');
 assert.throws(()=>ident('x\x60;DROP'),/INVALID_IDENTIFIER/);
});
test('target-only new NOT NULL without default fails',()=>{
 const c=ctx();c.targetColumns.push(col('inscripcions','NEW_REQUIRED','varchar(20)','NO'));
 assert.throws(()=>compile(c),/NEW_REQUIRED_WITHOUT_DEFAULT/);
});
test('source field missing on target blocks instead of discarding data',()=>{
 const c=ctx();c.targetColumns=c.targetColumns.filter(x=>x.COLUMN_NAME!=='ENTITAT');
 assert.throws(()=>compile(c),/MISSING_TARGET_FIELD:ENTITAT/);
});
test('source and target PK must have same physical shape',()=>{
 const c=ctx();c.targetIndexes=[idx('inscripcions','IDPAG')];
 assert.throws(()=>compile(c),/PRIMARY_KEY_DIFFERENCE/);
});
test('text PK collation mismatch is refused even with encoding reviewed',()=>{
 const c=ctx();c.sourceColumns[0].COLUMN_TYPE='varchar(50)';
 c.targetColumns[0].COLUMN_TYPE='varchar(50)';
 c.sourceColumns[0].COLLATION_NAME='utf8mb4_bin';
 c.targetColumns[0].COLLATION_NAME='utf8mb4_unicode_ci';
 c.allowEncodingChange=true;
 assert.throws(()=>compile(c),/PRIMARY_COLLATION_DIFF/);
});
test('mismatched old declared type is not silently truncated',()=>{
 const c=ctx();c.targetColumns[2].COLUMN_TYPE='varchar(20)';
 assert.throws(()=>compile(c),/TYPE_DIFF:ENTITAT/);
});
test('live production or wrong target schema is never a source/destination',()=>{
 const c=ctx();c.stageDb='gestio';
 assert.throws(()=>compile(c),/SOURCE_NOT_ISOLATED/);
 c.stageDb='web_snapshot_20261013_private';c.targetDb='factures';
 assert.throws(()=>compile(c),/TARGET_NOT_DEV/);
});
test('physical duplicate columns and PK metadata fail closed',()=>{
 const c=ctx();c.sourceColumns.push(c.sourceColumns[0]);
 assert.throws(()=>compile(c),/DUPLICATED_COLUMN/);
 assert.throws(()=>primaryByTable([{...idx('foo'),NON_UNIQUE:'1'}]),/UNSAFE_PRIMARY/);
});
test('generated columns, binary/large blobs need review not silent replay',()=>{
 const c=ctx();c.sourceColumns.push(col('inscripcions','PHOTO','mediumblob'));
 c.targetColumns.push(col('inscripcions','PHOTO','mediumblob'));
 assert.throws(()=>compile(c),/BINARY_FIELD_REVIEW/);
});

test('composite legacy course primary key is required in join and is preserved',()=>{
 const c=ctx();
 c.from='cursos';c.to='cursos';
 c.sourceColumns=[
  col('cursos','id_Curs','varchar(15)'),
  col('cursos','ANY'),col('cursos','MES','varchar(2)'),
  col('cursos','CURS','varchar(10)'),col('cursos','PREU','decimal(18,2)')
 ];
 c.targetColumns=c.sourceColumns.map(x=>({...x}));
 const keys=['id_Curs','ANY','MES','CURS'];
 c.sourceIndexes=keys.map((name,i)=>({
  TABLE_NAME:'cursos',INDEX_NAME:'PRIMARY',NON_UNIQUE:'0',
  SEQ_IN_INDEX:String(i+1),COLUMN_NAME:name,SUB_PART:null
 }));
 c.targetIndexes=c.sourceIndexes.map(x=>({...x}));
 const sql=compile(c);
 assert.equal(sql.primaryKey.length,4);
 assert.match(sql.sql,/s\.\x60id_Curs\x60 = d\.\x60id_Curs\x60 AND/);
 assert.match(sql.sql,/s\.\x60CURS\x60 = d\.\x60CURS\x60/);
 assert.match(sql.sql,/s\.\x60PREU\x60/);
});
