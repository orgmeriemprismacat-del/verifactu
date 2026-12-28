const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.join(__dirname,'../..');
const read=f=>fs.readFileSync(path.join(root,f),'utf8');

test('only administrative notice journal moves; no automatic migration or historical receipt reconstruction',()=>{
 const ddl=read('intranet/database/migrations/2026_12_28_course_change_notice_intra_dev.sql');
 const copy=read('intranet/database/maintenance/2026_12_28_course_change_notice_copy_dev.sql');
 const inventory=read('intranet/database/diagnostics/2026_12_28_intra_table_ownership_dev_readonly.sql');
 assert.match(ddl,/CREATE TABLE IF NOT EXISTS intra_dev\.intra_course_change_notice_2007/);
 assert.match(ddl,/scope_sha256.*NULL/);
 assert.match(ddl,/ENGINE=InnoDB/);
 assert.ok(copy.includes('BINARY d.progress <=> BINARY s.progress'));
 assert.ok(copy.includes('SELECT event_id,NULL,manifest,revision,progress,updated_at'));
 assert.doesNotMatch(copy.split('\n').filter(l=>!l.startsWith('--')).join('\n'),/\b(?:INSERT|UPDATE|DELETE|DROP|RENAME|ALTER|COMMIT|TRUNCATE)\b/i);
 for(const table of ['intra_course_change_2007','intra_course_change_request_2007','intra_course_cancellation_2008','intra_cur010_edition_admission','intra_cur010_specialist_academic'])
  assert.ok(inventory.includes(table));
 assert.match(inventory,/REVIEW_UNCLASSIFIED/);
});
test('all seven runtime notice consumers target INTRA; terminal uses same transaction and locked evidence',()=>{
 for(const f of ['intranet/app/IntranetCourseChangeNotice.php','intranet/app/IntranetCourseChangeCommand.php','intranet/app/IntranetCourseChangeUnpaidCompletion.php',
 'sif/src/Service/TransitionalCourseChangeNoticeCompletion.php','sif/src/Service/TransitionalCourseChangePaidRenewal.php',
 'sif/src/Service/TransitionalCourseChangeDriver.php','sif/src/Service/TransitionalCourseChangeUnpaidFiscalOwner.php']){
  const s=read(f);
  assert.match(s,/intra_dev\.intra_course_change_notice_2007/);
  assert.doesNotMatch(s,/(?:FROM|INTO|UPDATE) intra_course_change_notice_2007\b/);
 }
 for(const f of ['intranet/app/IntranetCourseChangeNotice.php','sif/src/Service/TransitionalCourseChangeNoticeCompletion.php']){
  const s=read(f);assert.match(s,/table_schema='intra_dev'.*ENGINE='InnoDB'/);
  assert.match(s,/NOT EXISTS \(SELECT 1 FROM information_schema.tables/);
  assert.match(s,/table_schema='web_dev' AND table_name='intra_course_change_notice_2007'/);
 }
 const terminal=read('sif/src/Service/TransitionalCourseChangeNoticeCompletion.php');
 assert.match(terminal,/intra_dev\.intra_course_change_notice_2007 WHERE event_id=\? FOR UPDATE/);
 const sender=read('intranet/app/IntranetCourseChangeNotice.php');
 assert.ok(sender.indexOf("self::assertStorage($db)")<sender.indexOf('$c=$readContext'));
 assert.ok(sender.indexOf("$stored[$id]='IN_FLIGHT'")<sender.indexOf('$receipt=$send('));
 assert.match(sender,/revision=\?/);
});
test('terms endpoint and worker reuse qualified existing connections without a second writer',()=>{
 const storage=read('sif/src/Service/CourseTermsStorage.php');
 const factory=read('sif/src/Database/ConnectionFactory.php');
 assert.match(storage,/ConnectionFactory::makeCourseTermsSessions/);
 assert.match(storage,/assertTopology\(\$web,\$intra\)/);
 assert.match(storage,/@@server_uuid/);
 assert.match(factory,/makeSharedDevSession\(\$config,'legacy_db','web_dev'\)/);
 assert.match(factory,/makeSharedDevSession\(\$config,'legacy_intranet_db','intra_dev'\)/);
 assert.match(factory,/requireStudentReadOnlySession\(\$intra\)/);
 assert.doesNotMatch(storage,/assertIndependent|assertDedicatedWebWriter/);
 const ini=read('sif/config/environments/development.runtime-secrets.example.ini');
 assert.doesNotMatch(ini,/SIF_COURSE_TERMS_WEB_WRITE_(?:USER|PASSWORD)/);
 for(const f of ['sif/src/Service/TransitionalCourseTerms.php','sif/src/Service/CourseTermsMailWorker.php']) assert.match(read(f),/CourseTermsStorage::assertStatement\(\$sql\)/);
 assert.match(storage,/SIF_COURSE_TERMS_DEV/);
 assert.match(storage,/table_schema='web_dev' AND table_name='intra_course_terms'/);
 assert.match(storage,/CROSS JOIN intra_dev\.intra_course_terms/);
 for(const f of ['sif/public/api/students/course-terms.php','sif/bin/course-terms-mail.php']){
  assert.match(read(f),/CourseTermsStorage::open\(\$config\)/);
  assert.doesNotMatch(read(f),/ConnectionFactory::makeLegacy\(\$config\)/);
 }
 assert.match(read('intranet/app/IntranetCourseTermsHistory.php'),/assertCutover\(\$web\)/);
});
