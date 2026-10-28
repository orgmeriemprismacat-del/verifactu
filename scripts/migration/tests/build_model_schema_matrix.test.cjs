'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const {withoutComments,untilBalanced,splitTopLevel,columnFromPiece,parseDdl} =
  require('../build_model_schema_matrix.cjs');

test('comments cannot be interpreted as executable DDL', () => {
  const sql = '-- CREATE TABLE fake (ID INT);\n'
    + '/* ALTER TABLE fake ADD COLUMN BAD INT; */\n'
    + "CREATE TABLE IF NOT EXISTS real_table (ID INT NOT NULL PRIMARY KEY);\n";
  const model = new Map(), warnings = [];
  parseDdl(model,'fixture.sql',sql,warnings);
  assert.deepEqual([...model.keys()],['real_table']);
  assert.equal(model.get('real_table').fields.get('ID').sql_type,'INT');
});
test('parser handles nested decimal/check syntax and quoted field names', () => {
  const sql = "CREATE TABLE \x60web_table\x60 (\x60A_PAGAR\x60 DECIMAL(10,2) NOT NULL DEFAULT 0.00,"
    + " \x60DATA PAG\x60 DATETIME NULL, CONSTRAINT chk CHECK (A_PAGAR >= 0 AND A_PAGAR < 10000)) ENGINE=InnoDB;";
  const model = new Map(), warnings = [];
  parseDdl(model,'fixture.sql',sql,warnings);
  assert.deepEqual([...model.get('web_table').fields.keys()], ['A_PAGAR','DATA PAG']);
  assert.equal(model.get('web_table').fields.get('A_PAGAR').nullable,'NO');
  assert.equal(model.get('web_table').fields.get('A_PAGAR').sql_type,'DECIMAL(10,2)');
});
test('additive alters track precise first/current provenance without rewriting history', () => {
  const model = new Map(), warnings = [];
  parseDdl(model,'base.sql',
    "CREATE TABLE foo (ID BIGINT NOT NULL PRIMARY KEY, ESTAT VARCHAR(20) NULL) ENGINE=InnoDB;",
    warnings);
  parseDdl(model,'update.sql',
    "ALTER TABLE foo ADD COLUMN \x60SNAPSHOT_JSON\x60 JSON NULL, MODIFY COLUMN ESTAT VARCHAR(40) NOT NULL;",
    warnings);
  const foo = model.get('foo');
  assert.deepEqual([...foo.fields.keys()], ['ID','ESTAT','SNAPSHOT_JSON']);
  assert.equal(foo.fields.get('ESTAT').sql_type,'VARCHAR(40)');
  assert.equal(foo.fields.get('ESTAT').first_ddl,'base.sql');
  assert.equal(foo.fields.get('ESTAT').latest_ddl,'update.sql');
  assert.equal(foo.fields.get('SNAPSHOT_JSON').first_ddl,'update.sql');
});
test('duplicate CREATE never overwrites an existing canonical table', () => {
  const model = new Map(), warnings = [];
  parseDdl(model,'old.sql',"CREATE TABLE receipts (ID INT NOT NULL);",warnings);
  parseDdl(model,'new.sql',"CREATE TABLE IF NOT EXISTS receipts (ID BIGINT NOT NULL);",warnings);
  assert.equal(model.get('receipts').fields.get('ID').sql_type,'INT');
  assert.ok(warnings.some(s=>s.startsWith('DUPLICATE_CREATE_REVIEW:receipts:')));
});
test('string quoted commas are not interpreted as DDL separators', () => {
  assert.deepEqual(splitTopLevel("NAME VARCHAR(20) DEFAULT 'A,B', VALUE DECIMAL(12,2)",','),
    ["NAME VARCHAR(20) DEFAULT 'A,B'"," VALUE DECIMAL(12,2)"]);
  assert.equal(columnFromPiece("\x60E_FACT\x60 TINYINT(1) NOT NULL DEFAULT 0").column,'E_FACT');
  const x = untilBalanced("a('b,c', d(1,2)) end",1);
  assert.equal(x.body,"'b,c', d(1,2)");
});

test('dynamic prepared ALTER is flagged as an unverified source candidate',()=>{
  const model=new Map(), warnings=[];
  parseDdl(model,'redsys.sql',
    "SET @ddl=IF(1=0,'ALTER TABLE redsys_notifications ADD COLUMN CURRENCY_CODE VARCHAR(3) NULL','SELECT 1'); PREPARE stmt FROM @ddl; EXECUTE stmt;",
    warnings);
  assert.ok(warnings.includes('DYNAMIC_SQL_MANUAL_REVIEW:redsys.sql'));
  assert.equal(model.get('redsys_notifications').fields.get('CURRENCY_CODE').sql_type,'VARCHAR(3)');
});
