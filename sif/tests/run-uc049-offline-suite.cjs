'use strict';

/**
 * UC-049 native offline QA suite, NO SMTP or external endpoints.
 *
 *   node sif/tests/run-uc049-offline-suite.cjs
 *   node sif/tests/run-uc049-offline-suite.cjs --strict
 *
 * The --strict mode checks PDF/recipient boundaries and PAY/Intranet packaging.
 * Neither strict nor non-strict success means GO for SMTP, MySQL or deployment.
 *
 * Requires local PHP 8.3+ CLI and Node 22+, not GitHub Actions or MySQL.
 * Both fixed scopes are tested: confirmed fiscal contact and DEV QA redirect.
 * Executes PHP fixture scripts that create only isolated temporary PDFs.
 */
const cp = require('node:child_process');
const path = require('node:path');
const fs = require('node:fs');

const args = process.argv.slice(2);
if (args.length > 1 || args.some(arg => arg !== '--strict')) {
  console.error('Usage: node sif/tests/run-uc049-offline-suite.cjs [--strict]');
  process.exit(2);
}
const strict = args.includes('--strict');
const root = path.resolve(__dirname, '../..');
const php = process.env.UC049_PHP_BINARY || 'php';
const node = process.execPath;
const safeEnv = {
  ...process.env,
  SIF_ENV: 'test',
  SIF_UC049_PREVIEW_ENABLED: '0',
  SIF_UC049_INSPECTOR_ENABLED: '0',
  SIF_NOTIFICATION_SMTP_ENABLED: '0',
  SIF_NOTIFICATION_ALLOW_PRODUCTION: '0',
};
const phpSources = [
  'sif/src/Service/InternalInvoiceIssueScopeResolver.php',
  'sif/src/Service/InternalInvoiceScopeResolver.php',
  'sif/src/Service/Uc049InvoiceMailScope.php',
  'sif/src/Service/Uc049InvoiceEmailPreflight.php',
  'sif/src/Service/Uc049InvoiceMailInspectionService.php',
  'sif/src/Service/Uc049PreviewRequest.php',
  'sif/src/Service/Uc049PreviewAuditService.php',
  'sif/src/Service/Uc049FiscalContactEvidenceReader.php',
  'sif/src/Service/Uc049FiscalMailRecipientResolver.php',
  'sif/src/Service/Uc049FiscalAttachmentRecipientGuard.php',
  'sif/src/Service/AeatInvoiceDeliveryGate.php',
  'sif/src/Service/CourseFiscalCheckoutContactGuard.php',
  'sif/src/Service/CourseFiscalInvoiceMailComposer.php',
  'sif/src/Service/CourseFiscalInvoiceOutboxPlanner.php',
  'sif/src/Service/CourseFiscalInvoiceRunRecorder.php',
  'sif/scripts/queue-course-fiscal-invoice-mail.php',
  'sif/scripts/inspect-course-fiscal-invoice.php',
  'sif/src/Service/Uc049PreviewSummaryPolicy.php',
  'sif/src/Service/Uc049DevQaSendRequest.php',
  'sif/src/Service/Uc049DevQaSendService.php',
  'sif/src/Service/Uc049QaDeliveryStatusService.php',
  'sif/src/Service/Uc049QaCancellationService.php',
  'sif/public/api/notifications/uc049-cancel-dev.php',
  'intranet/ajax/alumnes/sifUc049QaCancel.php',
  'sif/src/Service/Uc049DevQaInvoiceMailComposer.php',
  'sif/src/Service/Uc049DevQaInvoiceMailTemplate.php',
  'sif/src/Service/Uc049FiscalInvoiceMailTemplate.php',
  'sif/src/Service/NotificationMailComposer.php',
  'intranet/ajax/alumnes/sifUc049QaStatus.php',
  'intranet/SifInternalApiClient.php',
  'intranet/Uc001InvoicePageCutoverGate.php',
  'intranet/Uc049InvoiceMailPageConfig.php',
  'intranet/Uc049InvoiceMailPreview.php',
  'intranet/alumnes-factura.php',
  'intranet/ajax/alumnes/sifUc049QaPreview.php',
  'intranet/ajax/alumnes/sifUc049QaSend.php',
  'intranet/ajax/alumnes/sifUc049InvoicePreview.php',
  'intranet/ajax/alumnes/sifUc049InvoiceSend.php',
  'intranet/ajax/alumnes/sifUc049InvoiceStatus.php',
  'intranet/ajax/alumnes/sifUc049InvoiceCancel.php',
  'sif/src/Service/PrivatePaymentNotificationWorker.php',
  'sif/scripts/run-payment-notifications.php',
  'sif/public/api/notifications/uc049-send-dev.php',
  'sif/public/api/notifications/uc049-status-dev.php',
  'sif/public/api/notifications/uc049-preview.php',
  'sif/public/api/notifications/uc049-preview-fiscal.php',
  'sif/public/api/notifications/uc049-send-fiscal.php',
  'sif/public/api/notifications/uc049-status-fiscal.php',
  'sif/public/api/notifications/uc049-cancel-fiscal.php',
  'sif/scripts/inspect-uc049-invoice-email.php',
];
const phpTests = [
  'sif/tests/run-uc049-invoice-mail-preflight-pure.php',
  'sif/tests/run-uc049-frozen-snapshot-bridge-no-db.php',
  'sif/tests/run-uc049-contact-evidence-pdo-no-db.php',
  'sif/tests/run-uc049-immutable-receiver-equality-pure.php',
  'sif/tests/run-uc049-fiscal-attachment-recipient-pure.php',
  'sif/tests/run-uc049-fiscal-attachment-pdo-no-db.php',
  'sif/tests/run-uc049-shared-pdf-custody-no-db.php',
  'sif/tests/run-uc049-notification-read-failclosed-no-db.php',
  'sif/tests/run-uc049-preview-summary-pure.php',
  'sif/tests/run-uc049-preview-input-pure.php',
  'sif/tests/run-uc049-preview-api-no-db.php',
  'sif/tests/run-uc049-preview-audit-no-db.php',
  'sif/tests/run-uc049-dev-qa-input-pure.php',
  'sif/tests/run-uc049-dev-qa-producer-no-db.php',
  'sif/tests/run-uc049-qa-delivery-status-no-db.php',
  'sif/tests/run-uc049-qa-cancel-no-db.php',
  'sif/tests/run-uc049-qa-preview-content-pure.php',
  'sif/tests/run-uc049-send-result-no-network.php',
  'sif/tests/run-uc049-fiscal-mail-recipient-no-db.php',
  'sif/tests/run-uc049-aeat-invoice-delivery-gate-pure.php',
  'sif/tests/run-uc049-aeat-delivery-read-pdo-no-db.php',
  'sif/tests/run-uc049-course-fiscal-checkout-contact-no-db.php',
  'sif/tests/run-uc049-public-payment-fiscal-diagnostic-contract.php',
  'sif/tests/run-uc049-public-diagnostic-fixture-no-db.php',
  'sif/tests/run-uc049-scoped-status-cancel-api-no-db.php',
  'sif/tests/run-uc049-scoped-composer-no-db.php',
  'sif/tests/run-uc049-mail-operator-pure.php',
  'intranet/tests/uc049-invoice-mail-page-config.php',
  'intranet/tests/uc049-scoped-status-cancel-boundary.php',
  'intranet/tests/test-uc001-invoice-page-cutover.php',
];
const nodeSources = [
  'intranet/js/uc049-invoice-mail.js',
  'sif/tests/run-uc049-offline-suite.cjs',
];
const nodeTests = [
  'sif/tests/Contract/uc049-invoice-mail-boundary-no-db.cjs',
  'sif/tests/Contract/uc049-preview-api-boundary-no-db.cjs',
  'sif/tests/Contract/uc049-preview-audit-boundary-no-db.cjs',
  'sif/tests/Contract/uc049-mail-boundary-no-db.cjs',
  'sif/tests/Contract/uc049-preview-manifest-readonly.cjs',
  'sif/tests/Contract/uc049-dev-qa-boundary-no-db.cjs',
  'intranet/tests/uc049-invoice-mail-controller.test.cjs',
];

function run(label, binary, argv) {
  const startedAt = Date.now();
  const child = cp.spawnSync(binary, argv, {
    cwd: root,
    env: safeEnv,
    encoding: 'utf8',
    timeout: 120000,
    maxBuffer: 8 * 1024 * 1024,
    windowsHide: true,
    shell: false,
  });
  const output = [child.stdout || '', child.stderr || ''].filter(Boolean).join('');
  if (output !== '') process.stdout.write(output.endsWith('\n') ? output : output + '\n');
  const ok = !child.error && child.signal === null && child.status === 0;
  console.log((ok ? 'PASS ' : 'FAIL ') + label + ' (' + (Date.now() - startedAt) + ' ms)');
  if (child.error) console.error('Process error for ' + label + ': ' + child.error.message);
  if (child.signal) console.error('Process signal for ' + label + ': ' + child.signal);
  if (!ok && child.status !== null) console.error('Process exit for ' + label + ': ' + child.status);
  return ok;
}

let passed = 0;
let failed = 0;
function record(label, binary, argv) {
  if (run(label, binary, argv)) ++passed;
  else ++failed;
}

console.log('UC049 OFFLINE QA, fiscal + DEV QA scopes, ' + (strict ? 'STRICT' : 'NON-STRICT')
  + ' — no SMTP, no MySQL, no external requests; no GO authorization');
for (const source of [...phpSources, ...phpTests]) {
  const absolute = path.join(root, source);
  if (!fs.existsSync(absolute)) {
    ++failed;
    console.error('FAIL missing PHP file ' + source);
    continue;
  }
  record('PHP lint ' + source, php, ['-l', absolute]);
}
for (const source of phpTests) {
  const absolute = path.join(root, source);
  if (fs.existsSync(absolute)) record('PHP native ' + source, php, [absolute]);
}
for (const source of [...nodeSources, ...nodeTests]) {
  const absolute = path.join(root, source);
  if (!fs.existsSync(absolute)) {
    ++failed;
    console.error('FAIL missing Node file ' + source);
    continue;
  }
  record('Node syntax ' + source, node, ['--check', absolute]);
}
for (const source of nodeTests) {
  const absolute = path.join(root, source);
  if (!fs.existsSync(absolute)) continue;
  const extra = strict
    && (source.endsWith('uc049-mail-boundary-no-db.cjs')
      || source.endsWith('uc049-preview-manifest-readonly.cjs'))
      ? ['--strict'] : [];
  record('Node native ' + source, node, [absolute, ...extra]);
}
console.log('UC049 OFFLINE QA: ' + passed + ' PASS / ' + failed + ' FAIL; '
  + 'PHP/MySQL/HMAC/SMTP/hosting E2E not represented by this suite');
console.log('Strict checks are an additive code inventory, not a complete UC001/Intranet release or environment approval.');
process.exit(failed === 0 ? 0 : 1);
