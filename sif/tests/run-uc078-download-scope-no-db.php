<?php

declare(strict_types=1);

// Offline UC-078/UC-036 document access scope regression. No database,
// HTTP endpoint, HMAC key, files, invoices, notifications or external calls.
require dirname(__DIR__) . '/src/Contract/DocumentAuthorizationPolicyInterface.php';
require dirname(__DIR__) . '/src/Service/ResolvedDocumentAuthorizationPolicy.php';

use Prisma\Sif\Service\ResolvedDocumentAuthorizationPolicy;

$policy = new ResolvedDocumentAuthorizationPolicy();
$uuid = '8c2e0c4a-0478-4f3a-afe1-ef078f1a9bcd';
$other = 'bc2e0c4a-0436-4f3a-afe1-ef036f1a9bcd';
$invoice = ['UUID_FACTURA' => $uuid];
$document = ['UUID_FACTURA' => $uuid, 'TIPUS' => 'PDF'];
$cases = [
    'no actor invoice scope' => [[], $invoice, false],
    'non-array actor invoice scope' => [['invoice_scope' => 'FULL'], $invoice, false],
    'empty scope' => [['invoice_scope' => []], $invoice, false],
    'matching FULL allows PDF' => [['invoice_scope' => ['invoices' => [$uuid => 'FULL']]], $invoice, true],
    'matching lowercase full allows PDF' => [['invoice_scope' => ['invoices' => [$uuid => 'full']]], $invoice, true],
    'matching MINIMAL denies PDF' => [['invoice_scope' => ['invoices' => [$uuid => 'MINIMAL']]], $invoice, false],
    'unrelated FULL invoice denies PDF' => [['invoice_scope' => ['invoices' => [$other => 'FULL']]], $invoice, false],
    'case-mismatched invoice UUID denies PDF' => [['invoice_scope' => ['invoices' => [strtoupper($uuid) => 'FULL']]], $invoice, false],
    'global FULL allows PDF' => [['invoice_scope' => ['all' => true, 'projection' => 'FULL']], $invoice, true],
    'global MINIMAL denies PDF' => [['invoice_scope' => ['all' => true, 'projection' => 'MINIMAL']], $invoice, false],
    'truthy integer global switch denied' => [['invoice_scope' => ['all' => 1, 'projection' => 'FULL']], $invoice, false],
    'truthy string global switch denied' => [['invoice_scope' => ['all' => 'true', 'projection' => 'FULL']], $invoice, false],
    'explicit MINIMAL overrides global FULL' => [['invoice_scope' => ['invoices' => [$uuid => 'MINIMAL'], 'all' => true, 'projection' => 'FULL']], $invoice, false],
    'explicit FULL overrides global MINIMAL' => [['invoice_scope' => ['invoices' => [$uuid => 'FULL'], 'all' => true, 'projection' => 'MINIMAL']], $invoice, true],
    'empty invoice UUID denied' => [['invoice_scope' => ['all' => true, 'projection' => 'FULL']], [], false],
];
$passed = 0;
$failed = 0;
foreach ($cases as $label => [$actor, $target, $expected]) {
    try {
        $actual = $policy->canDownload($actor, $target, [], $document);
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
echo "UC-078 object download scope: {$passed} PASS, {$failed} FAIL\n";
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
