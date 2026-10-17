'use strict';
// Structural contract only. Does not contact MySQL or expose active codes.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const endpoint = read('web/ajax/obtenirCodisPromo.php');
const helper = read('web/inc/MeetingPromotionPreview.php');
const clockTest = read('web/tests/uc020d_meeting_madrid_clock_pure_test.php');
const sql = endpoint.match(/\$sql\s*=\s*"([\s\S]*?)";/)?.[1] ?? '';
const checks = [
  ['source DATA_INICI is selected', sql.includes('SELECT CODI_DESCOMPTE, CURS_DESCOMPTE, DATA_INICI')],
  ['single Madrid clock is captured', endpoint.includes("$nowMadrid = new DateTimeImmutable('now', new DateTimeZone('Europe/Madrid'));")],
  ['clock formatted as MySQL DATETIME', endpoint.includes("$nowMadridSql = $nowMadrid->format('Y-m-d H:i:s');")],
  ['SQL filters against bound Madrid clock', sql.includes('WHERE DATA_INICI <= ?')],
  ['not MySQL session clock', !sql.includes('CURRENT_TIMESTAMP') && !sql.includes('NOW()')],
  ['exact course prefix predicate', sql.includes("SUBSTRING_INDEX(CURS_DESCOMPTE, '|', 1) = ?")],
  ['only active meeting rows', sql.includes('AND ESTAT = 1')],
  ['two placeholders and no interpolation', (sql.match(/\?/g) || []).length === 2 && !sql.includes('${')],
  ['bound clock precedes course code', endpoint.includes("$stmt->bind_param('ss', $nowMadridSql, $course)")],
  ['database prepare/bind/execute failures are not empty previews',
    endpoint.includes("|| !$stmt->execute()") && endpoint.includes("|| !$stmt->bind_result(")],
  ['fetch errors refuse publishing partial preview lists',
    endpoint.includes('if ($fetchStatus === null)')
      && endpoint.includes('if ($fetchStatus !== true)')
      && endpoint.indexOf('if ($fetchStatus !== true)') < endpoint.indexOf('if ($item !== null)')],
  ['no unverified fetch loop', !endpoint.includes('while ($stmt->fetch())')],
  ['invalid input before loading database dependencies',
    endpoint.indexOf('if (!is_string($course)') >= 0
      && endpoint.indexOf('if (!is_string($course)') < endpoint.indexOf('include("../ConnexioBBDD_PreparedStatment.php")')],
  ['database handle is initialized before try and released in finally',
    endpoint.includes('$connection = null;')
      && endpoint.includes('} finally {')
      && endpoint.includes('$connection->desconectarBD();')],
  ['SQL statement is cleaned up both on successful response and failures',
    endpoint.includes('$completedStatement->close();')
      && endpoint.includes('$stmt->close();')
      && endpoint.includes('UC117 MEETING_PROMOTION_STMT_CLEANUP_FAILED')],
  ['preview is published only after normal cleanup',
    endpoint.indexOf('$completedConnection->desconectarBD();') >= 0
      && endpoint.indexOf('$completedConnection->desconectarBD();') < endpoint.indexOf("echo implode(',', $items);")],
  ['same clock supplied to final validator', /MeetingPromotionPreview::fromRow\(\s*\$course,\s*\(string\) \$rawCode,\s*\(string\) \$rawScope,\s*\(string\) \$starts,\s*\$nowMadrid\s*\)/.test(endpoint)],
  ['Madrid calendar expiration remains in helper', helper.includes("new DateTimeZone('Europe/Madrid')") && helper.includes('setTime(23, 59, 59)')],
  ['invalid and expired rows filtered from CSV', endpoint.includes('if ($item !== null)') && endpoint.includes("echo implode(',', $items);")],
  ['time-sensitive response not cached', endpoint.includes("header('Cache-Control: no-store, private');")],
  ['plain text cannot sniff as HTML', endpoint.includes("header('Content-Type: text/plain; charset=utf-8');") && endpoint.includes("header('X-Content-Type-Options: nosniff');")],
  ['no user input echoed on failure', endpoint.includes("http_response_code(500);\n    echo '';")],
  ['summer and winter fixtures in native pure test', clockTest.includes('summer valid despite UTC previous day') && clockTest.includes('winter valid despite UTC previous day')],
];
for (const [label, ok] of checks) assert.ok(ok, label);
console.log(`UC020dMeetingMadridWiring: ${checks.length} structural PASS; MySQL/HTTP NOT EXECUTED`);
