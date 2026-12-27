'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const read=f=>fs.readFileSync(path.join(__dirname,'../..',f),'utf8');
const js=read('intranet/public/js/alumnes-mostrar-alumne.js');
const ui=js.slice(js.indexOf('function mountGiftRightTransfer'),js.indexOf('function mountFreeWalletTransfer'));
const api=read('intranet/app/ajax/alumnes/consulta.php'),bridge=read('intranet/app/IntranetEnrollmentWalletReader.php');
const owner=read('sif/src/Service/PendingRefundRuntimeOwner.php'),route=read('sif/public/api/payments/pending-refunds.php');
const service=read('sif/src/Service/GiftRightTransfer.php'),reader=read('sif/src/Repository/GiftRedemptionEvidenceReader.php');
assert(ui.includes("call('gift_right_draft'")&&ui.includes("call('gift_right_preview'")&&ui.includes("call('gift_right_confirm'")&&ui.includes("call('gift_right_recover'"));
assert(ui.includes('window.confirm(')&&ui.includes('review_token:r.review_token')&&ui.includes('trackModalMutation(write(action,data))'));
assert(!/amount_cents|wallet_transfer_confirm/.test(ui));
assert(ui.includes('academicDetailVersion')&&ui.includes('box[0].isConnected'));
assert(api.includes("$postActions=array_merge($postActions,['gift_right_confirm','gift_right_recover'])"));
assert(api.includes("['id','dni','counterpart','request_id']"));
assert(bridge.includes('IntranetStudentConsultationAccess::requireEditPermission($user)')&&bridge.includes('PendingRefundInbox::writable($actor,$roles)'));
assert(route.includes('$giftRight?$owner->giftRightTransfer('));
// Both transaction boundaries must exclude exactly the same owner actions.
const txnStart=route.match(/if \(([^\n]+) && \(\$db->beginTransaction\(\)/);
const txnCommit=route.match(/if \(([^\n]+) && \(!\$db->inTransaction\(\) \|\| \$db->commit\(\)/);
assert(txnStart&&txnCommit,'FAC044 transaction boundaries must be explicit');
assert.equal(txnStart[1],txnCommit[1],'FAC044 start and commit must have identical ownership exclusions');
for(const owner of ['walletTransfer','walletMulti','usocInvoice','giftRight','giftStage'])
    assert(txnStart[1].split(' && ').includes('!
assert(owner.includes("GiftRightTransferJournal::append($sif,$scope,'PREPARED'"));
assert(owner.includes("GiftRightTransferJournal::append($sif,$actual['scope'],'ACKNOWLEDGED'"));
assert(owner.indexOf("GiftRightTransferJournal::append($sif,$scope,'PREPARED'")<owner.indexOf('GiftRightTransfer::project($web,$view)'));
assert(owner.includes('$this->fence->held($sif,$web,$baseline)'));
assert(service.includes('openssl_verify(')&&service.includes('FAC044_GIFT_RIGHT_APPROVAL_V1'));
assert(service.includes('HISTORICAL_WEB_STAGED')&&service.includes('AND HEX(CODI)=HEX(?) AND USAT=?'));
assert(!/INSERT INTO (factura|payment_transaction|enrollment_fund_movement|commercial_entitlement_event)/i.test(service));
assert(reader.includes('RIGHT_TRANSFERRED')&&reader.includes('RIGHT_MOVED')&&reader.includes("journal['pending']!==null"));
const deployment=JSON.parse(read('sif/config/pay-domain-deployment.json'));
for(const f of ['src/Service/GiftRightTransfer.php','src/Repository/GiftRightTransferJournal.php'])assert(deployment.sifFiles.includes(f));
console.log('Gift right transfer: separate V12 workflow, routing, ACL, shared lease, PREPARE/CAS/ACK, no cash writer PASS');

const stage=read('sif/src/Service/GiftRightCourseChange.php');
for(const a of ['draft','preview','confirm','recover']){
 assert(ui.includes("stageCall('gift_course_"+a+"'"));
 assert(api.includes("'gift_course_"+a+"'"));
}
assert(bridge.includes('function giftCourseChange(')&&bridge.includes("PendingRefundInbox::writable($actor,$roles)"));
assert(route.includes('$giftStage?$owner->giftCourseChange('));
assert.equal((route.match(/!\$giftRight && !\$giftStage &&/g)||[]).length,2);
assert(stage.includes("STAGE_GIFT_ACADEMIC_CHANGE")&&stage.includes("prisma_inscripcions_idpag_allocator"));
assert(stage.includes("INSERT INTO inscripcions")&&stage.includes("UPDATE inscripcions SET")&&stage.includes("INSERT INTO intra_course_change_2007"));
assert(owner.indexOf('GiftRightCourseChange::prepare($sif')<owner.indexOf('GiftRightCourseChange::publish($web'));
assert(owner.includes("GiftRightCourseChange::destination($web,$stage,$dni)"));
assert(!/INSERT INTO (factura|payment_transaction|enrollment_fund_movement|commercial_entitlement_event)/i.test(stage));
assert(deployment.sifFiles.includes('src/Service/GiftRightCourseChange.php'));
console.log('Native REGAL stage: UI routing, durable reservation, exact production DML and PAY deployment PASS');

const recovery=read('sif/src/Service/GiftRightAcademicRecovery.php');
const campus=read('intranet/app/IntranetGiftCourseChangeMoodle.php');
assert(recovery.includes("['INNODB','MYISAM']")&&recovery.includes('function ensureJob(')&&recovery.includes('function reserved('));
assert(owner.indexOf('GiftRightAcademicRecovery::ensureJob($web,$stage)')<owner.indexOf('GiftRightAcademicRecovery::publish($web,$stage,$source)'));
assert(owner.includes("'academic_plan_hash'=>")&&owner.includes("'status'=>'MOODLE_PENDING'"));
assert(bridge.includes("IntranetGiftCourseChangeMoodle::plan($id,$dni)")&&bridge.includes("IntranetGiftCourseChangeMoodle::finish("));
assert(campus.includes('finishVerified(')&&campus.includes('assertOtherCampusAbsent(')&&campus.includes('noShared('));
assert(campus.includes("self::digest($plan)===$r['academic_plan_hash']")&&campus.includes("phase='COMPLETE',paid_moodle=?"));
assert(!api.includes("'academic_plan'"),'browser cannot choose Moodle memberships');
assert(deployment.sifFiles.includes('src/Service/GiftRightAcademicRecovery.php'));
console.log('REGAL V2: real native Moodle, independent readback, mixed-engine durable recovery PASS');
+owner),owner+' owns its transaction');
assert(owner.includes("GiftRightTransferJournal::append($sif,$scope,'PREPARED'"));
assert(owner.includes("GiftRightTransferJournal::append($sif,$actual['scope'],'ACKNOWLEDGED'"));
assert(owner.indexOf("GiftRightTransferJournal::append($sif,$scope,'PREPARED'")<owner.indexOf('GiftRightTransfer::project($web,$view)'));
assert(owner.includes('$this->fence->held($sif,$web,$baseline)'));
assert(service.includes('openssl_verify(')&&service.includes('FAC044_GIFT_RIGHT_APPROVAL_V1'));
assert(service.includes('HISTORICAL_WEB_STAGED')&&service.includes('AND HEX(CODI)=HEX(?) AND USAT=?'));
assert(!/INSERT INTO (factura|payment_transaction|enrollment_fund_movement|commercial_entitlement_event)/i.test(service));
assert(reader.includes('RIGHT_TRANSFERRED')&&reader.includes('RIGHT_MOVED')&&reader.includes("journal['pending']!==null"));
const deployment=JSON.parse(read('sif/config/pay-domain-deployment.json'));
for(const f of ['src/Service/GiftRightTransfer.php','src/Repository/GiftRightTransferJournal.php'])assert(deployment.sifFiles.includes(f));
console.log('Gift right transfer: separate V12 workflow, routing, ACL, shared lease, PREPARE/CAS/ACK, no cash writer PASS');

const stage=read('sif/src/Service/GiftRightCourseChange.php');
for(const a of ['draft','preview','confirm','recover']){
 assert(ui.includes("stageCall('gift_course_"+a+"'"));
 assert(api.includes("'gift_course_"+a+"'"));
}
assert(bridge.includes('function giftCourseChange(')&&bridge.includes("PendingRefundInbox::writable($actor,$roles)"));
assert(route.includes('$giftStage?$owner->giftCourseChange('));
assert.equal((route.match(/!\$giftRight && !\$giftStage &&/g)||[]).length,2);
assert(stage.includes("STAGE_GIFT_ACADEMIC_CHANGE")&&stage.includes("prisma_inscripcions_idpag_allocator"));
assert(stage.includes("INSERT INTO inscripcions")&&stage.includes("UPDATE inscripcions SET")&&stage.includes("INSERT INTO intra_course_change_2007"));
assert(owner.indexOf('GiftRightCourseChange::prepare($sif')<owner.indexOf('GiftRightCourseChange::publish($web'));
assert(owner.includes("GiftRightCourseChange::destination($web,$stage,$dni)"));
assert(!/INSERT INTO (factura|payment_transaction|enrollment_fund_movement|commercial_entitlement_event)/i.test(stage));
assert(deployment.sifFiles.includes('src/Service/GiftRightCourseChange.php'));
console.log('Native REGAL stage: UI routing, durable reservation, exact production DML and PAY deployment PASS');

const recovery=read('sif/src/Service/GiftRightAcademicRecovery.php');
const campus=read('intranet/app/IntranetGiftCourseChangeMoodle.php');
assert(recovery.includes("['INNODB','MYISAM']")&&recovery.includes('function ensureJob(')&&recovery.includes('function reserved('));
assert(owner.indexOf('GiftRightAcademicRecovery::ensureJob($web,$stage)')<owner.indexOf('GiftRightAcademicRecovery::publish($web,$stage,$source)'));
assert(owner.includes("'academic_plan_hash'=>")&&owner.includes("'status'=>'MOODLE_PENDING'"));
assert(bridge.includes("IntranetGiftCourseChangeMoodle::plan($id,$dni)")&&bridge.includes("IntranetGiftCourseChangeMoodle::finish("));
assert(campus.includes('finishVerified(')&&campus.includes('assertOtherCampusAbsent(')&&campus.includes('noShared('));
assert(campus.includes("self::digest($plan)===$r['academic_plan_hash']")&&campus.includes("phase='COMPLETE',paid_moodle=?"));
assert(!api.includes("'academic_plan'"),'browser cannot choose Moodle memberships');
assert(deployment.sifFiles.includes('src/Service/GiftRightAcademicRecovery.php'));
console.log('REGAL V2: real native Moodle, independent readback, mixed-engine durable recovery PASS');
