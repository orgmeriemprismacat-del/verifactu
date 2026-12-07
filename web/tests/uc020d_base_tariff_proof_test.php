<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/inc/CourseRegistrationPriceGuard.php';

$count = 0;
$assert = static function (bool $condition, string $label) use (&$count): void {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $label);
    }
    $count++;
};
$proof = static fn(int $id, mixed $amount, mixed $start, mixed $end): string =>
    CourseRegistrationPriceGuard::baseTariffProof($id, $amount, $start, $end);
$start = '2026-10-16 08:00:00';
$end = '2026-11-16 23:59:59';
$base = $proof(1, '100', $start, $end);
$assert(preg_match('/^[a-f0-9]{64}$/D', $base) === 1, 'opaque SHA256 proof');
$assert(hash_equals($base, $proof(1, '100.00', $start, $end)), 'INT and DECIMAL represent the same cents');
$assert(hash_equals($base, $proof(1, 100, $start, $end)), 'native mysql integer fetch');
$assert(!hash_equals($base, $proof(2, '100.00', $start, $end)), 'different tariff ID');
$assert(!hash_equals($base, $proof(1, '120.00', $start, $end)), 'changed amount');
$assert(!hash_equals($base, $proof(1, '100.01', $start, $end)), 'cent changed');
$assert(!hash_equals($base, $proof(1, '100', '2026-10-17 08:00:00', $end)), 'start changed');
$assert(!hash_equals($base, $proof(1, '100', $start, '2026-11-18 23:59:59')), 'end changed');
$assert(!hash_equals($base, $proof(1, '100', $start, null)), 'NULL expiry distinguished');
$assert(hash_equals($proof(1, '100', $start, null), $proof(1, '100.00', $start, null)),
    'nullable expiry stable');
foreach ([
    'no price ID' => [0, '100', $start, $end],
    'negative ID' => [-1, '100', $start, $end],
    'no start' => [1, '100', null, $end],
    'empty start' => [1, '100', '', $end],
    'bad expiry' => [1, '100', $start, []],
] as $label => $args) {
    try {
        $proof(...$args);
        throw new LogicException('Invalid tariff proof was accepted: ' . $label);
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getMessage() === 'COURSE_BASE_TARIFF_PROOF_INVALID', $label);
    }
}
try {
    $proof(1, '100.001', $start, $end);
    throw new LogicException('Subcent tariff accepted');
} catch (RuntimeException $e) {
    if ($e instanceof LogicException) { throw $e; }
    $assert($e->getMessage() === 'COURSE_PRICE_INVALID_MONEY', 'reject subcent');
}
foreach ([
    'float amount' => 100.0,
    'boolean amount' => true,
    'array amount' => [],
] as $label => $invalidAmount) {
    try {
        $proof(1, $invalidAmount, $start, $end);
        throw new LogicException('Unsafe monetary coercion accepted: ' . $label);
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $assert($e->getMessage() === 'COURSE_PRICE_INVALID_MONEY', $label);
    }
}
echo "UC020dBaseTariffProof: {$count} PASS\n";
