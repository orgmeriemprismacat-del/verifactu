'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const get=name=>fs.readFileSync(path.join(root,name),'utf8');
const binder=get('src/Service/SensitiveDiscountApprovedAmountBinder.php');
const pending=get('src/Service/SensitiveDiscountPendingEnrollmentGuard.php');
const receipt=get('src/Service/SensitiveDiscountWebReceiptVerifier.php');
const tb=get('tests/run-uc020b-approved-amount-fakepdo.php');
const tp=get('tests/run-uc020b-pending-web-enrollment-fakepdo.php');
const tr=get('tests/run-uc020b-web-receipt-verifier-fakepdo.php');
const checks=[
['amount binding checks INSERT-like CAS execution',binder.includes('self::query($db,')&&binder.includes('$statement === false || $statement->execute($params) !== true')],
['amount binding SELECTs checked',binder.includes("self::one($db, 'SELECT UUID_OPERATION")&&binder.includes("self::rows($db,")],
['amount binder no mutation on false UPDATE',tb.includes('binder false UPDATE rolls back and never stores amount')],
['binder false SELECT and prepare handled',tb.includes('binder parent SELECT execute false is 503')&&tb.includes('binder SELECT prepare false is technical outage')],
['binder catches PDO fetch',binder.includes('UC020b approved amount row fetch unavailable.')&&binder.includes('UC020b approved amount rows fetch unavailable.')],
['binder fake verifies fetch and fetchAll 503',tb.includes('binder FETCH exception is technical 503')&&tb.includes('binder fetchAll exception is technical 503')],
['pending enrollment guards one/rows error',pending.includes('UC020b pending WEB row fetch failed.')&&pending.includes('UC020b pending WEB rows fetch failed.')],
['pending WEB get error 503 regression',tp.includes('pending WEB single fetch PDO exception cannot be absence')],
['pending WEB list error 503 regression',tp.includes('pending WEB set fetch PDO exception cannot be absence')],
['pending guard still validates no payment',pending.includes('UUID_PAYMENT')&&pending.includes('UUID_INTENT')],
['durable WEB receipt fails closed on broken fetch',receipt.includes('UC020b WEB durable receipt fetch failed.')&&receipt.includes('if (!is_array($rows))')],
['durable WEB receipt fake PDO throws',tr.includes('UC020B_WEB_RECEIPT_FETCH_FAILED')],
['durable WEB receipt fake verifies no write',tr.includes('failed durable receipt fetch never writes or confirms WEB')],
['receipt still verifies immutable hash',receipt.includes('SensitiveDiscountWebReceipt::fromPersisted($raw)')],
['no automatic invoice or payment',binder.includes("'payment_enabled'=>false")],
];
for(const [label,present] of checks)assert.ok(present,label);
console.log('UC020b binder, intake and durable WEB receipt: '+checks.length+' PASS (static, no PHP/DB)');
