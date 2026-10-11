<?php

declare(strict_types=1);

/**
 * UC-027 structural regression only; no database, refunds or academic changes.
 * This verifies that the live cancellation path delegates to the strict guard.
 * Functional and MySQL E2E evidence are separate requirements.
 */
$source = file_get_contents(__DIR__ . '/../src/Service/EnrollmentCancellationExecutionService.php');
$guard = file_get_contents(__DIR__ . '/../src/Service/CancellationNoFiscalEffectEvidenceGuard.php');
if (!is_string($source) || !is_string($guard)) {
    fwrite(STDERR, "UC-027 source files are unavailable\n");
    exit(1);
}
$methodStart = strpos($source, 'private function assertFiscalEvidence(');
$methodEnd = strpos($source, 'private function cents(', $methodStart ?: 0);
if ($methodStart === false || $methodEnd === false || $methodEnd <= $methodStart) {
    fwrite(STDERR, "UC-027 fiscal evidence method was not found\n");
    exit(1);
}
$method = substr($source, $methodStart, $methodEnd - $methodStart);
$start = strpos($method, "if (\$decision['fiscal_action'] === 'NO_FISCAL_EFFECT')");
$end = strpos($method, "if (\$decision['fiscal_action'] === 'RECTIFICATION_COMPLETED')");
$conditions = [
    'one NO_FISCAL_EFFECT branch' => $start !== false && substr_count($method, "if (\$decision['fiscal_action'] === 'NO_FISCAL_EFFECT')") === 1,
    'rectification branch follows' => $end !== false && $start < $end,
    'strict guard called in NO_FISCAL_EFFECT branch' => $start !== false && $end !== false
        && str_contains(substr($method, $start, $end - $start), '(new CancellationNoFiscalEffectEvidenceGuard())->assertApproved('),
    'guard requires explicit matching decision' => str_contains($guard, "=== 'NO_FISCAL_EFFECT'") || str_contains($guard, "!== 'NO_FISCAL_EFFECT'"),
    'source guard rejects missing fingerprint' => str_contains($guard, "['source_fingerprint']"),
    'fiscal evidence checked before economic processing' =>
        strpos($source, '$this->assertFiscalEvidence($snapshot, $decision);') !== false
        && strpos($source, '$this->assertFiscalEvidence($snapshot, $decision);') < strpos($source, '$this->refunds->registerByUuid('),
];
$failed = array_keys(array_filter($conditions, static fn(bool $pass): bool => !$pass));
foreach ($conditions as $name => $pass) {
    echo ($pass ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
}
exit($failed === [] ? 0 : 1);
