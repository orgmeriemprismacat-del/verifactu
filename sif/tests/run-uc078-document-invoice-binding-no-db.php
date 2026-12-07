<?php

declare(strict_types=1);

// UC-078: authorization-policy identity binding (not a document-format gate).
// Pure synthetic fixtures; no PDO, HMAC, HTTP, filesystem, SMTP or fiscal writes.
if (PHP_SAPI !== 'cli') {
    exit(2);
}

require dirname(__DIR__) . '/src/Contract/DocumentAuthorizationPolicyInterface.php';
require dirname(__DIR__) . '/src/Service/ResolvedDocumentAuthorizationPolicy.php';

use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;

$policy = new ResolvedDocumentAuthorizationPolicy();
$a = '8c2e0c4a-0478-4f3a-afe1-ef078f1a9bcd';
$b = 'bc2e0c4a-0436-4f3a-afe1-ef036f1a9bcd';
$invoice = ['UUID_FACTURA' => $a];
$document = ['UUID_FACTURA' => $a, 'TIPUS' => 'PDF'];
$full = ['invoice_scope' => ['invoices' => [$a => 'FULL']]];
$minimal = ['invoice_scope' => ['invoices' => [$a => 'MINIMAL']]];
$globalFull = ['invoice_scope' => ['all' => true, 'projection' => 'FULL']];
$globalMinimal = ['invoice_scope' => ['all' => true, 'projection' => 'MINIMAL']];

// Do not test XML/QR availability here: UC-080 owns the delivery-format
// guard and the precise fiscal_document_access denial reason.
$cases = [
    'matching document UUID and FULL scope' => [$full, $invoice, $document, true],
    'matching document UUID and global FULL' => [$globalFull, $invoice, $document, true],
    'uppercase document UUID is same canonical identity' => [$full, $invoice, ['UUID_FACTURA' => strtoupper($a), 'TIPUS' => 'PDF'], true],
    'uppercase invoice UUID with matching FULL scope' => [
        ['invoice_scope' => ['invoices' => [strtoupper($a) => 'FULL']]],
        ['UUID_FACTURA' => strtoupper($a)], $document, true,
    ],
    'different document UUID blocked with invoice FULL' => [$full, $invoice, ['UUID_FACTURA' => $b, 'TIPUS' => 'PDF'], false],
    'different document UUID blocked with global FULL' => [$globalFull, $invoice, ['UUID_FACTURA' => $b, 'TIPUS' => 'PDF'], false],
    'missing document UUID blocked' => [$full, $invoice, ['TIPUS' => 'PDF'], false],
    'null document UUID blocked' => [$full, $invoice, ['UUID_FACTURA' => null, 'TIPUS' => 'PDF'], false],
    'empty document UUID blocked' => [$full, $invoice, ['UUID_FACTURA' => '', 'TIPUS' => 'PDF'], false],
    'whitespace document UUID blocked' => [$full, $invoice, ['UUID_FACTURA' => ' ' . $a, 'TIPUS' => 'PDF'], false],
    'numeric document UUID blocked' => [$full, $invoice, ['UUID_FACTURA' => 5, 'TIPUS' => 'PDF'], false],
    'array document UUID blocked' => [$full, $invoice, ['UUID_FACTURA' => [$a], 'TIPUS' => 'PDF'], false],
    'missing invoice UUID blocked' => [$globalFull, [], $document, false],
    'empty invoice UUID blocked' => [$globalFull, ['UUID_FACTURA' => ''], $document, false],
    'numeric invoice UUID blocked' => [$globalFull, ['UUID_FACTURA' => 5], $document, false],
    'wrong invoice scope blocked' => [['invoice_scope' => ['invoices' => [$b => 'FULL']]], $invoice, $document, false],
    'MINIMAL blocked' => [$minimal, $invoice, $document, false],
    'global MINIMAL blocked' => [$globalMinimal, $invoice, $document, false],
    'no actor scope blocked' => [[], $invoice, $document, false],
    'explicit MINIMAL overrides global FULL' => [
        ['invoice_scope' => ['invoices' => [$a => 'MINIMAL'], 'all' => true, 'projection' => 'FULL']],
        $invoice, $document, false,
    ],
];

$passed = 0;
$failed = 0;
foreach ($cases as $label => [$actor, $targetInvoice, $targetDocument, $expected]) {
    try {
        $actual = $policy->canDownload($actor, $targetInvoice, [], $targetDocument);
        if ($actual !== $expected) {
            throw new RuntimeException('Expected ' . ($expected ? 'ALLOW' : 'DENY') . ', got ' . ($actual ? 'ALLOW' : 'DENY'));
        }
        ++$passed;
        echo '[PASS] ', $label, PHP_EOL;
    } catch (Throwable $e) {
        ++$failed;
        fwrite(STDERR, '[FAIL] ' . $label . ': ' . $e->getMessage() . PHP_EOL);
    }
}
echo "UC-078 document/invoice binding: {$passed}/", count($cases), " PASS, {$failed} FAIL\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
