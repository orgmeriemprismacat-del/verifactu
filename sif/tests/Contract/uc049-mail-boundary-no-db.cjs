'use strict';

/**
 * UC-049 · read-only, structural test of canonical outgoing-mail boundaries.
 * No MySQL, SMTP, HTTP, fiscal writes, or notification sends.
 * node sif/tests/Contract/uc049-mail-boundary-no-db.cjs [--strict]
 * --strict blocks on GROUP/PDF guard owned by draft PR #1017.
 */
const fs = require('node:fs');
const path = require('node:path');
const args = process.argv.slice(2);
if (args.some((arg) => arg !== '--strict') || args.length > 1) {
  console.error('Usage: node sif/tests/Contract/uc049-mail-boundary-no-db.cjs [--strict]');
  process.exit(2);
}
const strict = args.includes('--strict');
const root = path.resolve(__dirname, '../../..');
const sourcePaths = {
  outbox: 'sif/src/Repository/NotificationOutboxRepository.php',
  delivery: 'sif/src/Service/NotificationOutboxDeliveryService.php',
  composer: 'sif/src/Service/NotificationMailComposer.php',
  transport: 'sif/src/Service/NotificationPhpMailerTransport.php',
  worker: 'sif/src/Service/PrivatePaymentNotificationWorker.php',
  retry: 'sif/src/Service/NotificationPreSendRetryService.php',
  reconcile: 'sif/src/Service/NotificationManualAcceptanceReconciliationService.php',
  course: 'sif/scripts/process-course-notification-outbox.php',
  runner: 'sif/scripts/run-payment-notifications.php',
};
const sources = {};
let failed = 0;
let passed = 0;
for (const [name, relative] of Object.entries(sourcePaths)) {
  try {
    sources[name] = fs.readFileSync(path.join(root, relative), 'utf8');
  } catch {
    console.error('FAIL: missing/unreadable ' + relative);
    failed++;
  }
}
const checks = [
  ['UC049-01', 'outbox', ['function enqueue(', 'findByIdempotencyKey(', 'assertSameMessage(', "'recipient_hash'", "'template_version'", 'PENDING']],
  ['UC049-02', 'delivery', ['function claim(', 'FOR UPDATE', 'notification_delivery_attempt', 'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW']],
  ['UC049-03', 'delivery', ['ALREADY_SENT', 'FAILED_REQUIRES_REVIEW', 'CANCELLED_OBSOLETE', 'function cancelPending(', 'function complete(']],
  ['UC049-04', 'composer', ['PACK_PAYMENT_CONFIRMED', 'PACK_RECEIPT_CONFIRMED', 'GROUP_RECEIPT_CONFIRMED', 'GIFT_PAYMENT_CONFIRMED']],
  ['UC049-05', 'composer', ['hash_equals(', 'CHARGE', 'CONFIRMED', 'recipient', 'RECIPIENT_HASH']],
  ['UC049-06', 'composer', ["TIPUS = 'PDF' AND ESTAT = 'READY'", 'STORAGE_REF', 'HASH_FITXER', 'PrivateDocumentStore($root)', 'readVerified($path, $storedHash)', 'WAIT_DOCUMENT']],
  ['UC049-07', 'worker', ['APPROVED_CODES', 'SIMULATED_READY', 'FAILED_PRE_SEND', 'AMBIGUOUS_REVIEW', 'ACCEPTED_UNRECORDED_REVIEW']],
  ['UC049-08', 'worker', ['$this->delivery->claim(', '$this->transport->send(']],
  ['UC049-09', 'transport', ['dev_test_recipient', 'addStringAttachment(', 'MessageID', 'SMTPAuth', '$mail->send()']],
  ['UC049-10', 'retry', ['function requeue(', 'PRE_SEND_CONFLICT', "STATUS <> 'FAILED'"]],
  ['UC049-11', 'reconcile', ['function markAccepted(', 'MANUAL_SMTP_ACCEPTANCE', 'reconciled_from_provider_evidence', 'SENDING']],
  ['UC049-12', 'course', ['COURSE_PAYMENT_CONFIRMED', 'ALREADY_SENT', 'AMBIGUOUS_IN_FLIGHT_REQUIRES_REVIEW', '$delivery->claim(', '$mail->send()']],
  ['UC049-13', 'runner', ['--dry-run', '--send-real', 'SIF_NOTIFICATION_SMTP_ENABLED', 'SIF_NOTIFICATION_ALLOW_PRODUCTION']],
];
for (const [id, name, markers] of checks) {
  if (sources[name] === undefined) continue;
  const missing = markers.filter((marker) => !sources[name].includes(marker));
  if (missing.length) {
    console.error('FAIL ' + id + ': missing in ' + sourcePaths[name] + ': ' + missing.join(', '));
    failed++;
  } else {
    console.log('PASS ' + id + ': ' + markers.length + ' structural markers');
    passed++;
  }
}
if (sources.worker !== undefined) {
  const claim = sources.worker.lastIndexOf('$this->delivery->claim(');
  const send = sources.worker.indexOf('$this->transport->send(');
  if (claim < 0 || send <= claim) {
    console.error('FAIL UC049-14: SMTP must follow the durable outbox claim');
    failed++;
  } else {
    console.log('PASS UC049-14: private send follows claim');
    passed++;
  }
}
if (sources.course !== undefined) {
  const course = sources.course;
  const lookup = course.indexOf('$row = loadCourseNotification(');
  const terminal = course.indexOf('if (isset($terminalReasons[$status]))');
  const claim = course.indexOf('$delivery->claim(');
  const send = course.indexOf('$mail->send()');
  if (Math.min(lookup, terminal, claim, send) < 0
      || !(lookup < terminal && terminal < claim && claim < send)) {
    console.error('FAIL UC049-15: COURSE terminal read/claim/send order');
    failed++;
  } else {
    console.log('PASS UC049-15: COURSE terminal read before claim and SMTP');
    passed++;
  }
}
// Shared composer SELECT must fail closed when PDO returns false or SQLSTATE failure.
if (sources.composer !== undefined) {
  const c = sources.composer;
  const from = c.indexOf('private function find(');
  const until = c.indexOf('private function id(', from);
  const read = from >= 0 && until > from ? c.slice(from, until) : '';
  if (read.includes('!$stmt instanceof \\PDOStatement')
      && read.includes('!$stmt->execute($params)')
      && read.includes('$stmt->errorCode()')
      && read.includes("['00000', '02000']")
      && read.includes('return null;')) {
    ++passed; console.log('PASS UC049-READ: PDO silent failures are fatal, only no-data is nullable');
  } else {
    ++failed; console.error('FAIL UC049-READ: unsafe notification source lookup');
  }
}
// Fiscal PDF bytes must never be opened via a second unsafe file reader.
if (sources.composer !== undefined) {
  const c = sources.composer;
  const begin = c.indexOf('private function readyInvoicePdf(');
  const end = c.indexOf('private function find(', begin);
  const read = begin >= 0 && end > begin ? c.slice(begin, end) : '';
  if (read.includes('new PrivateDocumentStore($root)')
      && read.includes('->readVerified($path, $storedHash)')
      && !read.includes('file_get_contents(')
      && !read.includes('realpath(')) {
    ++passed; console.log('PASS UC049-CUSTODY: canonical private read, no parallel filesystem bypass');
  } else {
    ++failed; console.error('FAIL UC049-CUSTODY: fiscal attachment bypasses canonical private custody');
  }
}
// The historical GROUP branch empties invoiceIds but the shared tail adds
// non-null UUID_FACTURA; PR #1017 owns the missing explicit guard.
// This is a reported blocker, not a competing runtime fix.
if (sources.composer !== undefined) {
  const composer = sources.composer;
  const start = composer.indexOf("} elseif ($code === 'GROUP_RECEIPT_CONFIRMED')");
  const end = composer.indexOf("} elseif ($code === 'GIFT_PAYMENT_CONFIRMED')", start);
  const group = start >= 0 && end > start ? composer.slice(start, end) : '';
  const sharedPdf = composer.includes('$invoiceIds[] = $uuidFactura;');
  const hasGroupNullGuard = group.includes("($row['UUID_FACTURA'] ?? '')") && group.includes("!== ''");
  if (sharedPdf && !hasGroupNullGuard) {
    console.warn('KNOWN-GAP UC049-G1 / owner #1017: GROUP can reach shared PDF attachment without explicit UUID_FACTURA guard');
    if (strict) failed++;
  } else if (!group) {
    console.warn('REVIEW UC049-G1: GROUP branch changed; recipient/PDF authorization needs re-audit');
    if (strict) failed++;
  } else {
    console.log('PASS UC049-G1: group fiscal-invoice field guard (static)');
    passed++;
  }
}
// PACK invoice PDFs may have a different confirmed fiscal recipient than the
// student who receives the commercial receipt. Legacy inscription email and a
// matching outbox hash prove routing consistency, NOT a right to fiscal bytes.
// Do not create a second composer: the PACK/GRUP compositor owner #976 should
// verify each invoice's frozen fiscal contact before adding attachments.
if (sources.composer !== undefined) {
  const composer = sources.composer;
  const start = composer.indexOf("if (in_array($code, ['PACK_PAYMENT_CONFIRMED', 'PACK_RECEIPT_CONFIRMED'], true))");
  const end = composer.indexOf("} elseif ($code === 'GROUP_RECEIPT_CONFIRMED')", start);
  const pack = start >= 0 && end > start ? composer.slice(start, end) : '';
  const appendsPackInvoices = pack.includes('$invoiceIds[] = (string) $allocation[\'uuid_factura\'];')
      || pack.includes('$invoiceIds[] = (string) $row[\'UUID_FACTURA\'];');
  const opensPrivatePdf = composer.includes('$this->readyInvoicePdf($sif, $uuid, $documentRoot)');
  const verifyBeforeRead = composer.indexOf('$fiscalAttachmentGuard->assertCanAttach($sif, $uuid, $recipient);');
  const pdfRead = composer.indexOf('$this->readyInvoicePdf($sif, $uuid, $documentRoot)');
  const hasExplicitFiscalContactGate = composer.includes('new Uc049FiscalAttachmentRecipientGuard()')
      && verifyBeforeRead >= 0 && pdfRead > verifyBeforeRead;
  if (appendsPackInvoices && opensPrivatePdf && !hasExplicitFiscalContactGate) {
    console.warn('KNOWN-GAP UC049-G7 / owner #976: PACK receipt mailbox is not verified against each frozen fiscal invoice before attachments');
    if (strict) failed++;
  } else if (!pack) {
    console.warn('REVIEW UC049-G7: PACK composer changed, re-audit the invoice recipient/attachment policy');
    if (strict) failed++;
  } else if (hasExplicitFiscalContactGate) {
    console.log('PASS UC049-G7: all PACK/GIFT fiscal PDFs gated before custody bytes (structural only)');
    passed++;
  } else {
    console.log('PASS UC049-G7: PACK adds no private invoice attachments');
    passed++;
  }
}
console.log('UC-049 STRUCTURAL RESULT: ' + passed + ' PASS / ' + failed + ' FAIL' + (strict ? ' (strict)' : '') + '; native E2E/SMTP/MySQL NOT RUN');
process.exit(failed ? 1 : 0);
