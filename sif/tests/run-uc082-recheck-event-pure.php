<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Repository\LegacyReconciliationRunRepository;

/**
 * Invoke the REAL private pure validator from the production repository.
 * No PDO connection, no SQL and no external sources or side effects.
 */
$method = new ReflectionMethod(LegacyReconciliationRunRepository::class, 'recheckEventMatches');

$previous = '11111111-1111-4111-8111-111111111111';
$current = '22222222-2222-4222-8222-222222222222';
$before = ['plan_hash' => str_repeat('a', 64), 'rule_version' => 'UC082-IDENTITY-V1'];
$after = ['plan_hash' => str_repeat('b', 64), 'rule_version' => 'UC082-IDENTITY-V2'];
$event = [
    'previous_run' => $previous, 'revalidated_run' => $current,
    'previous_plan_hash' => $before['plan_hash'], 'current_plan_hash' => $after['plan_hash'],
    'previous_rule' => $before['rule_version'], 'current_rule' => $after['rule_version'],
    'repairs_executed' => false, 'resolutions_preserved' => true,
];
$checks = 0;
$assert = static function (bool $expected, array $candidate, ?array $newSummary, string $label)
    use ($method, $previous, $current, $before, &$checks): void {
    $actual = $method->invoke(null, $candidate, $previous, $current, $before, $newSummary);
    if (!is_bool($actual) || $actual !== $expected) {
        throw new RuntimeException('UC082_RECHECK_EVENT_PURE_FAIL: ' . $label);
    }
    ++$checks;
    echo 'PASS ' . $label . PHP_EOL;
};

$assert(true, $event, $after, 'frozen event matches both completed run summaries');
$assert(true, $event, null, 'bounded history validates its known previous plan');
$changed = $event; $changed['previous_plan_hash'] = str_repeat('0', 64);
$assert(false, $changed, $after, 'prior plan hash mutation rejected');
$changed = $event; $changed['current_plan_hash'] = str_repeat('0', 64);
$assert(false, $changed, $after, 'current plan hash mutation rejected under two-run lock');
$changed = $event; $changed['previous_rule'] = 'UC082-IDENTITY-V2';
$assert(false, $changed, $after, 'previous rule mutation rejected');
$changed = $event; $changed['current_rule'] = 'UC082-IDENTITY-V1';
$assert(false, $changed, $after, 'downgrade and current rule mismatch rejected');
$changed = $event; $changed['repairs_executed'] = true;
$assert(false, $changed, $after, 'false repair state rejected');
$changed = $event; $changed['resolutions_preserved'] = false;
$assert(false, $changed, $after, 'UC053 preservation flag mutation rejected');
$changed = $event; $changed['revalidated_run'] = $previous;
$assert(false, $changed, $after, 'foreign run identity rejected');
$changed = $event; unset($changed['current_plan_hash']);
$assert(false, $changed, null, 'missing current hash rejected during history projection');
$changed = $event; $changed['current_plan_hash'] = 'not-a-sha';
$assert(false, $changed, null, 'malformed current hash rejected during history projection');

echo "UC082_RECHECK_EVENT_PURE: {$checks} PASS / 0 FAIL (real method, no database)" . PHP_EOL;
