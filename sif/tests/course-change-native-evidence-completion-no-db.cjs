'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const read=p=>fs.readFileSync(path.resolve(__dirname,'../..',p),'utf8');
const cli=read('sif/scripts/course-change-original-evidence.php');
const runtime=read('sif/src/Service/TransitionalCourseChangeApprovedRuntime.php');
const context=read('sif/src/Service/TransitionalCourseChangeEvidenceContext.php');
const prep=read('sif/src/Service/TransitionalCourseChangePreparationPacket.php');
const fiscal=read('sif/src/Service/TransitionalCourseChangeFiscalProducer.php');
const driver=read('sif/src/Service/TransitionalCourseChangeDriver.php');
const worker=read('sif/private/course-change-worker.php');
const route=read('sif/public/api/course-changes/transitional-advance.php');
const process=read('sif/scripts/process-transitional-course-change.php');
// Normal scheduler uses the same native intake for all supported preparations.
assert.match(cli,/\$nativePreparation=\$argv\[1\]==='prepare-pending'/);
assert.match(cli,/elseif \(\$nativePreparation\) \{\s*uc071GenerateNative\(/);
assert.match(cli,/prepare-legacy-pending/);
assert.match(cli,/Runtime::publishPreparation\(\$fresh,\$record\)/);
assert.match(runtime,/TransitionalCourseChangePreparationPacket::assertCandidate\(\$candidate,\$a\)/);
assert.match(runtime,/\$a\['source_identity_sha256'\]\?\?null\)===\(\$candidate\['source_identity_sha256'\]\?\?null\)/);
// Native final evidence: sign first, then recapture and publish each verified
// record. A two-signature file alone is not the native execution authority.
assert.match(cli,/Context::assertSignedCandidate\(\$packet,\$a\);\s*\$native=uc071NativeFinal\(\$packet,\$a\);\s*\$fresh=uc071Capture/);
assert.match(cli,/UnpaidFiscal::assertFinal\(\$packet,\$a\);\s*\$native=uc071NativeFinal\(\$packet,\$a\);\s*\$fresh=uc071Capture/);
assert.match(cli,/Runtime::assertFinalPacket\(\$approval,\$native\);\s*\$digest=Approval::publish/);
assert.match(cli,/Runtime::publishFinal\(\$approval,\$native\)/);
assert.match(cli,/\$originalCurrent&&Runtime::finalIsCurrent\(\$original\['approval'\]\)/);
assert.match(runtime,/TransitionalCourseChangeUnpaidFiscalPacket::bind\(self::finalOriginal\(\$signed\),\$jobs\[0\]\)/);
assert.match(runtime,/self::verifyAt\(\$previous,\$key,\$preparation,max\(\$issued\)\)/);
assert.match(runtime,/assertOriginalNotWithdrawn\(\$key\)/);
// Native V2 only for the existing receipt and fiscal producer contract.
assert.match(prep,/\$native\?'PAID_COURSE_CHANGE_PREPARATION_V2':'PAID_COURSE_CHANGE_PREPARATION_V1'/);
assert.match(prep,/TransitionalCourseChangeEvidenceContext::nativeFiscalGroups\(\$p\)/);
assert.match(context,/function assertNativeFiscalCandidate/);
assert.match(context,/\$pair\['source_invoice'\]===\$lots\[\$lot\]/);
assert.match(context,/\$packet\['native_fiscal_intent'\]=true/);
assert.match(cli,/Runtime::publishNativeFiscal\(\$fresh,\$record\)/);
assert.match(runtime,/TransitionalCourseChangeEvidenceContext::assertNativeFiscalCandidate\(\$candidate,\$docs\['APPROVAL'\]\['proof'\]\)/);
assert.match(context,/\$nativeHistorical!==null/);
assert.match(fiscal,/function renewalContext\(/);
assert.match(fiscal,/TransitionalCourseChangeEventBinding::assertLocked\(\$sif,\$resolved\+\['event'=>\$event\]/);
assert.match(cli,/Runtime::renewNativeFiscal\(\$a,\$record\)/);
// Native fiscal NEW is private; the authenticated runtime only recovers.
assert.match(driver,/public function advanceApprovedRecovery\(/);
assert.match(driver,/if\(\$recoveryOnly&&\$mode==='NEW'\) return \['status'=>'AWAITING_EVIDENCE'\]/);
assert.ok(driver.indexOf("if($recoveryOnly&&$mode==='NEW')")<driver.indexOf('SET sif_attempted_at=NOW()'));
assert.match(worker,/return \$run\(\$proof,\$runtime\)/);
assert.match(route,/\$driver->advanceApprovedRecovery\(/);
assert.match(route,/if\(\$nativeFiscal&&\$native===null\)return \['status'=>'AWAITING_EVIDENCE'\]/);
assert.match(process,/uc071ProcessApproved\('--new',\$work\['key'\],\$cfg,true\)/);
assert.match(process,/if\(\$nativeOnly&&!array_key_exists\('fiscal_issue_plan',\$a\)\)return \['status'=>'SKIPPED'\]/);
assert.doesNotMatch(cli,/openssl_sign\(|\bputenv\(/);
console.log('PASS native PREPARE + final publisher, native V2 group/renewal and recovery-only routing (source-only)');
