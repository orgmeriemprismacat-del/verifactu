'use strict';
/** DEC-UC088 persisted worker single-recipient guard static contract. */
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const worker=read('sif/src/Service/SharedSingleRecipientWorkerBoundary.php');
const bridge=read('sif/src/Service/SharedReceiptWorkerBridge.php');
const test=read('sif/tests/run-uc088-worker-single-recipient-boundary-no-db.php');
const ingress=read('sif/src/Service/RedsysPackPaymentIntentService.php');
let passed=0;const check=(n,c)=>{assert.ok(c,'UC088 frozen worker: '+n);passed++;console.log('PASS UC088 worker: '+n);};
check('worker invoked on frozen intent before invoice',
  bridge.includes('SharedSingleRecipientWorkerBoundary::assertSupported(') &&
  bridge.indexOf('SharedSingleRecipientWorkerBoundary::assertSupported(') < bridge.indexOf("if (array_key_exists('confirmed_billing'"));
check('new recipient scope rejected at root',worker.includes("'recipient_payment_scope'")&&worker.includes("'confirmed_recipient_payment_scope'"));
check('explicit selected ids forbidden before executor exists',worker.includes("'selected_inscription_ids'"));
check('raw recipient_key selector forbidden',worker.includes("'recipient_key'"));
check('fiscal recipient list forbidden',worker.includes("'fiscal_recipients'"));
check('top-level presence uses array_key_exists (including null)',worker.includes('array_key_exists($key, $snapshot)'));
check('nested fiscal scope enforced',worker.includes('array_key_exists($key, $scope)'));
check('per-item and nested inscription fields enforced',worker.includes('foreach ($itemFiscalFields as $key)'));
check('item fields include all scoped bypass keys',[
 "'recipient_payment_scope'","'confirmed_recipient_payment_scope'",
 "'selected_inscription_ids'","'fiscal_recipients'"].every(x=>worker.includes(x)));
check('null item list not silently absent',worker.includes("array_key_exists('items', $snapshot)"));
check('invalid item entry is a validation exception',worker.includes("throw SifException::validation('Invalid frozen shared receipt item')"));
check('fiscal worker semantics updated to separate charges',
  worker.includes('independent bank CHARGEs/UUID_PAYMENT') && worker.includes('Different fiscal recipients require separate reconciled bank CHARGEs'));
check('synthetic runner keeps legacy PACK and GRUP positive',
  test.includes('existing single-receiver PACK unchanged')&&test.includes('existing single-receiver GRUP unchanged'));
check('synthetic runner includes all 4 locations',
  ['frozen root selected payment','frozen nested selected payment','frozen item selected payment','frozen inscription selected payment'].every(x=>test.includes(x)));
check('synthetic runner covers null item list',test.includes('frozen null items cannot bypass inspection'));
check('intent ingress already blocks per-slice fields',ingress.includes("'recipient_payment_scope'")&&ingress.includes("self::assertNoUntrustedFiscalRecipients($snapshot)"));
check('guard is pure and cannot issue/charge',!/->prepare\(|curl_exec\(|INSERT INTO|UPDATE payment_transaction|->commit\(/.test(worker));
console.log('UC088 worker frozen scoped-receiver static: '+passed+'/'+passed+' PASS (native PHP deferred).');
