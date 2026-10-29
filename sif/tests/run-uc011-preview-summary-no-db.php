<?php

declare(strict_types=1);

// UC-011 privacy-safe preview. Real production summary class, no DB/mbstring.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoicePreviewSummary;

$passed = 0;
$failures = [];
$run = static function (string $name, callable $body) use (&$passed, &$failures): void {
    try {
        $body();
        $passed++;
    } catch (Throwable $error) {
        $failures[] = $name . ':' . get_class($error);
    }
};
$ensure = static function (bool $condition): void {
    if (!$condition) {
        throw new RuntimeException('Preview contract mismatch');
    }
};

$input = [
    'num_visible' => 'A2024/00123',
    'type' => 'F1',
    'issue_date' => '2024-04-02 10:00:00',
    'payment_date' => '2024-04-18 12:30:00',
    'payment_status' => 'PAID',
    'ready_for_import' => true,
    'issuer' => ['nif' => 'SENSITIVE_ISSUER_NIF', 'name' => 'SENSITIVE_ISSUER_NAME'],
    'billing' => [
        'nif' => 'SENSITIVE_BILLING_NIF',
        'name' => 'SENSITIVE_BILLING_NAME',
        'address' => 'SENSITIVE_BILLING_ADDRESS',
        'email' => 'SENSITIVE_EMAIL@example.test',
    ],
    'totals' => ['total' => '100.00', 'taxable_base' => '100.00'],
    'lines' => [
        ['concept' => 'SENSITIVE_PRODUCT_NOTE', 'total' => '40.00'],
        ['concept' => 'SENSITIVE_EXTRA_NOTE', 'total' => '60.00'],
    ],
    'relations' => [
        ['source_type' => 'INSCRIPCIO', 'source_id' => 9123,
            'ds_order' => 'SENSITIVE_DS_ORDER'],
    ],
    'rectification' => null,
    'document' => ['path' => '/SENSITIVE_PRIVATE_PATH.pdf', 'hash' => str_repeat('a', 64)],
];
$summary = HistoricalInvoicePreviewSummary::fromPayload($input);
$json = json_encode($summary, JSON_THROW_ON_ERROR);

$run('dry-run-not-approvable', static fn () => $ensure(
    $summary['dry_run'] === true && $summary['ready_for_import'] === false
));
$run('canonical-historical-states', static fn () => $ensure(
    $summary['source_channel'] === 'MIGRACIO'
    && $summary['invoice_status'] === 'HISTORICAL'
    && $summary['aeat_status'] === 'NO_VERIFACTU'
));
$run('total-and-dates-visible', static fn () => $ensure(
    $summary['total'] === '100.00'
    && $summary['taxable_base'] === '100.00'
    && $summary['issue_date'] === '2024-04-02 10:00:00'
));
$run('line-and-relation-counts-visible', static fn () => $ensure(
    $summary['line_count'] === 2 && $summary['source_relation_count'] === 1
));
$run('document-not-declared-custodied', static fn () => $ensure(
    $summary['document_custody_verified'] === false
));
$run('payment-date-not-banking-proof', static fn () => $ensure(
    $summary['payment_date_recorded'] === true
    && $summary['payment_proven'] === false
    && !array_key_exists('payment_status', $summary)
));
$run('private-identities-redacted', static function () use ($json, $ensure): void {
    foreach ([
        'SENSITIVE_ISSUER_NIF', 'SENSITIVE_ISSUER_NAME',
        'SENSITIVE_BILLING_NIF', 'SENSITIVE_BILLING_NAME',
        'SENSITIVE_BILLING_ADDRESS', 'SENSITIVE_EMAIL',
        'SENSITIVE_PRIVATE_PATH', 'SENSITIVE_DS_ORDER',
        'SENSITIVE_PRODUCT_NOTE', 'SENSITIVE_EXTRA_NOTE',
    ] as $secret) {
        $ensure(!str_contains($json, $secret));
    }
});
$run('no-source-or-provider-identifiers', static fn () => $ensure(
    !str_contains($json, '9123') && !array_key_exists('billing', $summary)
    && !array_key_exists('issuer', $summary)
    && !array_key_exists('document', $summary)
));
$run('no-originals-A', static fn () => $ensure(
    $summary['reviewed_originals_declared'] === 0
));
$run('two-originals-R-only-count-shown', static function () use ($input, $ensure): void {
    $r = $input;
    $r['num_visible'] = 'R2024/00005';
    $r['type'] = 'R4';
    $r['rectification'] = ['originals' => [
        ['original_uuid_factura' => 'SENSITIVE_UUID_1'],
        ['original_uuid_factura' => 'SENSITIVE_UUID_2'],
    ]];
    $preview = HistoricalInvoicePreviewSummary::fromPayload($r);
    $ensure($preview['reviewed_originals_declared'] === 2);
    $ensure(!str_contains(json_encode($preview, JSON_THROW_ON_ERROR), 'SENSITIVE_UUID'));
});
$run('one-original-R-only-count-shown', static function () use ($input, $ensure): void {
    $r = $input;
    $r['num_visible'] = 'R2024/00005';
    $r['rectification'] = ['original_uuid_factura' => 'SENSITIVE_UUID'];
    $preview = HistoricalInvoicePreviewSummary::fromPayload($r);
    $ensure($preview['reviewed_originals_declared'] === 1);
});
$run('payment-date-absent-is-not-payment', static function () use ($input, $ensure): void {
    $r = $input;
    unset($r['payment_date']);
    $preview = HistoricalInvoicePreviewSummary::fromPayload($r);
    $ensure(!$preview['payment_date_recorded'] && !$preview['payment_proven']);
});
$run('noncanonical-number-rejected', static function () use ($input, $ensure): void {
    $r = $input;
    $r['num_visible'] = "A2024/123\nPRIVATE";
    try {
        HistoricalInvoicePreviewSummary::fromPayload($r);
    } catch (SifException $error) {
        $ensure($error->getCode() === 422);
        return;
    }
    throw new RuntimeException('Invalid visible number accepted');
});
$run('missing-number-rejected', static function () use ($input, $ensure): void {
    $r = $input;
    unset($r['num_visible']);
    try {
        HistoricalInvoicePreviewSummary::fromPayload($r);
    } catch (SifException $error) {
        $ensure($error->getCode() === 422);
        return;
    }
    throw new RuntimeException('Missing visible number accepted');
});

echo json_encode([
    'suite' => 'uc011-privacy-safe-preview',
    'passed' => $passed,
    'failed' => count($failures),
    'failures' => $failures,
    'real_mysql' => false,
    'source_data_displayed' => false,
], JSON_THROW_ON_ERROR), "\n";
exit($passed === 14 && $failures === [] ? 0 : 1);
