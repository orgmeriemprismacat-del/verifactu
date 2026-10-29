'use strict';
const test=require('node:test'),assert=require('node:assert/strict');
const fs=require('node:fs'),os=require('node:os'),path=require('node:path');
const {countRows}=require('../count_phpmyadmin_rows_20261029.cjs');
async function fixture(sql,fn){
 const dir=fs.mkdtempSync(path.join(os.tmpdir(),'prisma-pk-census-'));
 const file=path.join(dir,'private.sql');
 try{fs.writeFileSync(file,sql,'utf8');return await fn(file);}
 finally{fs.rmSync(dir,{recursive:true,force:true});}
}
const createA='CREATE TABLE \x60a\x60 (\n  \x60ID\x60 int NOT NULL\n) ENGINE=MyISAM;\n';
test('counts INSERT tuples and zero-row CREATE tables',async()=>{
 await fixture([
 createA,
 'CREATE TABLE \x60empty\x60 (',
 '  \x60ID\x60 int NOT NULL',
 ') ENGINE=MyISAM;',
 'CREATE TABLE \x60no_rows\x60 (',
 '  \x60ID\x60 int NOT NULL',
 ') ENGINE=MyISAM;',
 'INSERT INTO \x60a\x60 (\x60ID\x60, \x60NAME\x60) VALUES',
 "(1, 'alpha'),",
 "(2, 'beta');",
 'INSERT INTO \x60empty\x60 (\x60ID\x60) VALUES',
 '(3);',
 'INSERT INTO \x60a\x60 (\x60ID\x60, \x60NAME\x60) VALUES',
 "(4, 'third');",
 ''
 ].join('\n'),async file=>{
  assert.deepEqual(await countRows(file),{a:3,empty:1,no_rows:0});
 });
});
test('rejects truncated and unsupported source INSERT layouts',async()=>{
 await fixture(createA+"INSERT INTO \x60a\x60 (\x60ID\x60) VALUES\n(1),\n",async file=>{
  await assert.rejects(()=>countRows(file),/UNTERMINATED_INSERT/);
 });
 await fixture(createA+"INSERT INTO \x60a\x60 (\x60ID\x60) VALUES (1);",async file=>{
  await assert.rejects(()=>countRows(file),/UNSUPPORTED_INSERT_HEADER/);
 });
 await fixture(createA+"INSERT INTO \x60a\x60 (\x60ID\x60) VALUES\n(1)\n",async file=>{
  await assert.rejects(()=>countRows(file),/UNSUPPORTED_TUPLE_LINE/);
 });
 await fixture(createA+"INSERT INTO \x60unknown\x60 (\x60ID\x60) VALUES\n(1);\n",async file=>{
  await assert.rejects(()=>countRows(file),/INSERT_WITHOUT_SOURCE_CREATE/);
 });
});
