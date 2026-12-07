<?php

declare(strict_types=1);

// Mutate source strings in memory only. No include/eval of application code.
require_once __DIR__ . '/Support/Uc002CompositionGuards.php';
use Prisma\Sif\Tests\Support\Uc002CompositionGuards as Guards;

$root = dirname(__DIR__) . '/src/Service/';
$projection = file_get_contents($root . 'Uc002WebPaymentProjectionRuntime.php');
$ordered = file_get_contents($root . 'OrderedEnrollmentPaymentPlan.php');
$allocator = file_get_contents($root . 'PaymentEnrollmentFundAllocationService.php');
if (!is_string($projection) || !is_string($ordered) || !is_string($allocator)) {
    throw new RuntimeException('Source fixtures unavailable');
}
$passed = 0;
$check = static function (string $label, bool $ok) use (&$passed): void {
    if (!$ok) { throw new RuntimeException($label); }
    $passed++; echo '[PASS] ', $label, PHP_EOL;
};
$replace = static function (string $source, string $before, string $after): string {
    $source = str_replace($before, $after, $source, $count);
    if ($count !== 1) { throw new RuntimeException('Mutation target must occur exactly once'); }
    return $source;
};

$check('current guarded projection is recognized', Guards::projectionHasCommittedScope($projection));
$check('current immutable replay is recognized', Guards::replayHasOriginalPlan($ordered, $allocator));
$start = strpos($projection, '    private static function assertCommittedReceiptIdentity(');
$end = strpos($projection, '    public static function writerConfig(');
if ($start === false || $end === false) { throw new RuntimeException('Method fixture boundaries missing'); }
$method = substr($projection, $start, $end - $start);
$without = substr($projection, 0, $start) . substr($projection, $end);
$brace = strpos($without, '{', strpos($without, 'final class '));
$reordered = substr($without, 0, $brace + 1) . "\n" . $method . substr($without, $brace + 1);
$check('guard method can be declared before or after its caller', Guards::projectionHasCommittedScope($reordered));
$condition = "|| (\$row['TIPUS_ASSIGNACIO'] ?? null) !== 'INVOICE_PAYMENT'";
$check('missing allocation type guard is rejected', !Guards::projectionHasCommittedScope($replace($projection, $condition, '')));
$check('commented allocation type guard is rejected', !Guards::projectionHasCommittedScope($replace($projection, $condition, '/* ' . $condition . ' */')));
$quotedGuard = '"' . str_replace('$', '\\$', $condition) . '";';
$check('quoted guard example is not executable syntax', !Guards::projectionHasCommittedScope(
    $replace($replace($projection, $condition, ''), '$uuid = $receipt[\'uuid_payment\'] ?? null;',
        $quotedGuard . "\n        " . '$uuid = $receipt[\'uuid_payment\'] ?? null;')));
$call = 'self::assertCommittedReceiptIdentity($sif, $payload, $receipt, $invoice);';
$check('absent caller check is rejected', !Guards::projectionHasCommittedScope($replace($projection, $call, '')));
$afterWriter = $replace($replace($projection, $call, ''), '$writerConfig = self::writerConfig($config);',
    '$writerConfig = self::writerConfig($config); ' . $call);
$check('caller check after writer configuration is rejected', !Guards::projectionHasCommittedScope($afterWriter));
$renamed = str_replace('Confirmed UC002 replay has no original enrollment fund attribution', 'Any stable human-readable wording', $allocator);
$renamedOrdered = str_replace('Existing receipt has no original enrollment attribution', 'Another human-readable message', $ordered);
$check('diagnostic wording is independent of the immutable replay contract', Guards::replayHasOriginalPlan($renamedOrdered, $renamed));
$missing = "if (\$uc002Ordinary && (\$paymentResult['idempotency_reused'] ?? false) === true) {";
$check('disabled missing-lot guard is rejected', !Guards::replayHasOriginalPlan($ordered,
    $replace($allocator, $missing, 'if (false) {')));
$compare = '$this->assertExistingPlanMatches($existing, $plan, $uc002Ordinary);';
$check('missing original-plan comparison is rejected', !Guards::replayHasOriginalPlan($ordered,
    $replace($allocator, $compare, '/* ' . $compare . ' */')));
$check('missing external receipt lookup is rejected', !Guards::replayHasOriginalPlan(
    $replace($ordered, 'findByExternalReceipt(', 'unrelatedLookup('), $allocator));
$check('missing original-lot refusal is rejected', !Guards::replayHasOriginalPlan(
    $replace($ordered, 'if ($original === [])', 'if (false)'), $allocator));
$check('unparseable source fails closed', !Guards::projectionHasCommittedScope('<?php broken {'));
echo "UC002/UC023 composition selftest: {$passed} passed, 0 failed\n";
