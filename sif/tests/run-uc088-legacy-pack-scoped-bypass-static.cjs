'use strict';
const fs = require('node:fs'), path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname,'../..');
const read = p=>fs.readFileSync(path.join(root,p),'utf8');
const intent=read('sif/src/Service/RedsysPackPaymentIntentService.php');
const confirm=read('sif/src/Service/PackBillingConfirmationPolicy.php');
const test=read('sif/tests/run-uc088-pack-old-intent-scoped-consent-rejection-no-db.php');
const fiscal=read('sif/src/Service/CourseBillingConfirmationPolicy.php');
let total=0;
function check(n,x){assert.ok(x,n);total++;console.log('PASS UC088 scope bypass: '+n);}
const keys=['recipient_payment_scope','confirmed_recipient_payment_scope','selected_inscription_ids','recipient_key'];
for(const key of keys){
 check('legacy confirmation rejects '+key,confirm.includes("'"+key+"'"));
 check('legacy intent root rejects '+key,intent.includes("'"+key+"'"));
 check('native regression for '+key,test.includes("'"+key+"'"));
}
check('confirmation fails before normalization',confirm.indexOf("array_key_exists($field, $raw)") < confirm.indexOf("CourseBillingConfirmationPolicy::normalize($raw)"));
check('intent root refuses before snapshot',intent.indexOf("array_key_exists($field, $input)") < intent.indexOf("$snapshot = $input['snapshot'] ?? null"));
check('snapshot flags before PACK read',intent.indexOf("self::assertNoUntrustedFiscalRecipients($snapshot)") < intent.indexOf("$pack = $snapshot['pack'] ?? null"));
check('nested item and inscription fields refused',intent.includes("[$item, $item['inscription'] ?? null]")&&intent.includes("array_key_exists($field, $member)"));
check('existing payer stays separate',fiscal.includes("'PAY_CHECKOUT_DECLARED'"));
check('current main fiscal recipient name 120',fiscal.includes("'name' => [2, 120]"));
check('legacy tests never connect PDO',test.includes("newInstanceWithoutConstructor()")&&test.includes("$db->queries !== 0"));
check('reject on 409 not silent acceptance',confirm.includes('Per-recipient PACK consent requires independent payment staging')&&intent.includes('PACK per-recipient payment requires separate SIF intent staging'));
check('recipient-specific planner not wired into old intent',!intent.includes("PackRecipientScopedPaymentConsentPolicy::bind("));
console.log('UC088 legacy PACK scoped bypass static: '+total+'/'+total+' PASS (not native PHP).');
