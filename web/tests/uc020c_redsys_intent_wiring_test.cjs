'use strict';
// UC-020c cross-host plumbing contract. These are source assertions, NOT a
// Redsys transaction, a PHP runtime test or an E2E fiscal qualification.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = rel => fs.readFileSync(path.join(root, rel), 'utf8');
const api = read('sif/public/api/redsys/course-intent.php');
const checkout = read('sif/src/Service/RedsysCoursePaymentIntentService.php');
const intent = read('sif/src/Service/RedsysPaymentIntentService.php');
const validator = read('sif/src/Service/CourseIntentSnapshotValidator.php');
const reader = read('sif/src/Repository/LegacyCourseSnapshotRepository.php');
const temporal = read('sif/src/Repository/TemporalCourseSnapshotReader.php');
const invoice = read('sif/src/Service/RedsysCourseInvoiceService.php');
const builder = read('sif/src/Service/LegacyCourseInvoicePayloadBuilder.php');
const splitter = read('sif/src/Service/InvoiceDiscountLineSplitter.php');
let checks = 0;
function check(ok, description) { assert.ok(ok, description); checks++; }

check(api.includes('new LegacyCourseSnapshotRepository()'),
    'signed PAY course intent uses canonical WEB snapshot repository');
check(api.includes('createForPayCheckout($sifDb, $legacyDb'),
    'PAY entry does not bypass canonical course checkout');
check(checkout.includes('loadCourseContextByIdpag($legacyDb, $idpag)'),
    'canonical course context is loaded from WEB');
check(checkout.includes('$snapshot = $context;') &&
    checkout.includes("$snapshot['payment'] = ["),
    'frozen commercial discount context is preserved when staging receipt');
check(checkout.includes("'source_type' => 'CURS'") &&
    checkout.includes("'snapshot' => $snapshot"),
    'persisted SIF intent captures the full frozen contract');
check(checkout.includes('CourseReceiptCoveragePlanner') &&
    checkout.includes('CourseBeforePaymentCollectionGuard'),
    'preissued invoice and covered receipts are not silently re-invoiced');
check(checkout.includes('findUnnotifiedBySource') &&
    checkout.includes('assertPrePayIntentReusable'),
    'stale/duplicate Redsys intents need reconciliation');
check(intent.includes("if ($sourceType === 'CURS')") &&
    intent.includes('$this->courseSnapshots->validate($snapshot, $idpag, $sourceId, $expectedAmount)'),
    'intent validates fiscal contract and bank amount before persist');
check(intent.includes("'snapshot_json' => $snapshotJson"),
    'frozen discount is carried in signed-intent persisted snapshot');
check(validator.includes("$discount = $snapshot['discount'] ?? null") &&
    validator.includes('baseCents - $discountCents !== $contractCents'),
    'intent commercial discount must reconcile gross/net');
check(validator.includes('paidBeforeCents + $receiptCents > $contractCents'),
    'installments cannot collect more than frozen net contract');

check(reader.includes('TemporalCourseSnapshotReader') &&
    reader.includes('TemporalCourseSnapshotPolicy::fromRow'),
    'SIF entry consumes immutable commercial evidence');
check(reader.includes("getenv('SIF_COURSE_TEMPORAL_SNAPSHOT_READ_ENABLED') === '1'"),
    'standalone temporal feature gate defaults OFF');
check(temporal.includes('WHERE ID_INSC = ?') &&
    temporal.includes('Multiple frozen temporal snapshots for inscription'),
    'reader never picks arbitrary data for duplicated ID_INSC');
check(!temporal.includes('FROM descomptes'),
    'SIF reader does not re-read mutable promotion rules');

check(invoice.includes('issueFromIntentSnapshot(') &&
    invoice.includes('$invoiceSnapshot = $snapshot'),
    'callback/worker invoice originates from the same frozen intent');
check(invoice.includes("$invoiceSnapshot['payment']['paid_before']") &&
    invoice.includes('$snapshot[\'payment\'][\'covered_before\']'),
    'invoice fractional discount uses prior fiscal coverage');
check(invoice.includes('$this->legacyPayloads->build($invoiceSnapshot)'),
    'frozen commercial discount reaches invoice builder');
check(invoice.includes('issueCourseInstallmentInvoice'),
    'fractional payment follows canonical atomic invoice coverage');
check(builder.includes("$discount = $snapshot['discount'] ?? null") &&
    builder.includes('CourseInstallmentDiscountAllocator'),
    'builder does not recalculate discount from the current catalogue');
check(builder.includes('TemporalCourseInvoiceSnapshotGuard::assertReady($snapshot)'),
    'final invoice builder also rejects net-only or forged temporal snapshots');
check(builder.indexOf('TemporalCourseInvoiceSnapshotGuard::assertReady($snapshot)') <
      builder.indexOf('$amounts = $this->lineAmounts('),
    'fiscal temporal guard runs before any monetary line calculation');
check(builder.includes('new InvoiceDiscountLineSplitter()'),
    'builder splits gross course and negative discount into fiscal lines');
check(splitter.includes("$minus = '-' . $this->money($amount)") &&
    splitter.includes("'discount_origin' => $origin"),
    'negative line records exact reduction origin');
check(splitter.includes("if ($sum !== $discount)") &&
    splitter.includes('Invoice discount components do not sum'),
    'discount split never inflates the fiscal total');
check(!invoice.includes('UPDATE factures SET') && !invoice.includes('FROM descomptes'),
    'SIF invoice service does not resurrect legacy fiscal price mutation');

console.log('UC-020c WEB → PAY → Redsys intent → SIF invoice wiring: ' +
    checks + ' PASS (static only)');
