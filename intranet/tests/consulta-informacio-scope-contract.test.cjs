const {readFileSync}=require('node:fs');
const {join}=require('node:path');
const assert=require('node:assert/strict');
const test=require('node:test');
const app=join(__dirname,'../app');
const fields=readFileSync(join(app,'IntranetConsultaInformacioFields.php'),'utf8');
const reader=readFileSync(join(app,'IntranetEnrollmentAcademicReader.php'),'utf8');
const mainRead=reader.slice(reader.indexOf('public static function read('),reader.indexOf('public static function readCancellationContext('));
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
  assert.match(fields,/NOT \(BINARY i\.DNI <=> BINARY \?\)/);
  assert.match(mainRead,/fields::FOLLOWUP_SQL/);
  assert.match(reader,/SEGUIMENT ACADÈMIC \(CURS I USUARI\)/);
});
test('dedicated candidate edits have a DEV gate and protect original technical observations',()=>{
  const edit=readFileSync(join(app,'IntranetConsultaInformacioEdit.php'),'utf8');
  assert.match(edit,/getenv\('SIF_ENV'\)==='development'/);
  assert.match(edit,/getenv\('INTRA_CONSULTA_INFO_EDIT_DEV'\)==='1'/);
  assert.match(edit,/Observacions originals protegides/);
  assert.match(edit,/sodium_crypto_aead_xchacha20poly1305_ietf_encrypt/);
  assert.match(edit,/INSERT INTO intra_consulta_info_edit_audit/);
  assert.match(edit,/UNKNOWN/);
  assert.match(edit,/BINARY i\.DNI=BINARY \?/);
  assert.match(edit,/'INSC CURS','GENERAT','USUARI','CERTIFICAT','OBS CERT'/);
});
