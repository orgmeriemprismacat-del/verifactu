'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC-087/107: contractual static tripwires for same-number academic collisions.
// Does not run native PHP, MySQL, payment or any identity-authenticity checks.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '..', '..');
const read = file => fs.readFileSync(sourcePath(path.join(root, file)), 'utf8');
const store = read('web/inc/Uc107MysqliEnrollmentMutexStore.php');
const course = read('web/ajax/enviarInscripcio.php');
const usoc = read('web/ajax/enviarInscripcioAfiliat.php');
const pack = read('web/ajax/enviarInscripcioPack.php');
const mutex = read('web/inc/Uc107EnrollmentMutex.php');
const batch = read('web/inc/Uc107EnrollmentBatchScope.php');
const receipt = read('web/inc/Uc107EnrollmentReceipt.php');
const guard = read('web/inc/Uc087StudentDocument.php');
const schema = read('web/inc/Uc087EnrollmentSchemaGuard.php');
const pay = read('web/pagina_confirmar_facturacio_automatic.php');
let passed = 0;
function check(label, condition) {
    assert.ok(condition, 'UC087 collision invariant broken: ' + label);
    passed++;
    console.log('PASS UC087 academic collision: ' + label);
}
check('same old shared academic mutex key',
    mutex.includes("[$databaseScope, $normalized['dni'], $normalized['curs'], $normalized['any'], $normalized['mes']]"));
check('legacy store query is preserved without a typed document',
    store.includes("SELECT ID FROM inscripcions WHERE DNI=? AND CURS=? AND ANY=? AND MES=?"));
check('typed student identity optional for legacy callers',
    store.includes('private ?array $student = null'));
check('typed lookup cannot drop course, year or edition',
    store.includes('WHERE DNI=? AND CURS=? AND ANY=? AND MES=?'));
check('typed lookup uses locking read under same mysql connection',
    store.includes('SELECT TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT FROM inscripcions')
     && store.includes('LIMIT 2 FOR UPDATE') && store.includes('$this->db->prepare('));
check('mismatched document type detected',
    store.includes("hash_equals($declared['type'], $storedType)")
    && store.includes('UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION'));
check('mismatched issuing country detected',
    store.includes("hash_equals($declared['country'], $storedIssuer)"));
check('historical rows remain legacy duplicate matches',
    store.includes('$storedType === null && $storedIssuer === null) return;'));
check('partially classified rows fail closed',
    store.includes('!is_string($storedType) || !is_string($storedIssuer)'));
check('typed duplicate query cannot create an enrollment by itself',
    !store.includes('INSERT INTO inscripcions') && !store.includes('reserveIdPag('));
for (const [label, body] of [['CURS',course], ['USOC',usoc]]) {
    const acquire = body.indexOf('Uc107EnrollmentWriteScope::acquire(');
    const replay = body.indexOf('$uc107Attempt->begin(');
    const collision = body.indexOf('$uc107Store->hasMatchingEnrollment($uc107Identity)');
    const insert = body.indexOf('$insertBD = "INSERT INTO inscripcions');
    check(label + ' passes validated document into UC107 store',
        body.includes('new Uc107MysqliEnrollmentMutexStore($connexio->connexio, $uc087Student)'));
    check(label + ' checks collision after valid replay and before enrollment INSERT',
        acquire >= 0 && replay > acquire && collision > replay && insert > collision);
    check(label + ' preserves named lock ownership before collision read',
        body.slice(replay,collision).includes('$uc107Scope->assertOwned();'));
}
check('PACK passes validated document into the old batch mutex',
    pack.includes('new Uc107MysqliEnrollmentMutexStore($connexio->connexio, $uc087Student), $uc107Identities'));
check('PACK checks collision before receipts and idpag',
    pack.indexOf('Uc107EnrollmentBatchScope::begin(') < pack.indexOf('$uc107Batch->startReceipts(')
      && pack.indexOf('$uc107Batch->startReceipts(') < pack.indexOf('$idPag = $connexio->reserveIdPag();'));
check('UC107 receipt matching stays on the old academic key',
    receipt.includes('SELECT ID,IDPAG FROM inscripcions WHERE DNI=? AND CURS=? AND ANY=? AND MES=?'));
check('UC107 batch key stays unchanged',
    batch.includes('Uc107EnrollmentMutex::lockName(Uc107EnrollmentMutex::normalize($identity), $database)'));
check('no manual authenticity review or fiscal IDOtro enabling',
    ![course,usoc,pack,store,guard].some(s=>s.includes('PENDENT_VERIFICACIO'))
    && ![course,usoc,pack,store].some(s=>s.includes('SIF_UC087_IDOTRO_ISSUANCE_ENABLED')));
check('PAY does not infer Spanish NIF from a declared foreign passport',
    pay.includes("'PASSAPORT' => '03'") && pay.includes("'DOC_ID_ESTRANGER' => '04'")
      && pay.includes("'ALTRE_ACREDITATIU' => '06'"));
check('PAY preserves foreign document issuing country separately from domicile',
    pay.includes("$billing['id_country'] = $studentDocument['country']")
      && pay.includes("'DNI', 'NIE' => 'NIF'")
      && pay.includes('CourseBillingConfirmation::confirm('));
for (const [label, body] of [['CURS', course],['USOC',usoc],['PACK',pack]]) {
  const collision = body.lastIndexOf("UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION");
  const response = body.indexOf('no cal enviar cap còpia del document', collision);
  const code = body.indexOf('http_response_code(409)', collision);
  check(label + ' reports classified academic collision without manual verification',
     collision >= 0 && response > collision && code > collision && code < response);
}
check('schema preflight uses selected WEB schema on same MySQL connection',
    schema.includes('TABLE_SCHEMA=DATABASE()') && schema.includes('$db->prepare('));
check('schema preflight is strictly read-only and fails on missing columns',
    schema.includes('information_schema.COLUMNS')
      && schema.includes('UC087_WEB_SCHEMA_MIGRATION_REQUIRED')
      && !schema.includes('ALTER TABLE') && !schema.includes('INSERT INTO inscripcions'));
for (const [label, php] of [['CURS',course],['USOC',usoc],['PACK',pack]]) {
    const connected = php.indexOf('$connexio->connectarBD();');
    const check = php.indexOf('Uc087EnrollmentSchemaGuard::assertReady($connexio->connexio);');
    const lock = php.indexOf(label === 'PACK' ? 'Uc107EnrollmentBatchScope::begin('
                                                : 'Uc107EnrollmentWriteScope::acquire(');
    const reserve = php.indexOf('$connexio->reserveIdPag(');
    checkSchema(label, connected, check, lock, reserve);
}
function checkSchema(label, connected, schemaCheck, lock, reserve) {
    check(label + ' checks schema after connecting and before UC107 lock',
          connected >= 0 && schemaCheck > connected && lock > schemaCheck);
    check(label + ' checks schema before reserving IDPAG',
          schemaCheck >= 0 && reserve > schemaCheck);
}
console.log('UC087 academic collision static contract: '+passed+'/34 PASS (no PHP, DB, HTTP, Redsys or AEAT).');
