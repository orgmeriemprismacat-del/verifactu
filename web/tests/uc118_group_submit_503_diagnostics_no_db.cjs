'use strict';
// Contracte de diagnosi del 503 de GRUP. Sense PHP, MySQL, HTTP ni SMTP reals.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {sourcePath} = require('./support/source-tree.cjs');
const php = fs.readFileSync(sourcePath(path.join(__dirname, '..', 'ajax', 'enviaDades_DescompteGrup.php')), 'utf8');
const sql = fs.readFileSync(path.join(__dirname, '..', 'database', 'diagnostics', 'uc118_group_submit_503_readonly_2026_11_14.sql'), 'utf8');
let checks = 0;
function check(ok, why) { assert.ok(ok, why); ++checks; }
check(php.includes("} catch (Throwable $error) {") &&
      php.includes('UC118_GROUP_SUBMIT_REJECTED trace='),
      'excepcio original es correlaciona amb una traca aleatoria');
check(php.includes("header('X-Prisma-Group-Trace: ' . $groupTrace)") &&
      php.includes("header('X-Prisma-Group-Stage: ' . $groupSubmitStage)") &&
      php.includes("header('X-Prisma-Group-Reason: ' . $groupReason)"),
      'capcaleres diagnostics delimitades');
check(php.includes("if (getenv('SIF_ENV') === 'development') {") &&
      php.includes("array_fill_keys(array(") &&
      php.includes("if (isset($groupKnownReasons[$groupCause->getMessage()]))"),
      'nomes llista fixa de codis, reason de desenvolupament');
check(php.includes("'UNCLASSIFIED'") &&
      !php.includes("error_log($error->getMessage()") &&
      !php.includes("error_log('UC118_GROUP_SUBMIT_REJECTED trace=' . $groupTrace . $error->getMessage()"),
      'no es registra missatge lliure PHP/SQL/PII');
for (const stage of ['POST_PARAMETERS','GROUP_SESSION','READ_ONLY_RECOVERY',
                     'COMMERCIAL_CONTEXT','QUOTE_PREFLIGHT','ACADEMIC_EDITION',
                     'QUOTE_ACCEPTANCE','QUOTE_HANDOFF','ACCEPTED_CONSENT',
                     'ENROLLMENT_WRITER','SESSION_SAVE']) {
  check(php.includes("$groupSubmitStage = '" + stage + "'"), 'fase '+stage);
}
check(php.includes("if (($_POST['recuperar_confirmada'] ?? null) === '1')") &&
      php.includes('$descompteGrup->consultarInscripcioConfirmada(') &&
      php.includes("echo 'PENDENT_REVISIO';"),
      'recuperacio explicita read-only preservada');
check(php.includes('$descompteGrup->enviarDades(\n        $comentaris, $mailing, $tipusInsc, true, $uc091Handoff') &&
      php.includes("Error: no es pot confirmar la inscripcio; revisa el seu estat abans de repetir-la"),
      'la crida al writer i el missatge generic continuen identics');
check(php.includes('http_response_code(403);') &&
      php.includes('http_response_code(409);') &&
      php.includes('http_response_code(422);') &&
      php.includes('http_response_code(503);'),
      'estatus HTTP fail-closed sense canvis');
check(sql.includes('SELECT DATABASE()') &&
      sql.includes("TABLE_SCHEMA = 'web_dev'") &&
      sql.includes('FROM web_dev.params AS p') &&
      sql.includes('uc091_group_quote_snapshot') &&
      sql.includes('autentificacioInscripcioCopiaInscripcionsFormacio') &&
      !/^\s*(?:ALTER|UPDATE|DELETE|INSERT|DROP|CREATE|TRUNCATE|REPLACE)\s/mi.test(sql.replace(/^\s*--.*$/gm,'')),
      'preflight nomes lectures');
console.log('UC118 GRUP 503 diagnostics: ' + checks + ' PASS / 0 FAIL (font, sense MySQL/SMTP/HTTP)');
