'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Source-only security contract; no native PHP/Node, DB, HTTP or SMTP.
// Native pure-helper fixture is uc087_legacy_student_account_no_db.php.
function inspectLegacyStudentAccount(sources) {
  const checks = [];
  const check = (label, passed) => checks.push({label, passed: Boolean(passed)});
  const helper = sources['web/inc/Uc087LegacyStudentAccount.php'];
  check('account storage range is signed INT and not a PHP/float range',
    helper.includes("private const MAX_SIGNED_INT = '2147483647';"));
  check('legacy mapping strips only non-digits before canonical decimal text',
    helper.includes("preg_replace('~[^0-9]+~', '', $document)")
      && helper.includes("ltrim($digits, '0')"));
  check('empty/allzero retains the preexisting zero sentinel',
    /if \(\$account === ''\)\s*\{[\s\S]*?return '0';/.test(helper));
  check('overflow comparison is lexical and refuses an unsupported username',
    helper.includes('strlen($account) > strlen(self::MAX_SIGNED_INT)')
      && helper.includes('strcmp($account, self::MAX_SIGNED_INT) > 0')
      && helper.includes("throw new InvalidArgumentException('UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE', 422)"));
  check('helper never introduces a numeric cast or floating conversion',
    !/\((?:int|float|double)\)|(?:floatval|intval)\(/.test(helper));
  check('metadata uses same selected WEB database and actual account column',
    helper.includes("TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'")
      && helper.includes("COLUMN_NAME='USUARI'") && helper.includes('$db->prepare('));
  check('metadata requires signed writable nonnullable INT',
    helper.includes("strtolower($column['type']) !== 'int'")
      && helper.includes("($column['nullable'] ?? null) !== 'NO'")
      && helper.includes("($column['extra'] ?? null) !== ''")
      && helper.includes("preg_match('/^int(?:\\\\([0-9]+\\\\))?$/D'"));
  check('metadata read distinguishes fetch errors and closes its statement',
    helper.includes('$stmt->fetch() !== true') && helper.includes('$stmt->fetch() !== null')
      && helper.includes('finally {') && helper.includes('$stmt->close();'));
  check('unexpected metadata failures become a safe storage exception',
    helper.includes('catch (Throwable $failure)')
      && helper.includes('Uc087LegacyStudentAccountStorageException(')
      && helper.includes("'UC087_LEGACY_STUDENT_ACCOUNT_STORAGE_UNAVAILABLE', 503"));
  const executableHelper = helper.replace(/\/\*[\s\S]*?\*\//g, '').replace(/\/\/[^\n]*/g, '');
  check('helper does not create accounts, write data, or enable flags',
    !/\b(?:INSERT|UPDATE|DELETE|ALTER|CREATE|DROP)\b/.test(executableHelper)
      && !/\b(?:putenv|MailSMTP|mysqli_real_connect)\b/.test(executableHelper));
  for (const [channel, file] of [
    ['CURS','web/ajax/enviarInscripcio.php'],
    ['USOC','web/ajax/enviarInscripcioAfiliat.php'],
    ['TALLER','web/ajax/enviarInscripcioTaller.php'],
    ['PACK','web/ajax/enviarInscripcioPack.php'],
  ]) {
    const source = sources[file];
    const proof = channel === 'PACK'
      ? 'echo uc015PackConfirmationHash($existingId, $keyEncr);' : 'echo $uc107Replay;';
    const replay = source.indexOf(proof);
    const typed = source.indexOf('Uc087EnrollmentDocumentInput::requireTypedForNewEnrollment($uc087Student);');
    const schema = source.indexOf('Uc087LegacyStudentAccount::assertStorageReady($connexio->connexio);');
    const derive = source.indexOf("$usuariBD = Uc087LegacyStudentAccount::fromDocument($uc087Student['number']);");
    check(channel + ' returns proven original replay before new account guards',
      replay >= 0 && typed > replay && schema > typed && derive > schema
      && source.slice(replay, typed).includes('return;'));
    for (const [effect, call] of [
      ['receipt claim', channel === 'PACK' ? '$uc107Batch->startReceipts(' : '$uc107Attempt->start();'],
      ['IDPAG', '$idPag = $connexio->reserveIdPag();'],
      ['SMTP', 'new MailSMTPComvive('],
      ['enrollment INSERT', '$insertBD = "INSERT INTO inscripcions'],
    ]) check(channel + ' validates account before ' + effect, derive >= 0 && source.indexOf(call) > derive);
    const insert = source.indexOf('$insertBD = "INSERT INTO inscripcions');
    const binding = Array.from(source.slice(insert).matchAll(/\$stmt->bind_param\("([dsib]+)",([\s\S]*?)\);/g))
      .find(match => match[2].includes('$usuariBD'));
    const args = binding ? binding[2].split(',').map(s => s.trim()) : [];
    check(channel + ' binds the exact prevalidated account as a string',
      binding && binding[1].length === args.length && binding[1][args.indexOf('$usuariBD')] === 's');
    check(channel + ' does not recalculate an account after effects',
      !source.includes("$clean = preg_replace('~[^0-9]+~', '', $documentacioBD);"));
    check(channel + ' returns a safe 422 for account overflow',
      source.includes("$e->getMessage() === 'UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE'")
        && source.includes('http_response_code(422);'));
    check(channel + ' explains capacity without rejecting format or claiming a new enrollment',
      source.includes('el format del document és vàlid, però supera la capacitat numèrica del sistema actual')
        && source.includes('No s’ha creat cap nova inscripció.'));
    const caught = source.lastIndexOf('catch(Throwable $e) {');
    const storageFailure = source.indexOf('$e instanceof Uc087LegacyStudentAccountStorageException', caught);
    const generic = source.indexOf(channel === 'PACK'
      ? 'echo missatgeError($e->getCode());' : 'if ($uc107Attempted)', storageFailure);
    check(channel + ' handles metadata failure before generic UC107/legacy rendering',
      caught >= 0 && storageFailure > caught && generic > storageFailure);
    check(channel + ' mailing account is not converted back to double',
      !source.includes('$stmt->bind_param("ssd", $emailBD, $nomBD, $usuariBD);'));
  }
  const group = sources['web/DescompteGrup.php'];
  const replay = group.indexOf('return $completedGroupToken;');
  const schema = group.indexOf('Uc087LegacyStudentAccount::assertStorageReady($connexio->connexio);');
  const derive = group.indexOf('$uc087GroupAccounts[$uc087Index] = Uc087LegacyStudentAccount::fromDocument(');
  const claim = group.indexOf('$uc107GroupBatch->startReceipts(');
  check('GRUP original committed replay precedes new account metadata check',
    replay >= 0 && schema > replay);
  check('GRUP validates every participant before creating any fresh receipt',
    derive > schema && claim > derive
      && group.slice(schema,derive).includes('foreach ($this->dadesGrup as $uc087Index => $uc087Participant)'));
  check('GRUP persistence reuses prevalidated values instead of late digit extraction',
    group.includes('$usuariAlumne = $uc087GroupAccounts[$i];')
      && !group.includes("$clean = preg_replace('~[^0-9]+~', '', $dniAlumne);"));
  const groupInsert = group.indexOf('$insertBD = "INSERT INTO inscripcions');
  const groupBind = Array.from(group.slice(groupInsert).matchAll(/\$stmt->bind_param\("([dsib]+)",([\s\S]*?)\);/g))
    .find(match => match[2].includes('$usuariAlumne'));
  const args = groupBind ? groupBind[2].split(',').map(s => s.trim()) : [];
  check('GRUP INSERT account uses exact string binding',
    groupBind && groupBind[1].length === args.length && groupBind[1][args.indexOf('$usuariAlumne')] === 's');
  const endpoint = sources['web/ajax/enviaDades_DescompteGrup.php'];
  check('GRUP gives overflow its own 422 before generic document validation',
    endpoint.indexOf("$error->getMessage() === 'UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE'") >= 0
      && endpoint.indexOf("$error->getMessage() === 'UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE'")
        < endpoint.indexOf('elseif ($error instanceof InvalidArgumentException)'));
  check('GRUP overflow reports system capacity and no new enrollment without authenticity review',
    endpoint.includes('el format del document és vàlid, però supera la capacitat numèrica del sistema actual')
      && endpoint.includes('No s’ha creat cap nova inscripció.') && !endpoint.includes('echo missatgeError('));
  return checks;
}

function runLegacyStudentAccountRegression(sources) {
  const checks = inspectLegacyStudentAccount(sources);
  for (const check of checks) if (!check.passed) throw new Error('UC087 account: ' + check.label);
  const helper = 'web/inc/Uc087LegacyStudentAccount.php';
  const course = 'web/ajax/enviarInscripcio.php';
  const group = 'web/DescompteGrup.php';
  const mutations = [
    [helper, "MAX_SIGNED_INT = '2147483647'", "MAX_SIGNED_INT = '2147483648'"],
    [helper, "ltrim($digits, '0')", '$digits'],
    [helper, "return '0';", "return '';"],
    [helper, 'strcmp($account, self::MAX_SIGNED_INT) > 0', 'strcmp($account, self::MAX_SIGNED_INT) < 0'],
    [helper, "strtolower($column['type']) !== 'int'", "strtolower($column['type']) !== 'bigint'"],
    [helper, '$stmt->fetch() !== null', '$stmt->fetch() === false'],
    [course, 'Uc087LegacyStudentAccount::assertStorageReady($connexio->connexio);', ''],
    [course, "$usuariBD = Uc087LegacyStudentAccount::fromDocument($uc087Student['number']);", ''],
    [group, '$usuariAlumne = $uc087GroupAccounts[$i];', "$usuariAlumne = '';"],
  ];
  for (const [file, original, replacement] of mutations) {
    const changed = {...sources,[file]:sources[file].replace(original,replacement)};
    if (changed[file] === sources[file] || inspectLegacyStudentAccount(changed).every(check => check.passed)) {
      throw new Error('UC087 account static test missed mutation: ' + original);
    }
  }
  return {checks:checks.length, mutations:mutations.length, passed:true};
}
if (typeof module !== 'undefined') module.exports = {inspectLegacyStudentAccount,runLegacyStudentAccountRegression};
if (typeof require !== 'undefined' && require.main === module) {
  const fs=require('node:fs'),path=require('node:path'),root=sourcePath(path.resolve(__dirname,'..','..'));
  const files=['web/inc/Uc087LegacyStudentAccount.php','web/ajax/enviarInscripcio.php',
    'web/ajax/enviarInscripcioAfiliat.php','web/ajax/enviarInscripcioTaller.php',
    'web/ajax/enviarInscripcioPack.php','web/DescompteGrup.php','web/ajax/enviaDades_DescompteGrup.php'];
  const sources=Object.fromEntries(files.map(file=>[file,fs.readFileSync(sourcePath(path.join(root,file)),'utf8')]));
  console.log(JSON.stringify(runLegacyStudentAccountRegression(sources)));
}

