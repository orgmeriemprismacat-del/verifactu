'use strict';
const fs=require('node:fs');
const path=require('node:path');
const assert=require('node:assert/strict');
const root=path.resolve(__dirname,'..');
const read=name=>fs.readFileSync(path.join(root,'database','maintenance',name),'utf8');
const preflight=read('2026_11_17_uc020b_125400_web_preflight_readonly.sql');
const sif=read('2026_11_17_uc020b_125400_sif_preflight_readonly.sql');
const repair=read('2026_11_17_uc020b_125400_quarantine_manual.sql');
const writer=fs.readFileSync(path.join(root,'app','inc','UC020bPendingEnrollmentWriter.php'),'utf8');
const writerTest=fs.readFileSync(path.join(root,'tests','uc020b_pending_enrollment_writer_fakepdo.php'),'utf8');
let pass=0;
function check(condition,label){assert.ok(condition,label);pass++;}

check(preflight.includes('web_dev.uc020b_pending_enrollment_request'),'WEB original receipt read');
check(preflight.includes('web_dev.inscripcions'),'WEB academic row read');
check(preflight.includes("r.ID_INSC = 125400"),'fixed incident ID');
check(sif.includes('sif_dev.commercial_operation'),'SIF operation check present');
check(sif.includes('sif_dev.commercial_operation_party'),'SIF beneficiary scope checked');
for(const table of ['uc020b_web_projection_receipt','uc020b_document_ready_notification','uc107_enrollment_receipt','course_enrollment_attempt_journal'])
  check(preflight.includes('web_dev.'+table),'WEB dependent table '+table+' read');
check(!/\b(?:INSERT|UPDATE|DELETE|ALTER|DROP|TRUNCATE)\s+(?:INTO|FROM|TABLE)\b/i.test(preflight+sif),'both preflights read only');

check(!preflight.includes('sif_dev.') && !sif.includes('web_dev.'),'preflights remain host-local');
check(repair.includes('SET @uc020b_sif_verified := 0;'),'unsafe repair disabled by default');
check(repair.includes("SET @uc020b_operator := '';"),'human attestation not inferred');
check(repair.includes("SET @uc020b_target := 125400;"),'repair scoped to one ID');
check(repair.includes("SET @uc020b_created := '2026-11-17 00:00:27';"),'original created timestamp bound');
check(repair.includes("DATABASE()='web_dev'"),'wrong DB cannot delete');
check(repair.includes('GET_LOCK(@uc020b_academic,5)'),'academic lock acquired');
check(repair.includes('RELEASE_LOCK(@uc020b_academic)'),'academic lock released');
check(repair.includes('START TRANSACTION;')&&repair.includes('COMMIT;'),'transaction used');
check(repair.includes('FOR UPDATE;'),'source receipt locked');
check(repair.indexOf('INSERT INTO web_dev.uc020b_orphan_receipt_quarantine')<repair.indexOf('DELETE r FROM web_dev.uc020b_pending_enrollment_request'),'archive before release');
check(repair.includes('AND @uc020b_copied=1'),'delete dependent on exactly one archived row');
check(repair.includes("AND a.STATUS='SNAPSHOT_ONLY'"),'archive state verified');
check(repair.includes("STATUS='QUARANTINED'"),'completed quarantine audit marker');
for(const t of ['inscripcions','uc020b_web_projection_receipt','uc020b_document_ready_notification','uc107_enrollment_receipt','course_enrollment_attempt_journal']){
  const re=new RegExp('NOT EXISTS \\(SELECT 1 FROM web_dev\\.'+t+'\\b','g');
  check((repair.match(re)||[]).length===2,'rechecked absent '+t+' on snapshot and delete');
}
check(!/\b(?:DELETE|UPDATE|INSERT)\s+(?:FROM|INTO)?\s*(?:sif_dev\.|web_dev\.inscripcions|web_dev\.idpag_sequence)/i.test(repair),'never alters SIF, WEB enrollments or sequence');
check(repair.includes('IF(@uc020b_locked=1'),'lock released only if held');
check(writer.includes("('inscripcions','uc020b_pending_enrollment_request','uc020b_orphan_receipt_quarantine')"),
  'optional archive metadata validated without requiring DDL for older DEV environments');
check(writer.includes("UC020B_PENDING_ARCHIVED_REQUEST_CONFLICT',409"),
  'replaying a quarantined request is an explicit conflict');
check(writer.includes("SELECT ID_INSC FROM uc020b_orphan_receipt_quarantine WHERE REQUEST_HASH=? LIMIT 2 FOR UPDATE"),
  'private archive revalidated under lock');
check(writer.indexOf("SELECT ID_INSC FROM uc020b_orphan_receipt_quarantine") < writer.indexOf("$idpag=($this->reserveIdpag)()"),
  'archived replay is blocked before IDPAG allocation');
check(writerTest.includes('archived original request token cannot create a new enrollment'),
  'FakePDO regression refuses original token after quarantine');
check(writerTest.includes('new capability may enroll after orphan quarantine'),
  'FakePDO regression still admits a new request');

console.log('UC020b orphan quarantine SQL static contract: '+pass+' PASS / 0 FAIL');
