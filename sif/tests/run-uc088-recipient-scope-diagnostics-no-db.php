<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Exception/SifException.php';
require_once dirname(__DIR__) . '/src/Http/RecipientScopedCheckoutEndpoint.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\RecipientScopedCheckoutEndpoint as Endpoint;

$cases = [
    'Recipient-scoped checkout is not enabled in this environment' => 'FEATURE_DISABLED',
    'Transitional database privilege boundary not verified' => 'WEB_GRANT_BOUNDARY',
    'Cross-channel fence not qualified; retry original operation' => 'FENCE_NOT_QUALIFIED',
    'PAY_ACCESS_WEB_READER_CONTEXT' => 'WEB_READER_CONTEXT',
    'PAY_ACCESS_WEB_READER_CONFIG' => 'WEB_READER_CONFIG',
    'PAY_ACCESS_WEB_READER_CONNECTION' => 'WEB_READER_CONNECTION',
    'PAY_ACCESS_WEB_READER_READ_ONLY' => 'WEB_READER_READ_ONLY',
    'Legacy pack inscriptions not found for IDPAG' => 'PACK_INSCRIPTIONS_MISSING',
    'Legacy pack inscription has no complete commercial snapshot' => 'PACK_SNAPSHOT_INCOMPLETE',
    'Pack commercial snapshot amounts are inconsistent' => 'PACK_SNAPSHOT_AMOUNTS',
    'Authoritative commercial family changed after staging' => 'COMMERCIAL_OPERATION_CHANGED',
    'Shared accepted enrollment line changed after staging' => 'COMMERCIAL_LINE_CHANGED',
    'Recipient money history includes an unreconciled adjustment' => 'MONEY_HISTORY_REVIEW',
    'Another recipient bank intent is outstanding; reconcile it before a new payment' => 'BANK_INTENT_UNRESOLVED',
    'Recipient scope has orphan bank evidence' => 'BANK_EVIDENCE_ORPHAN',
    'This enrollment belongs to UC130; use its confirmed commercial checkout' => 'UC130_OWNS_ENROLLMENT',
];
$passed = 0;
foreach ($cases as $source => $expected) {
    $actual = Endpoint::diagnosticReason(SifException::conflict($source));
    if ($actual !== $expected) {
        fwrite(STDERR, "UC088 diagnostic code mismatch: expected {$expected}, received {$actual}\n");
        exit(1);
    }
    ++$passed;
}

$unknown = 'Synthetic private example: 12345678Z@example.invalid';
$reason = Endpoint::diagnosticReason(SifException::conflict($unknown));
if (!preg_match('/^OTHER_[a-f0-9]{12}$/D', $reason) || str_contains($reason, $unknown)) {
    fwrite(STDERR, "UC088 diagnostic fallback leaked a private exception message\n");
    exit(1);
}
++$passed;
if (Endpoint::diagnosticReason(new RuntimeException('Synthetic secret token')) !== 'UNEXPECTED_RUNTIMEEXCEPTION') {
    fwrite(STDERR, "UC088 unexpected exception did not classify safely\n");
    exit(1);
}
++$passed;
echo "UC088 recipient scope private diagnostics: {$passed} PASS (no DB/network)\n";
