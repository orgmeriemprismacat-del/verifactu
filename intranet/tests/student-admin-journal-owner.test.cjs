const {readFileSync}=require('node:fs');
const {join}=require('node:path');
const assert=require('node:assert/strict');
const test=require('node:test');
const read=path=>readFileSync(join(__dirname,'../..',path),'utf8');

test('each intent uses one INTRA journal and its original evidence kind',()=>{
 const j=read('intranet/app/IntranetStudentAuditJournal.php');
 for(const [name,kind] of [['IntranetStudentEditAudit','GENERAL_V1'],['IntranetConsultaInformacioEdit','MODAL_V1'],['IntranetPaymentNoteAudit','PAYMENT_NOTE_V1']]){
  const source=read('intranet/app/'+name+'.php');
  assert.match(source,/IntranetStudentAuditJournal::open\(\)/);
  const writer=read('intranet/app/IntranetConsultaInformacioEdit.php').split('final class IntranetStudentAdminWebWriter')[1];
  assert.ok(writer.includes("'"+kind+"'") && writer.includes('journal->insert($kind,'));
  assert.match(source,/IntranetStudentAdminWebWriter::apply(?:Personal|Modal)\(/);
  assert.ok(source.includes("journal->finish('"+kind+"'"));
  assert.doesNotMatch(source,/INSERT INTO intra_(?:consulta_info_edit_audit|student_edit_audit|payment_note_audit)/);
 }
 assert.match(j,/SELECT GET_LOCK/);
 assert.match(j,/SELECT IS_USED_LOCK/);
 assert.match(j,/enrollment_id=\? AND outcome='UNKNOWN'/);
 assert.match(j,/WHERE audit_kind=\? AND request_key=\? AND outcome='UNKNOWN'/);
 assert.match(j,/SIF_LEGACY_INTRANET_DB/);
 assert.doesNotMatch(j,/INTRA_STUDENT_AUDIT_DB|CONFIG_NOT_INDEPENDENT/);
 assert.match(j,/SET SESSION TRANSACTION READ WRITE/);
 assert.match(j,/developmentDatabase\(\): string \{return 'intra_dev';\}/);
 assert.match(j,/SELECT DATABASE\(\)/);
 assert.match(j,/autocommit\(true\)/);
});
test('terms are INTRA-owned and same-session atomic; no destructive migration',()=>{
 const ddl=read('intranet/database/migrations/2026_12_28_student_admin_journals_intra_dev.sql');
 const copy=read('intranet/database/maintenance/2026_12_28_student_admin_journals_copy_dev.sql');
 assert.match(ddl,/CREATE TABLE IF NOT EXISTS intra_dev.intra_student_edit_audit/);
 assert.match(ddl,/PRIMARY KEY \(audit_kind,request_key\)/);
 assert.match(ddl,/CREATE TABLE IF NOT EXISTS intra_dev.intra_course_terms/);
 assert.doesNotMatch(ddl,/\b(?:DROP|DELETE|TRUNCATE)\b/i);
 assert.ok(copy.split('\n').filter(l=>!l.startsWith('--')).every(l=>!/^\s*(INSERT|UPDATE|DELETE|DROP|TRUNCATE|COMMIT)/i.test(l)));
 for(const f of ['CourseTermsStorage','TransitionalCourseTerms','CourseTermsMailWorker']){
  const source=read('sif/src/Service/'+f+'.php');
  assert.match(source,/intra_dev\.intra_course_terms/);
  assert.doesNotMatch(source,/(?:FROM|JOIN|INTO|UPDATE) intra_course_terms\b/);
 }
 assert.match(read('sif/src/Service/CourseTermsStorage.php'),/inTransaction\(\)/);
 assert.match(read('intranet/app/IntranetCourseTermsHistory.php'),/new ConnexioIntranet\(\)/);
});
test('payment source and follow-up are independent readers, not cross-owner joins',()=>{
 const f=read('intranet/app/IntranetConsultaInformacioFields.php');
 const a=read('intranet/app/IntranetEnrollmentAcademicReader.php');
 const p=read('sif/src/Repository/EnrollmentPaymentMethodSearch.php');
 assert.match(a,/new ConnexioGestio\(\)/);
 assert.match(a,/rows\(\$gestio,\$fields::FOLLOWUP_SQL/);
 assert.match(f,/FROM suspesos s/);
 assert.match(a,/identityStillVerified/);
 assert.match(p,/\$db=\$history\(\)/);
 assert.match(p,/\$db===\$web/);
 assert.match(p,/legacy_facts_rels_snapshot/);
 assert.match(p,/Scope disappeared during/);
 assert.match(read('sif/public/api/students/economics.php'),/static fn\(\) => ConnectionFactory::makeLegacyHistory\(\$config\)/);
});
