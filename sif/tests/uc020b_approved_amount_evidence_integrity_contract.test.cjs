'use strict';
// UC-116 private evidence + REVIEW integrity before UC-020b approved money.
// Source test only; fakePDO PHP and physical DB are separate gates.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const code=fs.readFileSync(path.join(root,'src/Service/SensitiveDiscountApprovedAmountBinder.php'),'utf8');
const tests=fs.readFileSync(path.join(root,'tests/run-uc020b-approved-amount-fakepdo.php'),'utf8');
const journal=fs.readFileSync(path.join(root,'src/Service/SensitiveDiscountProjectionJournal.php'),'utf8');
const custody=fs.readFileSync(path.join(root,'src/Service/DiscountEvidenceReviewedCustody.php'),'utf8');
const flow=fs.readFileSync(path.join(root,'tests/run-uc020b-factory-flow-fakepdo.php'),'utf8');
const checks=[
 ['REVIEW locked with evidence id',code.includes('WORK_KIND,UUID_VALIDATION,UUID_EVIDENCE,STATUS,PAYLOAD_JSON,PAYLOAD_HASH')],
 ['REVIEW case id bound',code.includes("($works[0]['UUID_VALIDATION']??null)!==$uuidValidation")],
 ['REVIEW carries evidence id',code.includes("!is_string($works[0]['UUID_EVIDENCE']??null)")],
 ['SHA-256 REVIEW checked before evidence',code.indexOf('UC020b REVIEW journal integrity cannot be verified.')<code.indexOf('FROM discount_evidence WHERE')],
 ['evidence row locked',code.includes('FROM discount_evidence WHERE UUID_EVIDENCE=? FOR UPDATE')],
 ['binder checks reviewed custody',code.includes('DiscountEvidenceReviewedCustody::assertReviewed($db, $case, $evidence, $payload[\'content_hash\'])')],
 ['READY is allowed only without deletion markers',custody.includes("($evidence['STORAGE_STATUS'] ?? null) === 'READY'")&&custody.includes("$evidence['DELETED_AT']")&&custody.includes("$evidence['DELETION_PROOF_HASH']")],
 ['evidence remains RESTRICTED',custody.includes("($evidence['ACCESS_CLASSIFICATION'] ?? null) !== 'RESTRICTED'")],
 ['evidence content bound to REVIEW hash',custody.includes("hash_equals($expectedContentHash, $evidence['CONTENT_HASH'])")],
 ['no amount authorization until after custody',code.indexOf('DiscountEvidenceReviewedCustody::assertReviewed')<code.indexOf('($this->authorizePriceBinding)($actorId,$case,$op)')],
 ['journal shares the same custody policy',journal.includes('DiscountEvidenceReviewedCustody::assertReviewed')],
 ['deleted evidence requires completed physical erasure proof',custody.includes('DiscountEvidenceCheckoutProvenancePolicy::assertErasureProof')&&custody.includes("hash_equals((string)$erasure['PAYLOAD_HASH'], hash('sha256', $binding))")],
 ['real factory tests projection after verified erasure',flow.includes('projection recovers after verified erasure')&&flow.includes('content-binding')],
 ['fixture includes REVIEW evidence id',tests.includes("'UUID_EVIDENCE'=>$evidenceId")],
 ['fixture includes private READY document',tests.includes("'ACCESS_CLASSIFICATION'=>'RESTRICTED'")&&tests.includes("'STORAGE_STATUS'=>'READY'")],
 ['changed evidence hash tested',tests.includes('changed sealed evidence content blocks amount binding')],
 ['failed storage tested',tests.includes('failed evidence storage blocks amount binding')],
 ['relaxed access tested',tests.includes('unrestricted evidence blocks documentary binding')],
 ['deleted evidence tested',tests.includes('deleted evidence cannot back approved amount')],
 ['evidence ID swap tested',tests.includes('REVIEW linked to another evidence id cannot bind amount')],
 ['read outage tested 503',tests.includes('unavailable evidence SELECT is technical 503')],
 ['no automatically payable effect',code.includes("'payment_enabled'=>false")],
];
for(const [label,ok] of checks)assert.ok(ok,label);
console.log('UC020b approved amount private evidence integrity: '+checks.length+' PASS (static)');
