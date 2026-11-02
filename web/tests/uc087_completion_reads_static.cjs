'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Source contracts and explicit failure models only. No PHP, SQL engine,
// native Node/browser, HTTP, SMTP or enrollment effects are executed.
module.exports = function runCompletionReads(read) {
  const files = ['web/inc/Uc107EnrollmentReceipt.php',
    'web/inc/Uc087LegacyStudentAccount.php', 'web/PagamentCursAutomatic.php'];
  const sources = Object.fromEntries(files.map(file => [file, read(file)]));
  let checks = 0, mutations = 0;
  const check = (ok, label) => { if (!ok) throw new Error('UC087 completion reads: ' + label); ++checks; };
  function inspect(input) {
    const receipt = input[files[0]], account = input[files[1]], renderer = input[files[2]];
    const start = receipt.indexOf('private function rows(');
    const rows = receipt.slice(start, receipt.indexOf('private function write(', start));
    const required = [
      '!$stmt->execute() || !$stmt->store_result()', '$expectedRows = $stmt->num_rows;',
      '!is_int($expectedRows) || $expectedRows < 0', '!$stmt->bind_result(...$values)',
      'while (($fetched = $stmt->fetch()) === true)',
      "if ($stmt->errno !== 0) {\n                    throw new RuntimeException('UC107_JOURNAL_FETCH_FAILED');",
      '$fetched !== null || $stmt->errno !== 0 || count($rows) !== $expectedRows',
      'finally { $stmt->close(); }'
    ];
    if (start < 0 || required.some(part => !rows.includes(part))
        || rows.indexOf('$fetched !== null') > rows.indexOf('return $rows;')) {
      throw new Error('Receipt rows require a complete buffered result before returning');
    }
    if (!account.includes('$stmt->fetch() !== true || $stmt->errno !== 0')
        || !account.includes('$stmt->fetch() !== null || $stmt->errno !== 0')
        || !account.includes('catch (Uc087LegacyStudentAccountStorageException $failure)')
        || !account.includes('try { $stmt->close(); }')) {
      throw new Error('Account metadata requires clean row and clean EOF with existing cleanup');
    }
    const from = renderer.indexOf('public function __construct(');
    const ctor = renderer.slice(from, renderer.indexOf('FUNCIONS CONSULTAR ATRIBUTS', from));
    const cleanup = ctor.slice(ctor.lastIndexOf('} finally {'));
    if (!/\$stmt = null;\s*try\s*\{\s*\$connexio->connectarBD\(\);/.test(ctor)
        || !cleanup.includes('if ($stmt !== null && $stmt !== false)')
        || !cleanup.includes('try { $stmt->close(); }')
        || !cleanup.includes('try { $connexio->desconectarBD(); }')
        || !cleanup.includes("error_log('UC107_COURSE_CONFIRMATION_STATEMENT_CLOSE_FAILED');")
        || !cleanup.includes("error_log('UC107_COURSE_CONFIRMATION_CONNECTION_CLOSE_FAILED');")
        || (cleanup.match(/catch \(Throwable \$closeFailure\)/g) || []).length !== 2
        || /throw|return|echo|missatgeError|getMessage/.test(cleanup)
        || ctor.includes('$connexio->closeStmt();')) {
      throw new Error('Renderer cleanup must close its own resources without replacing the original failure');
    }
    if (!/try \{ \$stmt->close\(\); \}\s*catch \(Throwable \$closeFailure\) \{[^}]+\}\s*\$stmt = null;/.test(ctor)
        || (ctor.match(/\$connexio->desconectarBD\(\);/g) || []).length !== 1
        || !ctor.includes('if ($expectedEnrollmentId !== null) $cnsInsc .= " AND ID=?";')
        || !ctor.includes("$stmt->bind_param('si', $lookupIdpag, $expectedEnrollmentId)")) {
      throw new Error('Renderer must retain authenticated enrollment binding and close each owned statement once');
    }
    if ((ctor.match(/\$stmt->fetch\(\) !== true \|\| \$stmt->errno !== 0/g) || []).length !== 2
        || (ctor.match(/\$stmt->fetch\(\) !== null \|\| \$stmt->errno !== 0/g) || []).length !== 2
        || !ctor.includes('$stmt === false || !$stmt->bind_param("dss", $anyInsc, $mesInsc, $cursInsc)')
        || !ctor.includes('!$stmt->execute() || !$stmt->store_result() || $stmt->num_rows !== 1')
        || !ctor.includes('!$stmt->bind_result($nomCurs, $hores, $datai, $dataf)')) {
      throw new Error('Both renderer reads require exact, error-free rows and EOF before attributes');
    }
    if (!/catch \(mysqli_sql_exception \$readFailure\) \{\s*throw new RuntimeException\('UC107_COURSE_CONFIRMATION_UNAVAILABLE', 503, \$readFailure\);/.test(ctor)) {
      throw new Error('Strict mysqli driver failures use the same controlled denial');
    }
    return required.length + 4 + 6 + 4 + 5 + 1;
  }
  checks += inspect(sources);
  for (const [file, old, replacement] of [
    [files[0], '$expectedRows = $stmt->num_rows;', '$expectedRows = 0;'],
    [files[0], '!is_int($expectedRows) || $expectedRows < 0', 'false'],
    [files[0], '$fetched !== null || $stmt->errno !== 0 || count($rows) !== $expectedRows', '$fetched === false'],
    [files[0], '$stmt->errno !== 0 || count($rows) !== $expectedRows', 'count($rows) !== $expectedRows'],
    [files[0], 'count($rows) !== $expectedRows', 'false'],
    [files[0], "                if ($stmt->errno !== 0) {\n                    throw new RuntimeException('UC107_JOURNAL_FETCH_FAILED');\n                }\n", ''],
    [files[1], '$stmt->fetch() !== true || $stmt->errno !== 0', '$stmt->fetch() !== true'],
    [files[1], '$stmt->fetch() !== null || $stmt->errno !== 0', '$stmt->fetch() !== null'],
    [files[2], '} finally {', '} if (false) {'],
    [files[2], "error_log('UC107_COURSE_CONFIRMATION_CONNECTION_CLOSE_FAILED');", 'throw $closeFailure;'],
    [files[2], '$stmt = null;', '$stmt = false;'],
    [files[2], '$stmt->fetch() !== true || $stmt->errno !== 0', '$stmt->fetch() !== true'],
    [files[2], '$stmt->fetch() !== null || $stmt->errno !== 0', '$stmt->fetch() !== null'],
    [files[2], '!$stmt->store_result() || $stmt->num_rows !== 1', '!$stmt->store_result()'],
    [files[2], '!$stmt->bind_result($nomCurs, $hores, $datai, $dataf)', 'false'],
    [files[2], 'catch (mysqli_sql_exception $readFailure)', 'catch (LogicException $readFailure)'],
  ]) {
    const changed = {...sources, [file]: sources[file].replace(old, replacement)};
    if (changed[file] === sources[file]) throw new Error('Missing mutation target: ' + old);
    let refused = false; try { inspect(changed); } catch (_) { refused = true; }
    check(refused, 'source gate rejects lost completion/cleanup proof'); ++mutations;
  }
  const models = [];
  for (const [name, expected, seen, terminal, errno, accepted, rowErrno = 0] of [
    ['empty',0,0,null,0,true], ['single',1,1,null,0,true], ['multiple',3,3,null,0,true],
    ['false before first',1,0,false,0,false], ['false after prefix',2,1,false,0,false],
    ['premature EOF',2,1,null,0,false], ['excess row',1,2,null,0,false],
    ['error at empty EOF',0,0,null,1064,false], ['error after row',1,1,null,1064,false],
    ['transient row error before clean EOF',1,1,null,0,false,1064],
    ['string row count','1',1,null,0,false], ['negative row count',-1,0,null,0,false],
  ]) {
    const before = terminal !== false;
    const after = Number.isInteger(expected) && expected >= 0
      && terminal === null && errno === 0 && rowErrno === 0 && seen === expected;
    check(after === accepted, name + ' cursor model');
    models.push({name, expected, seen, terminal, errno, row_errno: rowErrno, before_accepts: before, after_accepts: after});
  }
  for (const [first, eof, rowErrno, eofErrno, accepted] of [
    [true,null,0,0,true], [true,null,1064,0,false], [true,null,0,1064,false],
    [false,null,0,0,false], [null,null,0,0,false], [true,false,0,0,false], [true,true,0,0,false]
  ]) check((first === true && rowErrno === 0 && eof === null && eofErrno === 0) === accepted,
    'single account metadata row model');
  for (const [expected, first, eof, rowErrno, eofErrno, accepted] of [
    [1,true,null,0,0,true], [0,null,null,0,0,false], [2,true,null,0,0,false],
    [1,false,null,0,0,false], [1,true,false,0,0,false], [1,true,true,0,0,false],
    [1,true,null,1064,0,false], [1,true,null,0,1064,false]
  ]) check((expected === 1 && first === true && rowErrno === 0 && eof === null && eofErrno === 0) === accepted,
    'renderer exact enrollment/edition cursor model');
  // Cleanup exceptions cannot replace an already controlled constructor error.
  for (const [statementFails, connectionFails] of [[false,false],[true,false],[false,true],[true,true]]) {
    const original = new Error('controlled unavailable'); let observed, stmtAttempts = 0, connAttempts = 0;
    try { try { throw original; } finally {
      try { ++stmtAttempts; if (statementFails) throw new Error('close'); } catch (_) {}
      try { ++connAttempts; if (connectionFails) throw new Error('disconnect'); } catch (_) {}
    }} catch (error) { observed = error; }
    check(observed === original && stmtAttempts === 1 && connAttempts === 1, 'cleanup retains controlled failure');
  }
  return {checks, mutations_rejected: mutations, passed: true, models,
    execution: 'PHP source contracts and explicit cursor/lifecycle models only; PHP/SQL not executed'};
};
if (typeof require !== 'undefined' && require.main === module) {
  const fs = require('node:fs'), path = require('node:path'), root = sourcePath(path.resolve(__dirname, '../..'));
  console.log(JSON.stringify(module.exports(file => fs.readFileSync(sourcePath(path.join(root, file)), 'utf8'))));
}
