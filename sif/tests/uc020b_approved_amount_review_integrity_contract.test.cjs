'use strict';
// Regression contract for UC-116 REVIEW -> UC-020b approved amount.
// No PHP execution, DB, payment, notification or fiscal effects here.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.resolve(__dirname,'..');
const binder=fs.readFileSync(path.join(root,'src/Service/SensitiveDiscountApprovedAmountBinder.php'),'utf8');
const test=fs.readFileSync(path.join(root,'tests/run-uc020b-approved-amount-fakepdo.php'),'utf8');
const journal=fs.readFileSync(path.join(root,'src/Service/SensitiveDiscountProjectionJournal.php'),'utf8');
const checks=[
 ['locked UC116 REVIEW carries hash',binder.includes('SELECT WORK_KIND,UUID_VALIDATION,UUID_EVIDENCE,STATUS,PAYLOAD_JSON,PAYLOAD_HASH FROM discount_evidence_work')],
 ['no detached proof',binder.includes('WORK_KIND=\'REVIEW\' LIMIT 2 FOR UPDATE')],
 ['review must be manually approved',binder.includes("($payload['decision']??null)!=='APPROVED'")],
 ['reviewer must equal validated actor',binder.includes("($payload['actor']??null)!==(string)$case['VALIDATED_BY']")],
 ['evidence hash is 64-char lowercase SHA',binder.includes("preg_match('/^[a-f0-9]{64}$/D',$payload['content_hash'])!==1")],
 ['canonical payload includes actor and content SHA',binder.includes("'actor'=>$payload['actor']")&&binder.includes("'content_hash'=>$payload['content_hash']")],
 ['canonical encoded hash checked',binder.includes("hash_equals($works[0]['PAYLOAD_HASH'],hash('sha256',$reviewCanonical))")],
 ['bad proof gives conflict',binder.includes('UC020b REVIEW journal integrity cannot be verified.')],
 ['price decision is after proof',binder.indexOf('UC020b REVIEW journal integrity cannot be verified.')<binder.indexOf('($this->authorizePriceBinding)($actorId,$case,$op)')],
 ['fake REVIEW uses six-field canonical JSON',test.includes("'actor'=>'secretary'")&&test.includes("'content_hash'=>str_repeat('c',64)")],
 ['fake has persisted payload digest',test.includes("'PAYLOAD_HASH'=>hash('sha256',$json)")],
 ['tampered REVIEW digest tested',test.includes('tampered REVIEW hash never binds commercial amount')],
 ['noncanonical digest tested',test.includes('noncanonical REVIEW hash rejected')],
 ['reviewer switch tested',test.includes('different REVIEW actor cannot inherit approval')],
 ['document digest replacement tested',test.includes('replaced documentary evidence hash cannot inherit approval')],
 ['safeguard matches journal owner',journal.includes("'actor'=>$p['actor']")&&journal.includes("'content_hash'=>$p['content_hash']")],
 ['not a price or payment mutation',binder.includes("'payment_enabled'=>false")],
];
for(const [name,ok] of checks)assert.ok(ok,name);
console.log('UC020b approved amount REVIEW integrity source: '+checks.length+' PASS (static only)');
