const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
const api = read('sif/public/api/debt-claims/manage.php');
const worker = read('sif/src/Service/DebtClaimReminderDeliveryWorker.php');
const source = read('sif/src/Service/DebtClaimReminderSource.php');
const client = read('intranet/app/SifInternalApiClient.php');
const renderer = read('intranet/app/IntranetDebtClaimReminderMail.php');
const order = (text,...terms) => {
  let prev = -1;
  for (const term of terms) {
    const next = text.indexOf(term,prev+1);
    assert(next > prev, 'Missing/out-of-order contract: '+term);
    prev = next;
  }
};
order(api,'http_response_code(503);','return;','->authenticate(','Debt claim lifecycle is disabled',
  "if ($action === 'deliver_reminder')",'->assertReminderDeliveryAccess($actor)','new DebtClaimReminderDeliveryWorker','->process($actor');
assert(api.includes("['claim_delivery','complete_delivery','complete_notice']"));
assert(api.includes('Use the dedicated UC012 reminder delivery or private reconciliation'));
order(client,'function deliverDebtClaimReminder','ClaimLegacyMutationGuard::assertAllowed',
  'SifAuthenticatedActor::fromUser','->requestTo(',"'action'=>'deliver_reminder'");
order(worker,'->assertReminderDeliveryAccess','->withScope','->previewCommitted','if ($this->transport===null)',
  '->claimNotificationDelivery','should_send','self::dispatch','->prepare(','->send(','->completeNotificationDelivery','->completeNotice');
order(worker,'private static function dispatch','\$message=\$prepare()',"'PRE_SEND_CONFLICT'",
  '\$ref=\$send(\$message)',"'AMBIGUOUS_REVIEW'","\$complete(true,'QA:'.\$ref,null)",'\$notice()');
order(source,"'sif_dev'","'web_dev'","'prisma:payment-otp:", "'sif:uc014:course:",'->beginTransaction()',
  'FROM inscripcions WHERE ID=?','payerIdentity($id,$entity)','->evaluate(','payment_access_contact',
  'CoursePayerEvents::latest','->noticeInvitation','CoursePayerInvitation::issue');
assert(renderer.includes("validateEnvelope(\$row,\$case,\$event,\$facts,'PENDING')"));
assert(renderer.includes("validateEnvelope(\$row,\$case,\$event,\$facts,\$acceptedCopy?'SENT':'SENDING',\$acceptedCopy)"));
assert(renderer.includes("require_once __DIR__.'/Template.php'"));
console.log('PASS UC012 signed-route, lifecycle ordering, source and preview contracts');
