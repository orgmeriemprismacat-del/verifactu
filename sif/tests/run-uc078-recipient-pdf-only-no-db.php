<?php

declare(strict_types=1);

// UC-078 signed document-delivery policy, pure regression for the agreed
// recipient format. No DB, filesystem, HTTP, PDF engine, AEAT or flags.
if (PHP_SAPI !== 'cli') {
    exit(2);
}

require dirname(__DIR__) . '/src/Contract/DocumentAuthorizationPolicyInterface.php';
require dirname(__DIR__) . '/src/Service/ResolvedDocumentAuthorizationPolicy.php';

use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;

$policy = new ResolvedDocumentAuthorizationPolicy();
$uuid = '8c2e0c4a-0478-4f3a-afe1-ef078f1a9bcd';
$other = 'bc2e0c4a-0436-4f3a-afe1-ef036f1a9bcd';
$invoice = ['UUID_FACTURA' => $uuid];
$full = ['invoice_scope' => ['invoices' => [$uuid => 'FULL']]];
$globalFull = ['invoice_scope' => ['all' => true, 'projection' => 'FULL']];
$minimal = ['invoice_scope' => ['invoices' => [$uuid => 'MINIMAL']]];

$checks = [
    'PDF with invoice FULL' => [$full, 'PDF', true],
    'lowercase pdf with invoice FULL' => [$full, 'pdf', true],
    'mixed-case Pdf with invoice FULL' => [$full, 'Pdf', true],
    'PDF with global FULL' => [$globalFull, 'PDF', true],
    'PDF with MINIMAL' => [$minimal, 'PDF', false],
    'PDF with no scope' => [[], 'PDF', false],
    'PDF with another invoice FULL' => [['invoice_scope' => ['invoices' => [$other => 'FULL']]], 'PDF', false],
    'XML with invoice FULL' => [$full, 'XML', false],
    'XML with global FULL' => [$globalFull, 'XML', false],
    'QR PNG with invoice FULL' => [$full, 'QR', false],
    'QR PNG with global FULL' => [$globalFull, 'QR', false],
    'unknown binary with invoice FULL' => [$full, 'BIN', false],
    'empty type with invoice FULL' => [$full, '', false],
    'whitespace type with invoice FULL' => [$full, ' PDF ', false],
    'missing type with invoice FULL' => [$full, null, false],
    'array type with invoice FULL' => [$full, ['PDF'], false],
];

$failed = 0;
foreach ($checks as $name => [$actor, $type, $expected]) {
    $document = ['UUID_FACTURA' => $uuid];
    if ($type !== null) {
        $document['TIPUS'] = $type;
    }
    try {
        $actual = $policy->canDownload($actor, $invoice, [], $document);
        if ($actual !== $expected) {
            throw new RuntimeException('Expected ' . ($expected ? 'ALLOW' : 'DENY') . ', received ' . ($actual ? 'ALLOW' : 'DENY'));
        }
        echo '[PASS] ', $name, PHP_EOL;
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, '[FAIL] ' . $name . ': ' . $error->getMessage() . PHP_EOL);
    }
}

echo 'UC-078 PDF-only recipient delivery: ', count($checks) - $failed, '/', count($checks), ' PASS', PHP_EOL;
exit($failed === 0 ? 0 : 1);
