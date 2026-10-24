<?php

declare(strict_types=1);

/** Pure UC-074 operation-source evidence contract. No database. */
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\FiscalNoEffectSourceEvidenceGuard;

$guard = new FiscalNoEffectSourceEvidenceGuard();
$invoiceUuid = 'b7f4db7f-1a1e-4977-b162-969de21a06d5';
$fiscalHash = str_repeat('b', 64);
$proof = [
    'invoice_uuid' => $invoiceUuid,
    'source_operation_type' => 'CONTACT_CHANGE',
    'source_operation_id' => 'INSCRIPTION:123',
    'source_fingerprint' => $fiscalHash,
    'business_source_fingerprint' => hash('sha256', 'verified contact operation'),
    'no_fiscal_change' => true,
];
$classification = [
    'decision' => 'NO_FISCAL_EFFECT',
    'source_uc' => 'UC-74',
    'source_operation_type' => 'CONTACT_CHANGE',
    'source_operation_id' => 'INSCRIPTION:123',
];

$cases = [
    'valid verified source proof' => [$proof, $classification, null],
    'wrong fiscal classification rejected' => [$proof, array_replace($classification, ['decision' => 'RECTIFICATION']), 409],
    'wrong source UC rejected' => [$proof, array_replace($classification, ['source_uc' => 'UC-005']), 409],
    'false effect statement' => [array_replace($proof, ['no_fiscal_change' => false]), $classification, 409],
    'source invoice mismatch' => [array_replace($proof, ['invoice_uuid' => 'different']), $classification, 409],
    'source operation kind mismatch' => [array_replace($proof, ['source_operation_type' => 'CANCELLATION']), $classification, 409],
    'source operation id mismatch' => [array_replace($proof, ['source_operation_id' => 'INSCRIPTION:999']), $classification, 409],
    'original fingerprint changed' => [array_replace($proof, ['source_fingerprint' => str_repeat('c', 64)]), $classification, 409],
    'missing original source fingerprint' => [array_replace($proof, ['source_fingerprint' => '']), $classification, 409],
    'missing business source fingerprint' => [array_replace($proof, ['business_source_fingerprint' => '']), $classification, 409],
    'malformed business source fingerprint' => [array_replace($proof, ['business_source_fingerprint' => 'not-a-hash']), $classification, 409],
];

$pass = 0;
$fail = 0;
foreach ($cases as $name => [$candidate, $decision, $expectedCode]) {
    try {
        $result = $guard->assertVerified($candidate, $decision, $invoiceUuid, $fiscalHash);
        if ($expectedCode !== null || $result !== $candidate['business_source_fingerprint']) {
            throw new \RuntimeException('Unexpected acceptance of source evidence');
        }
        echo '[PASS] ' . $name . "\n";
        ++$pass;
    } catch (\Throwable $exception) {
        if ($expectedCode !== null
            && $exception instanceof SifException
            && $exception->getCode() === $expectedCode
        ) {
            echo '[PASS] ' . $name . "\n";
            ++$pass;
        } else {
            echo '[FAIL] ' . $name . ': ' . $exception->getMessage() . "\n";
            ++$fail;
        }
    }
}
echo "UC-074 source evidence: {$pass} PASS / {$fail} FAIL\n";
exit($pass === count($cases) && $fail === 0 ? 0 : 1);
