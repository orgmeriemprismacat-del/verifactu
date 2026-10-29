<?php

declare(strict_types=1);

// Pure UC-115 arithmetic boundary. No database/network/configuration access,
// no changes to checkout, no booking and no production capacity approval.
require dirname(__DIR__) . '/src/Service/CapacityQuantityGuard.php';

use Prisma\Sif\Service\CapacityQuantityGuard;

$cases = [
    ['last available seat', 1, 0, 1, null],
    ['last seat already occupied', 1, 1, 1, 'UC115_CAPACITY_EXHAUSTED'],
    ['group fits exactly', 3, 1, 2, null],
    ['group exceeds remaining seats', 3, 1, 3, 'UC115_CAPACITY_EXHAUSTED'],
    ['zero-seat edition', 0, 0, 1, 'UC115_CAPACITY_EXHAUSTED'],
    ['inconsistent preexisting overbooking', 1, 2, 1, 'UC115_CAPACITY_ALREADY_EXCEEDED'],
    ['negative authorized limit', -1, 0, 1, 'UC115_INVALID_CAPACITY_QUANTITY'],
    ['negative occupied quantity', 2, -1, 1, 'UC115_INVALID_CAPACITY_QUANTITY'],
    ['zero requested quantity', 2, 0, 0, 'UC115_INVALID_CAPACITY_QUANTITY'],
    ['negative requested quantity', 2, 0, -1, 'UC115_INVALID_CAPACITY_QUANTITY'],
    ['large exact limit without overflow', PHP_INT_MAX, PHP_INT_MAX - 2, 2, null],
    ['large excess without overflow', PHP_INT_MAX, PHP_INT_MAX - 2, 3, 'UC115_CAPACITY_EXHAUSTED'],
];

$guard = new CapacityQuantityGuard();
$passed = 0;
foreach ($cases as [$label, $limit, $occupied, $request, $expectedError]) {
    $actualError = null;
    try {
        $guard->assertFits($limit, $occupied, $request);
    } catch (\DomainException | \InvalidArgumentException $exception) {
        $actualError = $exception->getMessage();
    } catch (\Throwable $exception) {
        $actualError = 'UNEXPECTED:' . get_class($exception);
    }
    $ok = $actualError === $expectedError;
    echo ($ok ? '[PASS] ' : '[FAIL] '), $label, PHP_EOL;
    if (!$ok) {
        echo '  expected: ', var_export($expectedError, true), ', got: ', var_export($actualError, true), PHP_EOL;
    }
    $passed += (int) $ok;
}

echo "UC-115 quantity invariant: {$passed}/", count($cases), " PASS (pure, NOT an atomic booking test)\n";
exit($passed === count($cases) ? 0 : 1);
