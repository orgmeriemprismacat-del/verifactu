<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedReceiptFiscalDocuments;

$passed = 0;
$check = static function (string $label, callable $run) use (&$passed): void {
    if (!$run()) throw new RuntimeException('FAIL: ' . $label);
    ++$passed;
    echo 'PASS ' . $label . PHP_EOL;
};
$reject = static function (string $label, callable $run, int $code) use ($check): void {
    $check($label, static function () use ($run, $code): bool {
        try {
            $run();
        } catch (SifException $e) {
            return $e->getCode() === $code;
        }
        return false;
    });
};
$a = '11111111-1111-4111-8111-111111111111';
$b = '22222222-2222-4222-8222-222222222222';
$c = '33333333-3333-4333-8333-333333333333';
$invoice = static fn (string $uuid, string $num): array => [
    'uuid_factura' => $uuid, 'NUM_VISIBLE' => $num,
    'ESTAT_FACTURA' => 'ISSUED', 'ESTAT_COBRAMENT' => 'PARTIAL',
    'ESTAT_AEAT' => 'PENDING',
];
$single = ['invoice_allocations' => [['uuid_factura' => $a, 'amount' => '200.00']], 'new_invoice_uuid' => $a];
$rows1 = [$invoice($a, 'A-1')];
$check('single invoice scalar compatibility', static function () use ($single, $rows1, $a): bool {
    $result = SharedReceiptFiscalDocuments::project($single, '200.00', $rows1);
    return $result['uuid_factura'] === $a && $result['num_visible'] === 'A-1'
        && $result['status'] === 'PROCESSED'
        && $result['fiscal_status']['invoice'] === 'ISSUED'
        && $result['fiscal_document_count'] === 1;
});
$shared = ['invoice_allocations' => [
    ['uuid_factura' => $a, 'amount' => '100.00'],
    ['uuid_factura' => $b, 'amount' => '100.00'],
], 'new_invoice_uuid' => null, 'uuid_factura' => $a, 'num_visible' => 'WRONG', 'status' => ['invoice' => 'ISSUED']];
$rows2 = [$invoice($a, 'A-1'), $invoice($b, 'A-2')];
$check('one charge multiple preissued invoices', static function () use ($shared, $rows2): bool {
    $result = SharedReceiptFiscalDocuments::project($shared, '200.00', $rows2);
    return $result['fiscal_document_count'] === 2
        && $result['fiscal_document_scope'] === 'MULTIPLE'
        && $result['status'] === 'PROCESSED'
        && !isset($result['fiscal_status'])
        && $result['uuid_factura'] === $result['fiscal_documents'][0]['uuid_factura']
        && $result['num_visible'] === 'A-1'
        && $result['fiscal_documents'][0]['allocated_amount'] === '100.00'
        && $result['fiscal_documents'][1]['num_visible'] === 'A-2';
});
$mix = $shared;
$mix['new_invoice_uuid'] = $b;
$check('mixed old and new fiscal coverage', static function () use ($mix, $rows2): bool {
    $result = SharedReceiptFiscalDocuments::project($mix, '200.00', $rows2);
    return $result['fiscal_document_count'] === 2
        && $result['fiscal_document_scope'] === 'MULTIPLE'
        && $result['uuid_factura'] === $mix['new_invoice_uuid'];
});
$reject('no allocations', static fn () => SharedReceiptFiscalDocuments::project(['invoice_allocations' => []], '200.00', []), 409);
$reject('allocation array malformed', static fn () => SharedReceiptFiscalDocuments::project(['invoice_allocations' => 'bad'], '200.00', []), 409);
$reject('duplicate invoice allocation', static function () use ($a, $rows1): void {
    SharedReceiptFiscalDocuments::project(['invoice_allocations' => [
        ['uuid_factura' => $a, 'amount' => '100.00'],
        ['uuid_factura' => $a, 'amount' => '100.00'],
    ]], '200.00', $rows1);
}, 409);
$reject('missing fiscal document', static fn () => SharedReceiptFiscalDocuments::project($shared, '200.00', $rows1), 409);
$reject('extra fiscal document', static fn () => SharedReceiptFiscalDocuments::project($single, '200.00', $rows2), 409);
$reject('sum underpayment', static fn () => SharedReceiptFiscalDocuments::project($shared, '200.01', $rows2), 409);
$reject('sum overpayment', static fn () => SharedReceiptFiscalDocuments::project($shared, '199.99', $rows2), 409);
$reject('float money rejected', static function () use ($a, $rows1): void {
    SharedReceiptFiscalDocuments::project(['invoice_allocations' => [['uuid_factura' => $a, 'amount' => 200.0]]], '200.00', $rows1);
}, 422);
$reject('subcent rejected', static fn () => SharedReceiptFiscalDocuments::project($single, '200.001', $rows1), 422);
$reject('scientific notation rejected', static fn () => SharedReceiptFiscalDocuments::project($single, '2e2', $rows1), 422);
$reject('zero allocation rejected', static function () use ($single, $rows1): void {
    $bad = $single; $bad['invoice_allocations'][0]['amount'] = '0.00';
    SharedReceiptFiscalDocuments::project($bad, '200.00', $rows1);
}, 409);
$reject('foreign new F1 rejected', static function () use ($single, $rows1, $c): void {
    $bad = $single; $bad['new_invoice_uuid'] = $c;
    SharedReceiptFiscalDocuments::project($bad, '200.00', $rows1);
}, 409);
$reject('unissued invoice rejected', static function () use ($single, $rows1): void {
    $bad = $rows1; $bad[0]['ESTAT_FACTURA'] = 'DRAFT';
    SharedReceiptFiscalDocuments::project($single, '200.00', $bad);
}, 409);
$reject('missing visible number rejected', static function () use ($single, $rows1): void {
    $bad = $rows1; $bad[0]['NUM_VISIBLE'] = '';
    SharedReceiptFiscalDocuments::project($single, '200.00', $bad);
}, 409);
$reject('invalid uuid rejected', static function () use ($single, $rows1): void {
    $bad = $single; $bad['invoice_allocations'][0]['uuid_factura'] = 'not-uuid';
    SharedReceiptFiscalDocuments::project($bad, '200.00', $rows1);
}, 422);
$reject('missing AEAT status rejected', static function () use ($single, $rows1): void {
    $bad = $rows1; unset($bad[0]['ESTAT_AEAT']);
    SharedReceiptFiscalDocuments::project($single, '200.00', $bad);
}, 409);
$reject('duplicate fiscal document rejected', static function () use ($single, $rows1): void {
    SharedReceiptFiscalDocuments::project($single, '200.00', [$rows1[0], $rows1[0]]);
}, 409);
$check('canonical uppercase UUID projection', static function () use ($single, $rows1, $a): bool {
    $data = $single;
    $data['invoice_allocations'][0]['uuid_factura'] = strtoupper($a);
    return SharedReceiptFiscalDocuments::project($data, '200.00', $rows1)['uuid_factura'] === $a;
});
echo "UC-088 fiscal document projection: {$passed} PASS, 0 FAIL (pure, no DB)" . PHP_EOL;
