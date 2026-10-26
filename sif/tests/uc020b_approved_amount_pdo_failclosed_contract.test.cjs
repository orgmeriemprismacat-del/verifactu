'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const src=fs.readFileSync(path.join(root,'src/Service/SensitiveDiscountApprovedAmountBinder.php'),'utf8');
const spec=fs.readFileSync(path.join(root,'tests/run-uc020b-approved-amount-fakepdo.php'),'utf8');
const tests=[
  ['parent lookup uses checked helper',src.includes("self::one($db, 'SELECT UUID_OPERATION FROM discount_validation")],
  ['locked operation and case use checked helper',src.includes("self::one($db, 'SELECT * FROM commercial_operation") && src.includes("self::one($db, 'SELECT * FROM discount_validation")],
  ['review uses checked multirow helper',src.includes("self::rows($db,")&&src.includes("WORK_KIND='REVIEW' LIMIT 2 FOR UPDATE")],
  ['amount CAS uses checked helper',src.includes("self::query($db,")&&src.includes("UPDATE discount_validation SET RESULT_DISCOUNT_AMOUNT=?")],
  ['query checks false prepare and execute',src.includes('$statement === false || $statement->execute($params) !== true')],
  ['query maps PDOException unavailable',src.includes("UC020b approved amount database operation unavailable.")],
  ['row fetch maps PDOException unavailable',src.includes("UC020b approved amount row fetch unavailable.")],
  ['multiple fetch maps PDOException and false',src.includes("UC020b approved amount rows fetch unavailable.")&&src.includes("if (!is_array($rows))")],
  ['frozen amounts remain exact',src.includes('DecimalAmount::cents($quote[\'gross\'])')&&src.includes('DecimalAmount::format($discount)')],
  ['SIF commit is still required',src.includes("SensitiveDiscountCommitAcknowledgement::commit($db,")],
  ['fake PDO test SELECT prepare false',spec.includes('binder SELECT prepare false is technical outage')],
  ['fake PDO test SELECT execute false',spec.includes('binder parent SELECT execute false is 503') &&spec.includes('binder locked operation SELECT false is 503')],
  ['fake PDO test REVIEW false',spec.includes('binder REVIEW SELECT execute false is 503')],
  ['fake PDO test UPDATE false rollback',spec.includes('binder UPDATE execute false is 503 not concurrent conflict')&&spec.includes('binder false UPDATE rolls back and never stores amount')],
  ['fake PDO test fetch errors',spec.includes('binder FETCH exception is technical 503')&&spec.includes('binder fetchAll exception is technical 503')],
  ['never enables payment',src.includes("'payment_enabled'=>false")],
];
for(const [name,pass] of tests)assert.ok(pass,name);
console.log('UC020b approved amount PDO source: '+tests.length+' PASS (static, no PHP/MySQL)');
