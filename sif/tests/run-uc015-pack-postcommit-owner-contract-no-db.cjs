'use strict';

// UC-015 owner boundaries: read-only structural regression, NO SIF, WEB,
// MySQL, Redis, bank, SMTP, callbacks, PDF/QR, AEAT or remote side effects.
// Native PHP/MySQL and callback replay are independent validation gates.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');

const pack = read('sif/src/Service/RedsysPackInvoiceService.php');
const notifications = read('sif/src/Service/PackPaymentNotificationService.php');
const worker = read('sif/src/Service/RedsysLegacySyncingProcessor.php');
const sync = read('sif/src/Service/LegacySyncService.php');
const packCli = read('sif/scripts/process-redsys-pack.php');
const manual = read('sif/src/Service/ManualCourseReceiptDeliveryWorker.php');

const cases = [
  ['PACK settlement owns a confirmed receipt and its fund allocation',
    pack.includes("return 'PACK';")
      && pack.includes("mode' => 'PACK_FULL_PAYMENT'")
      && pack.includes('issueAndAttribute(')
      && pack.includes('PaymentFundAttributionIntegrityGuard')],
  ['Atomic PACK outbox is enqueued inside the settlement callback',
    pack.includes('atomicPackNotification(')
      && pack.includes('enqueueSharedReceipt(')
      && pack.includes('The notification MUST be enqueued by the SIF settlement transaction')],
  ['PACK-specific notifications have stable bank-order idempotency',
    notifications.includes("'NOTIFY|PACK_PAYMENT_CONFIRMED|ORDER:'")
      && notifications.includes("'NOTIFY|PACK_RECEIPT_CONFIRMED|ORDER:'")
      && notifications.includes("'PACK_PAYMENT_CONFIRMED'")
      && notifications.includes("'PACK_RECEIPT_CONFIRMED'")
      && notifications.includes("'REDSYS|' . $dsOrder")],
  ['PACK receipt outbox validates the existing confirmed CHARGE',
    notifications.includes('FOR UPDATE')
      && notifications.includes("'CONFIRMED'")
      && notifications.includes("'CHARGE'")
      && notifications.includes('PACK outbox amount differs from confirmed CHARGE')],
  ['Legacy WEB projection happens after SIF settles the PACK',
    worker.indexOf('$result = $this->inner->process($sifDb, $job)')
       < worker.indexOf('$this->legacySync->syncPackFullPayment(')
      && worker.includes("($sync['mode'] ?? '') === 'PACK_FULL_PAYMENT'")
      && worker.includes('legacy_sync_executed')],
  ['UC-047 dedicated writer remains optional when cutover flag is OFF',
    worker.includes("getenv('SIF_UC047_WEB_WRITE_ENABLED') !== '1'")
      && worker.includes('assertJournalWriterReady(')
      && worker.includes('maybeProjectSummary(')
      && !worker.includes('if ($projects) {')],
  ['UC-047 explicit writer is a separate postcommit PDO when enabled',
    worker.includes('$this->summaryWriterDb === $this->legacyDb')
      && worker.includes('$this->summaryWriterDb === $sifDb')
      && worker.includes('$this->summaryWriterDb->inTransaction()')],
  ['Legacy summary projection requires committed SIF context when provided',
    sync.includes('public function syncAfterSifSuccess(')
      && sync.includes('if ($sifDb !== null) {')
      && sync.includes('new LegacySummaryRecoveryService(')
      && sync.includes('public function refreshPaymentSummaries(')],
  ['Manual PACK CLI requires explicit legacy sync and follows SIF settlement',
    packCli.includes("$syncLegacy = in_array('--sync-legacy'")
      && packCli.indexOf('$service->issueFromIntentSnapshot(')
       < packCli.indexOf('$legacySyncService->syncPackFullPayment(')
      && packCli.includes('Uc047LegacyWebWriterConnection::open(')],
  ['UC-058 manual notices cannot consume PACK notification templates',
    manual.includes("'MANUAL_COURSE_RECEIPT'")
      && manual.includes("'MANUAL_INSTALLMENT_RECEIPT'")
      && manual.includes("'NOT_MANUAL_RECEIPT'")
      && !manual.includes("'PACK_PAYMENT_CONFIRMED'")
      && !manual.includes("'PACK_RECEIPT_CONFIRMED'")],
];
let passes = 0;
for (const [name, ok] of cases) {
  try {
    assert.ok(ok, name);
    ++passes;
    console.log('PASS: ' + name);
  } catch {
    console.error('FAIL: ' + name);
  }
}
console.log(JSON.stringify({
  uc: 'UC-015', category: 'source_only_postcommit_owner_boundary',
  passed: passes, total: cases.length,
  phpExecuted: false, mysqlExecuted: false, e2eExecuted: false,
  status: passes === cases.length ? 'STATIC_PASS' : 'STATIC_FAIL'
}));
if (passes !== cases.length) process.exitCode = 1;
