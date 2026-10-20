<?php

declare(strict_types=1);

// Source-only contract: historic PACK multi-recipient preview MUST NOT return
// a proposed one-CHARGE settlement before fiscal recipient segregation.
// No PDO, schema, Redsys, invoices or AEAT.
$source = file_get_contents(
    dirname(__DIR__) . '/src/Repository/PackMultiRecipientLockedCoverageRepository.php'
);
if (!is_string($source) || $source === '') {
    throw new RuntimeException('UC-088 locked coverage repository source unavailable');
}
$start = strpos($source, 'public function planLocked(');
$end = strpos($source, 'private static function bucket(', $start === false ? 0 : $start);
if ($start === false || $end === false || $end <= $start) {
    throw new RuntimeException('UC-088 cannot isolate locked repository entrypoint');
}
$method = substr($source, $start, $end - $start);
$planner = strpos($method, '$plan = (new PackMultiRecipientReceiptPartitionPlanner())->plan(');
$guard = strpos($method, 'SharedPaymentFiscalRecipientScopePolicy::assertOneRecipientSettlementPlan($plan);');
$ret = strpos($method, 'return $plan;');
$passed = 0;
$check = static function (bool $valid, string $case) use (&$passed): void {
    if (!$valid) throw new RuntimeException('UC-088 obsolete CHARGE gate FAIL: ' . $case);
    ++$passed;
};
$check(str_contains($method, 'if (!$db->inTransaction())'), 'requires SIF transaction');
$check($planner !== false, 'historical planner retained only for audited inspection');
$check($guard !== false && $planner !== false && $guard > $planner, 'new policy invoked after planner');
$check($ret !== false && $guard !== false && $ret > $guard, 'new policy required before any plan return');
$check(!str_contains($method, 'return (new PackMultiRecipientReceiptPartitionPlanner())->plan('),
    'no raw obsolete one-CHARGE planner return');
echo "UC-088 obsolete multi-recipient CHARGE locked-gate wiring: {$passed} PASS, 0 FAIL (static, no DB)\n";
