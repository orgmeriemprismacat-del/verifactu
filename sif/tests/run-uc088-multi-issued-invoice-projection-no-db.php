<?php

declare(strict_types=1);

// UC-088: one real receipt, several already-issued fiscal invoices.
// Pure projection only; never creates a CHARGE, an F1, or a bank notification.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptFiscalDocuments;

$passed = 0;
$check = static function (bool $valid, string $label) use (&$passed): void {
    if (!$valid) {
        throw new RuntimeException('UC-088 multi-issued projection FAIL: ' . $label);
    }
    ++$passed;
};
$reject = static function (callable $fn, int $code, string $label) use ($check): void {
    try {
        $fn();
    } catch (SifException $e) {
        $check($e->getCode() === $code, $label . ' HTTP/domain code');
        return;
    }
    throw new RuntimeException('UC-088 multi-issued projection FAIL: accepted ' . $label);
};

$a = '11111111-1111-4111-8111-111111111111';
$b = '22222222-2222-4222-8222-222222222222';
$c = '33333333-3333-4333-8333-333333333333';
$rows = [
    ['uuid_factura' => $a, 'NUM_VISIBLE' => 'A-1', 'ESTAT_FACTURA' => 'ISSUED',
     'ESTAT_COBRAMENT' => 'PARTIAL', 'ESTAT_AEAT' => 'PENDING'],
    ['uuid_factura' => $b, 'NUM_VISIBLE' => 'A-2', 'ESTAT_FACTURA' => 'ISSUED',
     'ESTAT_COBRAMENT' => 'PAID', 'ESTAT_AEAT' => 'ACCEPTED'],
];
$base = [
    'uuid_payment' => $c,
    'new_invoice_uuid' => null,
    'uuid_factura' => $c, 'num_visible' => 'STALE',
    'status' => ['invoice' => 'WRONG'],
    'fiscal_status' => ['invoice' => 'STALE'],
    'invoice_allocations' => [
        ['uuid_factura' => $a, 'amount' => '0.01'],
        ['uuid_factura' => $b, 'amount' => '0.02'],
    ],
];
$projected = SharedReceiptFiscalDocuments::project($base, '0.03', $rows);
$check($projected['fiscal_document_count'] === 2 && $projected['fiscal_document_scope'] === 'MULTIPLE',
    'two issued fiscal invoices, one receipt');
$check($projected['status'] === 'PROCESSED' && !isset($projected['fiscal_status']),
    'terminal worker status is scalar and stale single-invoice status removed');
$check($projected['uuid_factura'] === $a && $projected['num_visible'] === 'A-1',
    'scalar legacy anchor is first invoice only');
$check($projected['fiscal_documents'][0]['allocated_amount'] === '0.01'
    && $projected['fiscal_documents'][1]['allocated_amount'] === '0.02',
    'no rounding or new invoice allocation');
$check($projected['fiscal_documents'][0]['status']['payment'] === 'PARTIAL'
    && $projected['fiscal_documents'][1]['status']['aeat'] === 'ACCEPTED',
    'each invoice retains its distinct fiscal/payment/AEAT status');
$check($projected['uuid_payment'] === $c, 'single immutable payment identity preserved');
$check(SharedReceiptFiscalDocuments::project($base, '0.03', array_reverse($rows)) === $projected,
    'projection independent of SQL fiscal-row iteration order');
$withNew = $base;
$withNew['new_invoice_uuid'] = $b;
$anchored = SharedReceiptFiscalDocuments::project($withNew, '0.03', $rows);
$check($anchored['uuid_factura'] === $b && $anchored['num_visible'] === 'A-2'
    && $anchored['fiscal_documents'][0]['uuid_factura'] === $a,
    'new F1 anchor has priority without concealing other documents');
$single = $base;
$single['invoice_allocations'] = [['uuid_factura' => $a, 'amount' => '0.03']];
$one = SharedReceiptFiscalDocuments::project($single, '0.03', [$rows[0]]);
$check($one['fiscal_document_count'] === 1 && $one['fiscal_document_scope'] === 'SINGLE'
    && $one['fiscal_status']['invoice'] === 'ISSUED', 'single-invoice compatibility preserved');
$upper = $base;
$upper['invoice_allocations'][0]['uuid_factura'] = strtoupper($a);
$check(SharedReceiptFiscalDocuments::project($upper, '0.03', $rows)['fiscal_documents'][0]['uuid_factura'] === $a,
    'canonical UUID casing used when projecting immutable allocation');

$bad = $base; $bad['invoice_allocations'][] = $bad['invoice_allocations'][0];
$reject(fn () => SharedReceiptFiscalDocuments::project($bad, '0.04', $rows), 409, 'same fiscal invoice allocated twice');
$reject(fn () => SharedReceiptFiscalDocuments::project($base, '0.03', [$rows[0], $rows[0]]), 409, 'duplicate fiscal row');
$reject(fn () => SharedReceiptFiscalDocuments::project($base, '0.03', [$rows[0]]), 409, 'missing fiscal document');
$reject(fn () => SharedReceiptFiscalDocuments::project($single, '0.03', $rows), 409, 'extraneous fiscal document');
$reject(fn () => SharedReceiptFiscalDocuments::project($base, '0.04', $rows), 409, 'receipt amount differs from sum');
$bad = $base; $bad['invoice_allocations'][0]['amount'] = '0.001';
$reject(fn () => SharedReceiptFiscalDocuments::project($bad, '0.03', $rows), 422, 'subcent amount');
$bad = $base; $bad['invoice_allocations'][0]['amount'] = 0.01;
$reject(fn () => SharedReceiptFiscalDocuments::project($bad, '0.03', $rows), 422, 'float allocation');
$bad = $base; $bad['invoice_allocations'][0]['amount'] = '0.00';
$reject(fn () => SharedReceiptFiscalDocuments::project($bad, '0.03', $rows), 409, 'zero allocation');
$bad = $rows; $bad[1]['ESTAT_FACTURA'] = 'DRAFT';
$reject(fn () => SharedReceiptFiscalDocuments::project($base, '0.03', $bad), 409, 'unissued F1');
$bad = $rows; $bad[1]['NUM_VISIBLE'] = '';
$reject(fn () => SharedReceiptFiscalDocuments::project($base, '0.03', $bad), 409, 'invoice without visible number');
$bad = $base; $bad['new_invoice_uuid'] = $c;
$reject(fn () => SharedReceiptFiscalDocuments::project($bad, '0.03', $rows), 409, 'new F1 not in allocations');
$bad = $base; $bad['invoice_allocations'][0]['uuid_factura'] = 'invalid-uuid';
$reject(fn () => SharedReceiptFiscalDocuments::project($bad, '0.03', $rows), 422, 'malformed invoice UUID');
$reject(fn () => SharedReceiptFiscalDocuments::project(['invoice_allocations' => []], '0.03', []), 409, 'no fiscal allocations');

echo "UC-088 multi-issued F1 projection: {$passed} PASS, 0 FAIL (pure, no DB)\n";
