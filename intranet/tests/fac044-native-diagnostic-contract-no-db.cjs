// Static transport contract; this does not execute PHP, MySQL or DEV.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const read=p=>fs.readFileSync(__dirname+'/'+p,'utf8');
const producer=read('../../sif/src/Service/EnrollmentCancellationApprovalProducer.php');
const pay=read('../../sif/public/api/enrollment-cancellations/manage.php');
const intra=read('../app/IntranetCancellationCommand.php');
const browser=read('../public/js/baixa-curs.js');
const fixedCodes=s=>[...new Set([...s.matchAll(/'(FAC044_OPERATOR_[A-Z_]+)'/g)].map(m=>m[1]))].sort();
const auto=read('../../sif/src/Service/Fac044IndividualCancellationRectification.php');
const codes=fixedCodes(producer+auto);
assert.deepEqual(codes,[
    'FAC044_OPERATOR_AUTO_RECTIFICATION_CHANGED','FAC044_OPERATOR_AUTO_RECTIFICATION_REVIEW',
    'FAC044_OPERATOR_CLASSIFICATION_REQUIRED','FAC044_OPERATOR_FISCAL_AMOUNT','FAC044_OPERATOR_FISCAL_SCOPE',
    'FAC044_OPERATOR_FUNDS_REVIEW','FAC044_OPERATOR_RECEIPT_OCCUPIED','FAC044_OPERATOR_RECEIPT_SCOPE',
    'FAC044_OPERATOR_RECTIFICATION_REQUIRED','FAC044_OPERATOR_REFUND_DISPLAY_REVIEW',
    'FAC044_OPERATOR_RETENTION_MISMATCH','FAC044_OPERATOR_SNAPSHOT_CHANGED'
]);
const payBranch=pay.slice(pay.indexOf("} elseif (($action??null)==='apply_operator'"),pay.indexOf("} elseif(($action??null)==='apply_operator_course'"));
assert.deepEqual(fixedCodes(payBranch),codes);
assert.match(payBranch,/\$exception instanceof \\DomainException/);
assert.match(payBranch,/!\(\$hasCur010Context\?\?false\)/);
assert.match(payBranch,/JsonResponse::send\(\['ok'=>false,'error'=>\$reason,'reference'=>\$reference\],409\)/);
const intraBranch=intra.slice(intra.indexOf("if ($native && ($reply['_http_status']??null)===409"),intra.indexOf("self::ensure(($reply['_http_status']??null)===200 && ($reply['ok']??null)===true\n                && ($reply['request_id']??null)===$request"));
assert.deepEqual(fixedCodes(intraBranch),codes);
assert.match(intraBranch,/default=>null/);
assert.match(intraBranch,/self::ensure\(false,\$message,\$reply\['error'\]\)/);
assert.match(browser,/result\.textContent=applicationFailure\(xhr\)/);
// The ordinary return prerequisite is still a real fiscal decision.
assert.match(producer,/self::guard\(\$intent\['choice'\]==='KEEP'&&\$want===0,'FAC044_OPERATOR_RECTIFICATION_REQUIRED'\)/);
assert.match(producer,/self::guard\(count\(\$events\)===1,'FAC044_OPERATOR_CLASSIFICATION_REQUIRED'\)/);
assert.match(pay,/else .*Fac044IndividualCancellationRectification::run/);
assert.match(pay,/fiscal_intent_locked.*Fac044IndividualCancellationRectification::intentLocked/);
assert.match(producer,/Fac044IndividualCancellationRectification::assertAppliedBinding/);
assert.match(auto,/FiscalCorrectionCaseRuntime::make\(\$sif,\$config,true\)/);
assert.match(auto,/\$inspect\(\)===\$plan/);
assert.match(auto,/\$plan\['existing'\]===null&&\$previous!==null\s*\?\$runtime->renewUnexecutedIndividualCancellation\(\$fiscalActor,\$input,\$previous\['case_uuid'\]\)/);
assert.match(auto,/\['proposal'\]\['target_uc'\]\?\?null\)===\'UC-005\'/);
assert.match(auto,/lockTransitionalScope/);
assert.match(auto,/lockedIntent/);
assert.match(auto,/refundGrants/);
assert.match(auto,/InternalRectificationScopeResolver/);
assert.match(intra,/fiscal_intent_locked.*!==true/);
assert.match(pay,/\$individualPreparation&&\(\$preview\['state'\]\?\?null\)==='DECISION_REQUIRED'/);
assert.match(pay,/if\(!\$response\['fiscal_intent_locked'\]\)/);
assert.match(pay,/Fac044IndividualCancellationRectification::authorityFailure\(\$exception\)/);
assert.match(auto,/\$fiscalActor=self::fiscalAuthority\(\$config,\$actor,\$unexecuted\)/);
assert.match(intra,/self::withFiscalAuthority\(\$response\['review'\],\$case\)/);
assert.match(intra,/self::withFiscalAuthority\(\$review,\$preview\)/);
assert.match(intra,/\(\$reply\['_http_status'\]\?\?null\)===\$diagnostic\[0\]/);
assert.match(auto,/function documentPreflight\(PDO \$sif,array \$snapshot\)/);
assert.match(auto,/self::documentShape\(\$reader->findByUuid/);
assert.match(auto,/self::documentShape\(\$reader->findByUuid\(\$sif,\$uuid\),\$reader->findLines\(\$sif,\$uuid\),\$id,\$total\)==='READY'/);
assert.match(pay,/\$preview\['fiscal_auto_document'\]=\$document/);
assert.match(pay,/if\(!\$response\['fiscal_intent_locked'\]\)\{[\s\S]*?\$response\['fiscal_auto_document'\]=\$document/);
assert.match(intra,/\$review\['native_fiscal_check'\]=\$manual\?'REQUIRED':'SCOPE'/);
assert.match(browser,/review.fiscal_auto_document==='MANUAL_REVIEW'/);
console.log('PASS FAC044 closed native diagnostics, fiscal prerequisites and recovery transport (static)');
