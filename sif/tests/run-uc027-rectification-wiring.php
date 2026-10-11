<?php

declare(strict_types=1);

// Static contract only: complements pure guard unit tests, NOT MySQL E2E.
$root = dirname(__DIR__);
$executor = file_get_contents($root . '/src/Service/EnrollmentCancellationExecutionService.php');
$validator = file_get_contents($root . '/src/Service/EnrollmentCancellationDecisionValidator.php');
$guard = file_get_contents($root . '/src/Service/CancellationRectificationEvidenceGuard.php');
if (!is_string($executor) || !is_string($validator) || !is_string($guard)) {
    fwrite(STDERR, "UC-027 source missing\n");
    exit(1);
}

$action = "if (\$decision['fiscal_action'] === 'RECTIFICATION_COMPLETED')";
$branchStart = strpos($executor, $action);
$branchEnd = strpos($executor, 'Issued invoice requires fiscal resolution before academic cancellation', $branchStart ?: 0);
$branch = $branchStart !== false && $branchEnd !== false
    ? substr($executor, $branchStart, $branchEnd - $branchStart)
    : '';

$checks = [
    'rectification branch present' => $branch !== '',
    'relation to original invoice checked' => str_contains($branch, 'findRectifications('),
    'issued rectification loaded' => str_contains($branch, '->findByUuid('),
    'approved fiscal event loaded' => str_contains($branch, '->findApprovedByUuid('),
    'typed decision checked' => str_contains($branch, 'CancellationRectificationEvidenceGuard())->assertApproved('),
    'requires event input on completed R' =>
        str_contains($validator, "if (\$fiscal === 'RECTIFICATION_COMPLETED')")
        && str_contains($validator, "if (\$classificationEvent === '')"),
    'no effect guard preserved' => str_contains($executor, 'CancellationNoFiscalEffectEvidenceGuard())->assertApproved('),
    'fiscal check before refund' =>
        strpos($executor, '$this->assertFiscalEvidence($snapshot, $decision);') !== false
        && strpos($executor, '$this->assertFiscalEvidence($snapshot, $decision);')
            < strpos($executor, '$this->refunds->registerByUuid('),
    'guard requires explicit rectification' => str_contains($guard, "'RECTIFICATION'"),
    'guard restricts R types and mode' => str_contains($guard, "'R1', 'R3', 'R4'")
        && str_contains($guard, "'DIFERENCIES', 'SUBSTITUCIO'"),
];
foreach ($checks as $label => $pass) {
    echo ($pass ? '[PASS] ' : '[FAIL] ') . $label . PHP_EOL;
}
exit(in_array(false, $checks, true) ? 1 : 0);
