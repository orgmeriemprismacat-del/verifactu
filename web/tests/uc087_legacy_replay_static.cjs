'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Textual cutover invariants. Run in isolated V8 using exact source strings;
// no PHP/Node CLI, database or original-capability requests are executed.
function inspectLegacyReplayCutover(sources) {
  const checks = [];
  const check = (label, passed) => checks.push({label, passed: Boolean(passed)});
  const helper = sources['web/inc/Uc087EnrollmentDocumentInput.php'];
  check('legacy mode requires both classification keys to be absent',
    /return !array_key_exists\('tipus_document', \$request\)\s*&& !array_key_exists\('pais_emissor_document', \$request\);/.test(helper));
  check('present/empty/partial classification still uses canonical strict validation',
    /if \(!self::isLegacyReplayRequest\(\$request\)\)\s*\{\s*return Uc087StudentDocument::fromRequest\(\$request\);/.test(helper));
  check('untyped requests require a bounded nonempty ASCII document',
    helper.includes('!is_string($rawDocument)') && helper.includes("trim($rawDocument) === ''")
      && helper.includes('strlen(trim($rawDocument)) > 30')
      && helper.includes("preg_match('/[^\\x20-\\x7e]/', $rawDocument)"));
  check('untyped input cannot authorize a new enrollment',
    /if \(\$student === null\)\s*\{\s*throw new InvalidArgumentException\('UC087_DOCUMENT_FIELDS_REQUIRED', 422\);/.test(helper));
  for (const [channel, file] of [
    ['CURS', 'web/ajax/enviarInscripcio.php'],
    ['USOC', 'web/ajax/enviarInscripcioAfiliat.php']
  ]) {
    const source = sources[file];
    const replay = source.indexOf('$uc107Replay = $uc107Attempt->begin(');
    const originalReturn = source.indexOf('echo $uc107Replay;', replay);
    const gate = source.indexOf('Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($uc087Student);');
    check(channel + ' uses optional document input with unchanged raw legacy Text path',
      source.includes('Uc087EnrollmentDocumentInput::fromRequest($_POST)')
        && source.includes("new Text($uc087Student === null ? $_POST['dni'] : $uc087Student['number'])"));
    check(channel + ' returns the original replay before requiring typed new admission',
      replay >= 0 && originalReturn > replay && gate > originalReturn
        && source.slice(originalReturn, gate).includes('return;'));
    check(channel + ' binds original raw request to its existing private receipt',
      source.includes("$uc107Identity, '" + channel + "', $_POST")
        && !/\$_POST\[['"](?:tipus_document|pais_emissor_document)['"]\]\s*=/.test(source));
    for (const [label, operation] of [
      ['new receipt claim', '$uc107Attempt->start();'],
      ['journal', '$uc107Scope->startJournal();'],
      ['IDPAG', '$connexio->reserveIdPag();'],
      ['SMTP', 'new MailSMTPComvive('],
      ['INSERT', '$insertBD = "INSERT INTO inscripcions']
    ]) {
      check(channel + ' rejects untyped new input before ' + label,
        gate >= 0 && source.indexOf(operation) > gate);
    }
    const catchStart = source.lastIndexOf('catch(Throwable $e) {');
    const rejection = source.indexOf("$e->getMessage() === 'UC087_DOCUMENT_FIELDS_REQUIRED'", catchStart);
    const response = source.indexOf('http_response_code(422);', rejection);
    const generic = source.indexOf('if ($uc107Attempted) {', rejection);
    check(channel + ' releases scope and returns 422 before generic UC107 conflict handling',
      source.indexOf('$uc107Scope->release($e);', catchStart) < rejection
        && rejection > catchStart && response > rejection && generic > response);
  }
  const pack = sources['web/ajax/enviarInscripcioPack.php'];
  check('PACK old RH1 omission is restricted to both absent classification keys',
    /if \(Uc087EnrollmentDocumentInput::isLegacyReplayRequest\(\$request\)\)\s*\{\s*unset\(\$payload\['tipus_document'\], \$payload\['pais_emissor_document'\]\);/.test(pack));
  check('PACK typed payload still binds type and issuing country',
    pack.includes('$payload = PackEnrollmentRequestFingerprint::canonicalPayload($request);')
      && pack.includes("foreach (['tipus_document', 'pais_emissor_document'] as $field)")
      && pack.includes("throw new InvalidArgumentException('PACK_REQUEST_FIELD_INVALID', 422);"));
  const hashStart = pack.indexOf('function uc015PackRequestHash(');
  const hashEnd = pack.indexOf('function uc015PackConfirmationHash(', hashStart);
  const hash = pack.slice(hashStart, hashEnd);
  check('PACK legacy hash delegates only when both classification keys are absent',
    /if \(Uc087EnrollmentDocumentInput::isLegacyReplayRequest\(\$request\)\)\s*\{\s*return PackEnrollmentRequestFingerprint::hash\(\$request\);/.test(hash));
  check('PACK typed hash still encodes the full canonical typed payload',
    hash.includes('uc015PackRequestPayload($request),')
      && hash.includes('JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION')
      && hash.includes("return hash('sha256', $json);"));
  const requestReplay = pack.indexOf('if ($existingId !== null) {');
  const requestReturn = pack.indexOf('echo uc015PackConfirmationHash($existingId, $keyEncr);', requestReplay);
  const packGate = pack.indexOf('Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($uc087Student);');
  check('PACK proves original RH1 and returns before typed new-admission gate',
    requestReplay >= 0 && requestReturn > requestReplay && packGate > requestReturn
      && pack.slice(requestReplay, requestReturn).includes('hash_equals($existingHash, $requestHash)')
      && pack.slice(requestReturn, packGate).includes('return;'));
  check('PACK gate precedes new academic locks, receipt claims and all IDPAG/SMTP/INSERT effects',
    ['Uc107EnrollmentBatchScope::begin(', '$uc107Batch->startReceipts(', '$connexio->reserveIdPag();',
      'new MailSMTPComvive(', '$insertBD = "INSERT INTO inscripcions'].every(operation => pack.indexOf(operation) > packGate));
  check('PACK untyped new admission has a safe 422 branch without legacy rendering',
    /else if \(\$e instanceof InvalidArgumentException && \$e->getCode\(\) === 422\s*&& \$e->getMessage\(\) === 'UC087_DOCUMENT_FIELDS_REQUIRED'\) \{\s*http_response_code\(422\);\s*echo 'Error:/.test(pack));
  return checks;
}

function runLegacyReplayCutoverRegression(sources) {
  const checks = inspectLegacyReplayCutover(sources);
  for (const result of checks) {
    if (!result.passed) throw new Error('UC087 legacy replay invariant: ' + result.label);
  }
  const helper = 'web/inc/Uc087EnrollmentDocumentInput.php';
  const course = 'web/ajax/enviarInscripcio.php';
  const pack = 'web/ajax/enviarInscripcioPack.php';
  const mutations = [
    [helper, "&& !array_key_exists('pais_emissor_document', $request)", "|| !array_key_exists('pais_emissor_document', $request)"],
    [helper, "return Uc087StudentDocument::fromRequest($request);", 'return null;'],
    [helper, 'strlen(trim($rawDocument)) > 30', 'strlen(trim($rawDocument)) > 31'],
    [helper, "throw new InvalidArgumentException('UC087_DOCUMENT_FIELDS_REQUIRED', 422);", 'return;'],
    [course, 'Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($uc087Student);', ''],
    [course, "$uc107Identity, 'CURS', $_POST", "$uc107Identity, 'CURS', []"],
    [course, 'echo $uc107Replay;', ''],
    [pack, 'if (Uc087EnrollmentDocumentInput::isLegacyReplayRequest($request))', 'if (true)'],
    [pack, "['tipus_document', 'pais_emissor_document']", "['tipus_document']"],
    [pack, 'return PackEnrollmentRequestFingerprint::hash($request);', 'return "";'],
    [pack, 'uc015PackRequestPayload($request),', 'PackEnrollmentRequestFingerprint::canonicalPayload($request),'],
    [pack, 'Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($uc087Student);', ''],
    [pack, 'hash_equals($existingHash, $requestHash)', 'true']
  ];
  for (const [file, original, replacement] of mutations) {
    const changed = {...sources, [file]: sources[file].replace(original, replacement)};
    if (changed[file] === sources[file] || inspectLegacyReplayCutover(changed).every(check => check.passed)) {
      throw new Error('UC087 legacy replay static test missed mutation: ' + file + ': ' + original);
    }
  }
  return {checks: checks.length, mutations: mutations.length, passed: true};
}

if (typeof module !== 'undefined') {
  module.exports = {inspectLegacyReplayCutover, runLegacyReplayCutoverRegression};
}
if (typeof require !== 'undefined' && require.main === module) {
  const fs = require('node:fs');
  const path = require('node:path');
  const root = path.resolve(__dirname, '..', '..');
  const files = ['web/inc/Uc087EnrollmentDocumentInput.php', 'web/ajax/enviarInscripcio.php',
    'web/ajax/enviarInscripcioAfiliat.php', 'web/ajax/enviarInscripcioPack.php'];
  const sources = Object.fromEntries(files.map(file => [file, fs.readFileSync(sourcePath(path.join(root, file)), 'utf8')]));
  const result = runLegacyReplayCutoverRegression(sources);
  console.log('UC087 legacy replay cutover: ' + result.checks + ' source checks + '
    + result.mutations + ' rejected mutations PASS; no PHP/DB/HTTP/SMTP execution.');
}
