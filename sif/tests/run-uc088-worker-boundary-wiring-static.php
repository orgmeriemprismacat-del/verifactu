<?php

declare(strict_types=1);

// UC-088: ensure the final worker checks the frozen source before settlement.
// Static seam only: no PDO, Redsys, invoices, notification or AEAT effects.
$source = file_get_contents(dirname(__DIR__) . '/src/Service/SharedReceiptWorkerBridge.php');
if (!is_string($source) || $source === '') {
    throw new RuntimeException('UC-088 shared worker bridge missing');
}

$passed = 0;
$check = static function (bool $ok, string $name) use (&$passed): void {
    if (!$ok) {
        throw new RuntimeException('UC-088 wiring FAIL: ' . $name);
    }
    ++$passed;
};
$stages = [
    'trusted intent lookup' => 'findByDsOrder($db, $dsOrder)',
    'frozen JSON decoded' => 'json_decode(',
    'explicit fiscal recipient guard' => 'SharedSingleRecipientWorkerBoundary::assertSupported(',
    'recipient selection' => 'array_key_exists(\'confirmed_billing\', $frozenSnapshot)',
    'settlement invocation' => '$invoices->settleSharedConfirmedReceipt(',
];
$prev = -1;
foreach ($stages as $label => $needle) {
    $pos = strpos($source, $needle);
    $check($pos !== false, $label . ' present');
    $check($pos > $prev, $label . ' after preceding stage');
    $prev = $pos;
}
$guardPattern = <<<'REGEX'
~SharedSingleRecipientWorkerBoundary::assertSupported\(\s*\$frozenSnapshot,\s*\(string\)\s*\$intent\['SOURCE_TYPE'\]\s*\)~
REGEX;
$check(preg_match($guardPattern, $source) === 1, 'guard checks frozen SIF intent and type');
$check(substr_count($source, '$invoices->settleSharedConfirmedReceipt(') === 1, 'only one settlement call');
$check(
    str_contains($source, '->projectLocked($tx, $settled, (string) $intent[\'EXPECTED_AMOUNT\'])'),
    'in-transaction fiscal projection'
);
$check(str_contains($source, 'if ($verifiedFiscalResult === null)'), 'missing fiscal projection fails closed');
echo "UC-088 worker wiring static: {$passed} PASS, 0 FAIL (no DB)\n";
