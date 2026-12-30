// Offline guard contract; no MySQL or SMTP execution.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.join(__dirname, '../..');
const web = fs.readFileSync(path.join(root,'web/database/diagnostics/UC107_DEV_PRECOMMIT_SMTP_RECONCILE.sql'),'utf8');
const pay = fs.readFileSync(path.join(root,'sif/database/diagnostics/UC107_DEV_PRECOMMIT_SMTP_PAY_READ_ONLY.sql'),'utf8');
const bare = s => s.replace(/^--.*$/gm,'');
const w=bare(web), p=bare(pay);
assert.equal((w.match(/^UPDATE\s/gm)||[]).length,1);
assert.ok(/^UPDATE web_dev\.uc107_enrollment_receipt r$/m.test(w));
assert.ok(!/^\s*(DELETE|INSERT|REPLACE|ALTER|DROP|TRUNCATE|CREATE)\s/im.test(w));
assert.ok(!/^\s*(UPDATE|DELETE|INSERT|REPLACE|ALTER|DROP|TRUNCATE|CREATE)\s/im.test(p));
for(const guard of [
  '@receipt=NULL, @attempt=NULL, @reserved=NULL',
  '@qa_only_confirmed=0, @pay_absent_confirmed=0',
  '@original_attempt_correlated=0',
  '@original_committed=NULL',
  'r.ACADEMIC_KEY=@academic AND r.ACADEMIC_KEY=@expected_academic',
  'GET_LOCK(@academic,0)',
  'IS_USED_LOCK(@academic)=CONNECTION_ID()',
  "DATABASE()='web_dev' AND @@autocommit=1 AND @held=1",
  "@original_committed=0",
  '@qa_only_confirmed=1 AND @pay_absent_confirmed=1 AND @original_attempt_correlated=1',
  'r.REQUEST_HASH=@receipt AND j.ATTEMPT_ID=@attempt',
  'r.IDPAG=@reserved AND r.IDPAG=@qa_copy_idpag',
  'r.ID_INSC IS NULL AND r.RETURN_TOKEN IS NULL AND r.RESOLUTION_JSON IS NULL',
  'sibling.REQUEST_HASH IS NULL AND other_j.ATTEMPT_ID IS NULL',
  'by_idpag.ID IS NULL AND by_academic.ID IS NULL',
  "j.STATE='REVIEW_REQUIRED'",
  "SET r.STATUS='RECONCILED_ABORTED'",
  "ENGINE='InnoDB')=3",
  "'reference',@original_log_ref,'stage',@verified_stage",
  'RELEASE_LOCK(@academic)'
]) assert.ok(w.includes(guard), guard);
assert.ok(w.indexOf('SELECT r.REQUEST_HASH')<w.indexOf('UPDATE web_dev.'));
assert.ok(w.includes("CONVERT(by_academic.DNI USING utf8mb4) COLLATE utf8mb4_unicode_ci"));
assert.ok(p.includes("DATABASE()='sif_dev' AND CAST(@reserved AS CHAR) REGEXP"));
for(const table of ['redsys_payment_intent','redsys_notifications','redsys_callback_queue',
    'payment_transaction','fact_rels','course_payment_fiscal_link',
    'redsys_course_balance_lock','payment_link_source_block']) assert.ok(p.includes('sif_dev.'+table));
console.log('PASS private post-SMTP reconcile guard contract, no changes to payment or journal, PAY read-only');
