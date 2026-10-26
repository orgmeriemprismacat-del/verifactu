'use strict';

// UC-015 isolated PACK: pure source checks + existing no-database regressions.
// No TestDatabase::fresh(), real Redsys, AEAT, DDL, FTP or SMTP.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const source = rel => fs.readFileSync(path.join(root, rel), 'utf8');
const web = source('web/PagamentGrupAutomatic.php');
const pay = source('web/pagina_efectuar_pagament_grup_automatic.php');
const endpoint = source('sif/public/api/redsys/intents/create.php');
const writer = source('web/ajax/enviarInscripcioPack.php');
const gate = source('web/inc/PackPaymentGate.php');
const verifier = source('sif/src/Service/RedsysPackEvidenceVerifier.php');
const invoice = source('sif/src/Service/RedsysPackInvoiceService.php');
const runtime = JSON.parse(source('sif/config/pay-domain-deployment.json'));
const privatePay = JSON.parse(source('sif/config/pay-web-dependencies.json'));

const cases = [
  ['PACK MySQL8 display query is deterministic and complete',
   web.includes('AS pack_due') && web.includes('AS pack_paid')
   && web.includes("ORDER BY i.ID ASC LIMIT 1")
   && web.includes("mixed.TIPUS_INSC IS NULL OR mixed.TIPUS_INSC<>'P'")
   && web.includes('COUNT(*) = COUNT(p.A_PAGAR)')
   && web.includes('PACK_VIEW_MEMBERS_QUERY_UNAVAILABLE')
   && !web.includes("GROUP BY IDPAG\";")],
  ['PACK display bound IDs and safe legacy reference parsing',
   web.includes('$stmtAlumne->bind_param("i", $idPag)')
   && web.includes('packIdFromLegacyObservations(')
   && web.includes("PACK_VIEW_REFERENCE_CONFLICT")
   && web.includes("self::assertDisplayBalance($totalPag, $pagament)")],
  ['Mandatory WEB billing before PACK checkout',
   web.includes("if ($this->tipusInsc === 'P')")
   && web.includes("return '<p role=\"status\">El pagament del pack no està disponible temporalment.")],
  ['Mandatory PAY fiscal confirmation before creating intent',
   pay.includes('PackPaymentConfirmationPost::requireFields($_POST)')
   && pay.includes('PackBillingConfirmation::requireConfirmed(')
   && pay.includes('if (!$packBillingConfirmationEnabled) {')
   && pay.indexOf('PackBillingConfirmation::requireConfirmed(') < pay.indexOf('new SifPaymentIntentClient()')],
  ['SIF signed generic endpoint cannot bypass PACK confirmation',
   endpoint.includes("if ($sourceType === 'PACK'")
   && endpoint.includes('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED')
   && endpoint.indexOf("if ($sourceType === 'PACK'") < endpoint.indexOf('new RedsysPackPaymentIntentService(')],
  ['Signed SIF intent response is type-checked before merchant handoff',
   pay.includes('PackIntentResponseGuard::canonicalOrder(')
   && pay.indexOf('PackIntentResponseGuard::canonicalOrder(') < pay.indexOf('$packOrder = $canonicalPackOrder;')],
  ['One writer IDPAG integer binding, 25 fields including UC087 document type',
   (() => {
     const match = writer.match(/bind_param\("([dsbi]+)"\s*,\s*\$anyEd,\s*\$mesEd,\s*\$codiCursEd,([\s\S]*?)\);/);
     if (!match) return false;
     const args = ('$anyEd,$mesEd,$codiCursEd,' + match[2]).split(',').map(s => s.trim()).filter(Boolean);
     return args.length === 25 && match[1].length === 25
       && args[7] === '$uc087StudentType' && match[1][7] === 's'
       && args[8] === '$uc087Issuer' && match[1][8] === 's'
       && args[18] === '$preuCurs' && match[1][18] === 's'
       && args[20] === '$idPag' && match[1][20] === 'i';
   })()],
  ['PACK immutable money fields and RID/RH1 reach checkout guard',
   gate.includes("'PACK_TOTAL'") && gate.includes("'PACK_DISCOUNT_PCT'")
     && gate.includes("array_key_exists('RID', $meta)")
     && gate.includes("array_key_exists('RH1', $meta)")],
  ['PACK evidence denies floating point normalization',
   verifier.includes('DecimalAmount::normalize(')
   && verifier.includes('DecimalAmount::cents(')
   && !verifier.includes('number_format((float)')],
  ['Legacy PACK invoice validates exactly rather than rounding money',
   invoice.includes('exactPositiveCents(')
   && !invoice.includes('number_format((float)')],
  ['Five isolated WEB helpers packaged',
   ['inc/PackEnrollmentMoneyAllocator.php', 'inc/PackEnrollmentPostCommitMailer.php',
    'inc/PackEnrollmentRequestFingerprint.php', 'inc/PackIntentResponseGuard.php',
    'inc/PackPaymentConfirmationPost.php'].every(p =>
      runtime.webRuntimeFiles.includes(p) && fs.existsSync(path.join(root, 'web', p)))],
  ['Private PAY inventory includes its two new guards',
   ['inc/PackIntentResponseGuard.php', 'inc/PackPaymentConfirmationPost.php']
     .every(p => privatePay.includes(p))],
  ['No unsupported multirecipient route enabled',
   source('sif/src/Service/SharedSingleRecipientWorkerBoundary.php')
     .includes('class SharedSingleRecipientWorkerBoundary')],
];
const scripts = [
  ['node', 'web/tests/uc015_pack_enrollment_writer_contract.cjs'],
  ['node', 'sif/tests/run-uc015-pay-closure-no-db.cjs'],
  ['node', 'sif/tests/run-uc015-pack-postcommit-owner-contract-no-db.cjs'],
  ['php', 'web/tests/uc015_pack_enrollment_money_no_db.php'],
  ['php', 'web/tests/uc015_pack_enrollment_money_property_no_db.php'],
  ['php', 'web/tests/uc015_pack_postcommit_mail_no_db.php'],
  ['php', 'web/tests/uc015_pack_request_fingerprint_no_db.php'],
  ['php', 'web/tests/uc015_gp2_cookie_denial_no_db_test.php'],
  ['php', 'web/tests/uc015_pack_fraction_checkout_test.php'],
  ['php', 'web/tests/uc015_pack_full_single_recipient_no_db.php'],
  ['php', 'web/tests/uc015_pack_initial_unpaid_schema_no_db.php'],
  ['php', 'web/tests/uc015_pack_intent_post_contract_no_db.php'],
  ['php', 'web/tests/uc015_pack_billing_confirmation_test.php'],
  ['php', 'web/tests/uc015_pack_view_single_recipient_no_db.php'],
  ['php', 'sif/tests/run-uc015-pack-evidence-decimals-no-db.php'],
  ['php', 'sif/tests/run-uc015-pack-sif-input-shape-no-db.php'],
];
const lintSources = [
  'sif/public/api/redsys/intents/create.php',
  'sif/src/Service/RedsysPackEvidenceVerifier.php',
  'sif/src/Service/RedsysPackInvoiceService.php',
  'sif/tests/Unit/PackMoneyExactnessTest.php',
  'web/PagamentGrupAutomatic.php',
  'web/ajax/enviarInscripcioPack.php',
  'web/ajax/mostrar_pagina_pagament_grup_automatic.php',
  'web/inc/PackEnrollmentMoneyAllocator.php',
  'web/inc/PackEnrollmentPostCommitMailer.php',
  'web/inc/PackEnrollmentRequestFingerprint.php',
  'web/inc/PackIntentResponseGuard.php',
  'web/inc/PackPaymentConfirmationPost.php',
  'web/inc/PackPaymentGate.php',
  'web/pagina_efectuar_pagament_grup_automatic.php',
  'web/templates/vistes/paginaPagaments/pack.php',
];
const lintPaths = [...new Set([
  ...lintSources,
  ...scripts.filter(([lang]) => lang === 'php').map(([, filename]) => filename)
])];
if (process.argv.includes('--list')) {
  for (const file of lintPaths) console.log('php -l ' + file);
  for (const [lang, file] of scripts) console.log(lang + ' ' + file);
  process.exit(0);
}
let failures = 0;
for (const [title, condition] of cases) {
  try { assert.ok(condition, title); console.log('PASS static: ' + title); }
  catch (error) { failures++; console.error('FAIL static: ' + title); }
}
if (process.argv.includes('--static')) {
  console.log((cases.length - failures) + '/' + cases.length + ' static gates PASS');
  process.exitCode = failures ? 1 : 0;
} else {
  // Syntax-only checks: no require/DB/SMTP/Redsys execution.
  for (const relative of lintPaths) {
    const file = path.join(root, relative);
    const result = fs.existsSync(file) ? spawnSync(process.env.PHP_BINARY || 'php', ['-l', file], {
      cwd: root, encoding: 'utf8', timeout: 30000, maxBuffer: 1024*1024
    }) : { status: 127, error: new Error('Missing lint file') };
    if (result.status === 0 && !result.error && !result.signal) {
      console.log('PASS php -l ' + relative);
    } else {
      failures++;
      console.error('FAIL php -l ' + relative + ': ' + (result.error?.message || result.signal || result.status));
      if (result.stderr) console.error(result.stderr.slice(-2000));
    }
  }
  for (const [lang, relative] of scripts) {
    const file = path.join(root, relative);
    if (!fs.existsSync(file)) { failures++; console.error('MISSING ' + relative); continue; }
    const command = lang === 'node' ? process.execPath : (process.env.PHP_BINARY || 'php');
    const result = spawnSync(command, [file], {
      cwd: root, encoding: 'utf8', timeout: 120000, maxBuffer: 4*1024*1024,
      env: { ...process.env,
        SIF_ENV: 'test',
        SIF_SHARED_RECEIPT_ATOMIC_ENABLED: '0',
        SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED: '0',
        SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED: '0'
      }
    });
    if (result.status === 0 && !result.error && !result.signal) console.log('PASS ' + relative);
    else {
      failures++;
      console.error('FAIL ' + relative + ': ' + (result.error?.message || result.signal || result.status));
      if (result.stderr) console.error(result.stderr.slice(-2000));
    }
  }
  const total = scripts.length + cases.length + lintPaths.length;
  console.log('UC015 isolated one-recipient offline: ' + (total-failures) + '/' + total + ' PASS');
  console.log('Static controls: ' + cases.length + '; PHP syntax checks: ' + lintPaths.length
    + '; no-DB regression scripts: ' + scripts.length);
  console.log('Does not execute MySQL, Redsys, notifications, AEAT or FTP.');
  process.exitCode = failures ? 1 : 0;
}
