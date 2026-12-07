'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Source wiring and isolated real browser functions only. Native PHP, MySQL,
// HTTP, SMTP and TALLER pricing/payment execution remain expressly deferred.
module.exports = function runTallerDocumentChecks(read, evaluate) {
  const php = read('web/ajax/enviarInscripcioTaller.php');
  const form = read('web/InscripcioTaller.php');
  const script = read('web/js1619773569/mostrarInscripcioTaller.min.js');
  const loader = read('web/pagina_inscripcio_taller.php');
  let checks = 0;
  function check(condition, label) {
    if (!condition) throw new Error('UC087 TALLER: ' + label);
    checks++;
  }
  const validation = php.indexOf('Uc087EnrollmentDocumentInput::fromRequest($_POST)');
  const connected = php.indexOf('$connexio->connectarBD();');
  const schema = php.indexOf('Uc087EnrollmentSchemaGuard::assertReady($connexio->connexio);');
  const acquire = php.indexOf('Uc107EnrollmentWriteScope::acquire(');
  const replay = php.indexOf('$uc107Attempt->begin(');
  const requireTyped = php.indexOf('Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($uc087Student);');
  const collision = php.indexOf('$uc107Store->hasMatchingEnrollment($uc107Identity)');
  const reserve = php.indexOf('$idPag = $connexio->reserveIdPag();');
  const insert = php.indexOf('$insertBD = "INSERT INTO inscripcions');
  const transaction = php.indexOf('$connexio->beginTransaction();');
  const complete = php.indexOf('$uc107Attempt->complete(');
  const commit = php.indexOf('$connexio->commitTransaction();');
  check(validation >= 0 && validation < connected, 'reject malformed document before DB access');
  check(connected < schema && schema < acquire && schema < reserve, 'schema precedes lock and IDPAG');
  check(acquire < replay && replay < collision && collision < reserve, 'private replay precedes fresh typed collision guard');
  check(replay < requireTyped && requireTyped < collision && php.includes("$uc087Student === null ? $_POST['dni'] : $uc087Student['number']"), 'original historical payload remains recovery-only, never a new enrollment');
  check(php.includes('new Uc107MysqliEnrollmentMutexStore($connexio->connexio, $uc087Student)'), 'same typed UC107 store');
  check(transaction < insert && insert < complete && complete < commit, 'typed INSERT and durable receipt share original transaction');
  const sql = php.slice(insert, php.indexOf('if ( $stmt=$connexio->prepare($insertBD) )', insert));
  const bind = php.slice(php.indexOf('$stmt->bind_param(', insert));
  const bindMatch = bind.match(/^\$stmt->bind_param\("([dsib]+)",([\s\S]*?)\);/);
  check(!!bindMatch, 'INSERT binding present');
  const columns = sql.match(/inscripcions \(([\s\S]*?)\)\s+VALUES/)[1].split(',').map(s => s.trim());
  const parameters = bindMatch[2].split(',').map(s => s.trim());
  check((sql.match(/\?/g) || []).length === parameters.length && parameters.length === bindMatch[1].length, 'placeholder/type/value counts match');
  for (const [column, value] of [['DNI','$documentacioBD'], ['TIPUS_DOCUMENT','$uc087StudentType'], ['PAIS_EMISSOR_DOCUMENT','$uc087Issuer']]) {
    const position = columns.indexOf(column) - 1; // DATA_INSC uses CURRENT_TIME.
    check(position >= 0 && parameters[position] === value && bindMatch[1][position] === 's', column + ' stored without numeric conversion');
  }
  check(php.includes("'TALLER', $_POST") && script.includes("capability.prepare('TALLER', {"), 'original capability channel and full request fingerprint');
  check(script.includes('tipus_document: tipusDocumentAlumne()') && script.includes("pais_emissor_document: $('#pais_emissor_document').val().trim().toUpperCase()"), 'classification enters capability-bound request');
  check(php.includes('UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION') && php.includes('no cal enviar cap còpia del document'), 'safe collision message without document-copy review');
  check(!php.includes('SIF_UC087_IDOTRO_ISSUANCE_ENABLED') && !php.includes('PENDENT_VERIFICACIO'), 'no new fiscal activation or authenticity state');
  check(form.includes('Uc087StudentDocument::issuerCountries()') && form.includes('data-uc087-issuer-countries='), 'shared academic issuer catalog rendered');
  check(loader.includes('?ver=pay-9-uc087-confirmation-ack'), 'new typed browser bundle cache version');
  evaluate(script, {}, true); // Parse complete real script without running it.
  check(true, 'full browser script parses');

  function section(start, end) {
    const first = script.indexOf(start), last = script.indexOf(end, first);
    check(first >= 0 && last > first, start + ' available');
    return script.slice(first, last);
  }
  const spanish = evaluate(section('function validarNifNieAlumne(numero, tipus) {', '\nfunction validarNif() {') + '\nvalidarNifNieAlumne;', {});
  for (const [number, type, valid] of [
    ['12345678Z','DNI',true], ['12345678A','DNI',false], ['12 345.678 z','DNI',true],
    ['X1234567L','NIE',true], ['Y1234567X','NIE',true], ['Z1234567R','NIE',true],
    ['X1234567A','NIE',false], ['Y1234567A','NIE',false], ['Z1234567A','NIE',false],
    ['X1234567L','DNI',false], ['12345678Z','NIE',false], ['W1234567R','NIE',false]
  ]) check((spanish(number,type) === '') === valid, type + ' format/control: ' + number);
  const foreign = section('function validarPass() {', '\nfunction validarPerfils() {');
  for (const [number,country,valid,catalog='ES FR DE GB US AX'] of [
    ['A1B','FR',true], ['A'.repeat(30),'FR',true], ['ab-1234','fr',true],
    ['AA.123/45','DE',true], ['AA 12345','FR',true], ['AA123','AX',true], ['AB','FR',false],
    ['A'.repeat(31),'FR',false], ['AB\u000B123','FR',false], ['AB_123','FR',false],
    ['AA123','',false], ['AA123','F1',false], ['AA123','ZZ',false],
    ['AA123','XX',false], ['AA123','QU',false], ['AA123','FR',false,'']
  ]) {
    const validate = evaluate(foreign + '\nvalidarPass;', {
      $: selector => ({val:()=>selector === '#pass' ? number : country, attr:()=>catalog}),
      validacioCampBuit: () => number === '' ? 'Camp obligatori' : '',
      mostrarError: () => {}, eliminarError: () => {}
    });
    check((validate() === '') === valid, 'foreign format/issuer: ' + JSON.stringify([number,country,catalog]));
  }
  const typeFunctions = section('function tipusDocumentAlumne() {', '\nfunction mostrarDocumentacio(id) {');
  for (const [label,type] of [['DNI / NIF','DNI'], ['NIE','NIE'], ['Passaport','PASSAPORT'], ["Document d'identitat estranger",'DOC_ID_ESTRANGER'], ['Altre document acreditatiu','ALTRE_ACREDITATIU']]) {
    const classify = evaluate(typeFunctions + '\ntipusDocumentAlumne;', {$:()=>({text:()=>label})});
    check(classify() === type, 'explicit type selection: ' + type);
  }
  return {checks, application_native_tests:'NOT_EXECUTED', environment_tests:'NOT_EXECUTED'};
};

if (typeof require !== 'undefined' && require.main === module) {
  const fs = require('node:fs'), path = require('node:path'), vm = require('node:vm');
  const root = path.resolve(__dirname, '..', '..');
  const result = module.exports(
    file => fs.readFileSync(sourcePath(path.join(root,file)),'utf8'),
    (code,context,parseOnly) => parseOnly ? new vm.Script(code) : vm.runInNewContext(code,context)
  );
  console.log(JSON.stringify(result));
}
