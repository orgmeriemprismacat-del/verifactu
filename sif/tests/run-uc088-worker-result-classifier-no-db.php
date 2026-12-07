<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\RedsysWorkerResultClassifier;
use Prisma\Sif\Service\SharedReceiptFiscalDocuments;

$passed = 0;
$check = static function (string $label, callable $test) use (&$passed): void {
    if ($test() !== true) {
        throw new RuntimeException('UC-088 result contract failed: ' . $label);
    }
    ++$passed;
    echo 'PASS ' . $label . PHP_EOL;
};

$uuidA = '11111111-1111-4111-8111-111111111111';
$uuidB = '22222222-2222-4222-8222-222222222222';
$paymentUuid = '33333333-3333-4333-8333-333333333333';
$fiscalRow = static fn (string $uuid, string $number): array => [
    'uuid_factura' => $uuid,
    'NUM_VISIBLE' => $number,
    'ESTAT_FACTURA' => 'ISSUED',
    'ESTAT_COBRAMENT' => 'PARTIAL',
    'ESTAT_AEAT' => 'PENDING',
];
$single = [
    'ok' => true, 'uuid_payment' => $paymentUuid, 'new_invoice_uuid' => $uuidA,
    'invoice_allocations' => [['uuid_factura' => $uuidA, 'amount' => '200.00']],
];
$multi = [
    'ok' => true, 'uuid_payment' => $paymentUuid, 'new_invoice_uuid' => null,
    'invoice_allocations' => [
        ['uuid_factura' => $uuidA, 'amount' => '100.00'],
        ['uuid_factura' => $uuidB, 'amount' => '100.00'],
    ],
];
$rows = [$fiscalRow($uuidA, 'A-1'), $fiscalRow($uuidB, 'A-2')];
$classifier = new RedsysWorkerResultClassifier();

$singleResult = SharedReceiptFiscalDocuments::project($single, '200.00', [$rows[0]]);
$check('single receipt PROCESSED without status-array cast', static fn (): bool =>
    $classifier->classify($singleResult) === 'PROCESSED'
);
$check('single invoice has its fiscal status separately', static fn (): bool =>
    $singleResult['status'] === 'PROCESSED'
    && $singleResult['fiscal_status']['invoice'] === 'ISSUED'
    && $singleResult['fiscal_document_scope'] === 'SINGLE'
);
$multiResult = SharedReceiptFiscalDocuments::project($multi, '200.00', $rows);
$check('one CHARGE two existing F1 remains PROCESSED', static fn (): bool =>
    $classifier->classify($multiResult) === 'PROCESSED'
);
$check('multiple invoices remain individually identifiable', static fn (): bool =>
    $multiResult['fiscal_document_count'] === 2
    && $multiResult['fiscal_document_scope'] === 'MULTIPLE'
    && !isset($multiResult['fiscal_status'])
    && count($multiResult['fiscal_documents']) === 2
);
$check('queue compatibility retains scalar invoice anchor', static fn (): bool =>
    $multiResult['uuid_factura'] === $uuidA
    && $multiResult['num_visible'] === 'A-1'
    && $multiResult['uuid_payment'] === $paymentUuid
);
$mixed = $multi;
$mixed['new_invoice_uuid'] = $uuidB;
$mixedResult = SharedReceiptFiscalDocuments::project($mixed, '200.00', $rows);
$check('mixed old and new F1 selects new anchor for legacy queue', static fn (): bool =>
    $mixedResult['uuid_factura'] === $uuidB
    && $classifier->classify($mixedResult) === 'PROCESSED'
);
$check('incident string terminal contract stays available', static fn (): bool =>
    $classifier->classify(['ok' => false, 'status' => 'INCIDENT']) === 'INCIDENT'
);
$check('retry string terminal contract stays available', static fn (): bool =>
    $classifier->classify(['ok' => false, 'status' => 'RETRY']) === 'RETRY'
);
$check('success without UUID payment still rejected', static function () use ($multiResult, $classifier): bool {
    $bad = $multiResult;
    unset($bad['uuid_payment']);
    try { $classifier->classify($bad); } catch (UnexpectedValueException) { return true; }
    return false;
});

echo "UC-088 Redsys terminal + fiscal projection: {$passed} PASS, 0 FAIL (pure no DB)" . PHP_EOL;
