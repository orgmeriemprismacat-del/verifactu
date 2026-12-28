const {readFileSync}=require('node:fs');
const {join}=require('node:path');
const assert=require('node:assert/strict');
const test=require('node:test');
const app=join(__dirname,'../app');
const fields=readFileSync(join(app,'IntranetConsultaInformacioFields.php'),'utf8');
const reader=readFileSync(join(app,'IntranetEnrollmentAcademicReader.php'),'utf8');
const mainRead=reader.slice(reader.indexOf('public static function read('),reader.indexOf('private static function campusFingerprint('));
test('exact selected enrollment and reread after payment projection',()=>{
  assert.match(fields,/WHERE ID = \? AND BINARY DNI = BINARY \? LIMIT 2/);
  assert.match(mainRead,/\$fresh = self::rows\(\$web, \$enrollmentSql/);
  assert.ok(mainRead.indexOf('$payment($id, $dni)')<mainRead.indexOf('$fresh ='));
  assert.match(mainRead,/sameEnrollment\(\$e,\$fresh\[0\]\)/);
});
test('edition independent from tutor and no arbitrary first of multiple matches',()=>{
  assert.match(fields,/FROM curs c LEFT JOIN aula a/);
  assert.match(fields,/BINARY c\.ID_CURS=BINARY \?/);
  assert.match(mainRead,/count\(\$courses\) === 1/);
  assert.match(mainRead,/count\(\$journals\) === 1/);
  assert.match(fields,/SELECT DISTINCT p\.DNI,p\.NOM,p\.COGNOMS/);
});
test('personal Moodle links require enrollment or historical grade',()=>{
  assert.match(fields,/BINARY shortname=BINARY \?/);
  assert.match(fields,/BINARY username=BINARY \? AND deleted=0/);
  assert.match(fields,/mdl_user_enrolments/);
  assert.match(fields,/mdl_grade_grades/);
  assert.match(reader,/count\(self::rows\(\$moodle, IntranetConsultaInformacioFields::MOODLE_MEMBERSHIP_SQL/);
});
test('known and unknown states are separated and raw codes retained',()=>{
  assert.match(fields,/'2'=>'Estat 2: bloqueja canvi i baixa; significat exacte no acreditat'/);
  assert.match(fields,/no acredita emissió PDF/);
  assert.match(fields,/Valor original no interpretat/);
  assert.match(fields,/'X'=>'Estat X/);
});
test('optional personal fields use only known schema names and no inferred countries',()=>{
  assert.match(fields,/information_schema\.COLUMNS/);
  assert.match(fields,/TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT','PAIS_DOMICILI/);
  assert.match(fields,/NULL AS/);
  assert.match(reader,/'PAÍS DEL DOMICILI' => 'PAIS_DOMICILI'/);
  assert.doesNotMatch(fields,/\b(?:UPDATE|INSERT|DELETE|ALTER)\s+(?:inscripcions|TABLE|INTO|FROM)/i);
});
test('modal tab boundary and canonical same-origin detail route',()=>{
  assert.match(reader,/'DATA INSC' => 'DATA_INSC'/);
  assert.match(reader,/'NOM' => 'nom'/);
  assert.match(fields,/\/curs\/mostrar-curs\/\?/);
  assert.match(fields,/\$course\['ROOM'\].*\$e\['Grup'\]/);
  assert.doesNotMatch(fields,/https?:\/\//);
});
test('original academic follow-up is attributable to course and username only',()=>{
  assert.match(fields,/SELECT s\.seguiment FROM suspesos s/);
  assert.match(fields,/BINARY s\.codicurs=BINARY \? AND s\.usuari=\?/);
  assert.match(fields,/NOT \(BINARY DNI <=> BINARY \?\)/);
  assert.match(mainRead,/fields::FOLLOWUP_SQL/);
  assert.match(reader,/SEGUIMENT ACADÈMIC \(CURS I USUARI\)/);
});
test('dedicated candidate edits have a DEV gate and protect original technical observations',()=>{
  const edit=readFileSync(join(app,'IntranetConsultaInformacioEdit.php'),'utf8');
  assert.match(edit,/getenv\('SIF_ENV'\)==='development'/);
  assert.match(edit,/getenv\('INTRA_CONSULTA_INFO_EDIT_DEV'\)==='1'/);
  assert.match(edit,/Observacions originals protegides/);
  assert.match(edit,/sodium_crypto_aead_xchacha20poly1305_ietf_encrypt/);
  assert.match(edit,/journal->insert/);
  assert.match(edit,/UNKNOWN/);
  assert.match(edit,/BINARY i\.DNI=BINARY \?/);
  assert.match(edit,/'INSC CURS','GENERAT','USUARI','CERTIFICAT','OBS CERT'/);
});
test('controller routes only the enrolled modal to audited snapshot and write',()=>{
  const controller=readFileSync(join(app,'ajax/alumnes/consulta.php'),'utf8');
  const save=controller.slice(controller.indexOf("if ($action === 'personal_save')"),controller.indexOf("if ($action === 'add_note')"));
  const snapshot=controller.slice(controller.indexOf("if ($action === 'personal_fields')"),controller.indexOf("if ($action === 'enrollment_kind')"));
  assert.match(save,/\(\$input\['scope'\]\?\?null\)==='enrollment'/);
  assert.match(save,/\$auditedEnrollment\?\['scope','id','dni','changes','edit_token'\]:\['scope','id','dni','changes'\]/);
  assert.match(save,/IntranetConsultaInformacioEdit::save\(\$actor,\$id,\$dni,\$input\['changes'\],\$input\['edit_token'\]\)/);
  assert.match(save,/IntranetPaymentNoteAudit::save/);
  assert.match(save,/IntranetStudentPersonalEditor::save/);
  assert.match(snapshot,/requireEditPermission\(\$user\)/);
  assert.match(snapshot,/IntranetConsultaInformacioEdit::snapshot\(\$actor,\$id,\$dni\)/);
  assert.match(snapshot,/IntranetStudentPersonalEditor::snapshot/);
});
test('modal UI transports a token and makes grade correction a separate explicit choice',()=>{
  const js=readFileSync(join(__dirname,'../public/js/alumnes-mostrar-alumne.js'),'utf8');
  assert.match(js,/scope === 'enrollment' && Object\.prototype\.hasOwnProperty\.call\(response, 'edit_token'\)/);
  assert.match(js,/context\.scope === 'enrollment' && context\.editToken\) payload\.edit_token = context\.editToken/);
  assert.match(js,/No modifica el resultat/);
  assert.match(js,/Desa la correcció del resultat acadèmic separadament/);
  assert.match(js,/no reintentar sense revisar l’auditoria/);
  assert.match(reader,/'CERTIFICAT'=>'certificat_resultat'/);
});
test('certificate correction uses original grade rule, separate ACL and writer, exact unissued CAS',()=>{
  const cert=readFileSync(join(app,'IntranetConsultaInformacioCertificate.php'),'utf8');
  assert.match(cert,/CourseOutcomeAccess::actor\(true,true\)/);
  assert.match(cert,/CourseOutcomeWriter::enabled\(\)/);
  assert.match(cert,/CourseOutcomeReader::search/);
  assert.match(cert,/BINARY username=BINARY \? AND deleted=0/);
  assert.match(cert,/i\.GENERAT=0/);
  assert.match(cert,/i\.\x60OBS CERT\x60 IS NULL/);
  assert.match(cert,/i\.correu_curs_superat=0/);
  assert.match(cert,/dup\.ID IS NULL/);
  assert.match(cert,/CourseOutcomeReader::GUARD/);
  assert.match(cert,/INTRA_COURSE_OUTCOME_WRITE_DSN/);
  assert.match(cert,/@@server_uuid/);
  assert.doesNotMatch(cert,/SET\s+(?:i\.)?(?:GENERAT|\x60INSC CURS\x60|PERENNE|\x60OBS CERT\x60|IDPAG)\s*=/);
});
test('UNKNOWN journal blocks repeat and certificate proof is revalidated at save',()=>{
  const edit=readFileSync(join(app,'IntranetConsultaInformacioEdit.php'),'utf8');
  const save=edit.slice(edit.indexOf('public static function save('));
  assert.match(save,/SELECT GET_LOCK/);
  const journal=readFileSync(join(app,'IntranetStudentAuditJournal.php'),'utf8');
  assert.match(journal,/WHERE enrollment_id=\? AND outcome='UNKNOWN'/);
  assert.match(save,/journal->lock\(\$id\)/);
  assert.match(save,/IntranetConsultaInformacioCertificate::proposal\(\$conn,\$id,\$dni,\$row\)/);
  assert.match(save,/count\(\$changes\)!==1/);
  assert.ok(save.indexOf("journal->insert") < save.indexOf("$query->execute"));
  assert.match(save,/SELECT RELEASE_LOCK/);
});
test('postal #2063 policy mirror matches canonical source and only enrolled modal exposes the country',()=>{
  const canonical=readFileSync(join(__dirname,'../../web/app/inc/PostalAddressValidation.php'),'utf8');
  const mirror=readFileSync(join(app,'IntranetConsultaInformacioPostalPolicy.php'),'utf8');
  assert.equal(mirror,canonical.replace('final class PostalAddressValidation','final class IntranetConsultaInformacioPostalPolicy'));
  const postal=readFileSync(join(app,'IntranetConsultaInformacioPostal.php'),'utf8');
  assert.match(postal,/assertSchema\(\$db,'inscripcions'\)/);
  assert.match(postal,/BINARY DNI=BINARY \?/);
  assert.match(postal,/IntranetConsultaInformacioPostalPolicy::validate/);
  assert.match(postal,/BINARY CONVERT/);
  const province=readFileSync(join(app,'IntranetStudentProvince.php'),'utf8');
  assert.match(mainRead,/IntranetStudentProvince::read\(\$web,\$e\['PAIS_DOMICILI'\]\?\?null,\$e\['Codi_Postal'\]\?\?null,\$e\['Poblacio'\]\?\?null\)/);
  assert.match(province,/if \(!self::eligible\(\$country,\$postal,\$city\)\) return 'No acreditada'/);
  assert.match(province,/count\(\$matches\)!==1/);
  const js=readFileSync(join(__dirname,'../public/js/alumnes-mostrar-alumne.js'),'utf8');
  assert.match(js,/scope === 'enrollment' && key === 'pais_domicili' && !!context.editToken/);
});
test('operator audit inspection is CLI-only, authenticated, no write or automatic outcome resolution',()=>{
  const edit=readFileSync(join(app,'IntranetConsultaInformacioEdit.php'),'utf8');
  const review=edit.slice(edit.indexOf('public static function review('),edit.indexOf('private static function connect('));
  assert.match(review,/PHP_SAPI!=='cli'/);
  assert.match(review,/self::openEnvelope/);
  assert.match(review,/MATCHES_AFTER/);
  assert.doesNotMatch(review,/UPDATE |INSERT |DELETE /);
  const cli=readFileSync(join(__dirname,'../bin/consulta-informacio-audit-review.php'),'utf8');
  assert.match(cli,/PHP_SAPI!=='cli'/);
  assert.doesNotMatch(cli,/\['dni'\]|\['changes'\]/);
});

test('personal links and academic follow-up are withheld if another DNI shares the exact edition account',()=>{
  assert.match(fields,/CAMPUS_IDENTITY_CONFLICT_SQL = 'SELECT ID FROM inscripcions/);
  assert.match(fields,/BINARY Grup=BINARY \? AND NOT \(BINARY DNI <=> BINARY \?\) LIMIT 1/);
  assert.match(mainRead,/campusIdentityVerified\(\$web,\$e,\$dni\)/);
  assert.match(mainRead,/campusIdentityVerified\(\$web,\$fresh\[0\],\$dni\)/);
  const campusRead=reader.slice(reader.indexOf('public static function readCampusLinks('),reader.indexOf('private static function campusIdentityVerified('));
  assert.match(campusRead,/restrictCampus\(\$campus,\s*\$verified && self::campusIdentityVerified\(\$web,\$fresh\[0\],\$dni\)/);
  assert.doesNotMatch(mainRead,/self::readCampus\(/);
  assert.match(campusRead,/hash_equals\(self::campusFingerprint\(\$fresh\[0\]\),\$fingerprint\)/);
  assert.match(mainRead,/Seguiment acadèmic no atribuïble/);
  assert.match(fields,/unset\(\$campus\['user_id'\]\)/);
});
test('editor token binds exact personal snapshot and rechecks postal tuple before display',()=>{
  const edit=readFileSync(join(app,'IntranetConsultaInformacioEdit.php'),'utf8');
  assert.match(edit,/WHERE i.ID=\? AND BINARY i.DNI=BINARY \? LIMIT 2/);
  assert.match(edit,/matchesPersonalSnapshot\(\$data,\$personal\)/);
  assert.match(edit,/\$personal!==self::personalValues/);
  assert.match(edit,/\$postal!==IntranetConsultaInformacioPostal::read/);
  assert.match(edit,/json_encode\(\[\$actor,\$dni,\$row,\$postal,\$personal,\$humanNotesAvailable,\$certificateMailAvailable\]/);
  assert.match(edit,/hash_equals\(self::anchor\(\$row,\$dni,\$actor,\$postal,\$personal,\$humanNotesAvailable,\$certificateMailAvailable\),\$token\)/);
});
test('only modal dates distinguish missing, zero and impossible historical values',()=>{
  assert.match(fields,/No consta \(NULL\)/);
  assert.match(fields,/No consta \(data zero\)/);
  assert.match(fields,/checkdate\(/);
  assert.match(fields,/Data original no vàlida/);
  const render=reader.slice(reader.indexOf('public static function render(array'));
  assert.match(render,/IntranetConsultaInformacioFields::dateLabel/);
});

test('group totals keep legacy 0/1 and match exact enrollment codes',()=>{
  const count=fields.slice(fields.indexOf('public const GROUP_COUNT_SQL'),fields.indexOf('public const COURSE_SQL'));
  assert.ok(count.includes("INSC CURS` IN ('0','1')"));
  for (const column of ['MES','CURS','Grup']) assert.ok(count.includes('BINARY '+column+'=BINARY ?'));
  assert.equal(count.split('?').length-1,4);
  assert.ok(mainRead.includes("$fields::GROUP_COUNT_SQL, 'isss'"));
  assert.ok(reader.includes("$count ?? 'Recompte no disponible'"));
  assert.ok(mainRead.includes('EDICIÓ AMBIGUA') && mainRead.includes('JORNADA AMBIGUA'));
});
