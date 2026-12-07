<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/inc/CourseRegistrationPriceGuard.php';
require_once dirname(__DIR__) . '/app/inc/CourseRegistrationPromotionGuard.php';

// Pure, offline smoke test; DOES NOT exercise mysql, payment or promotions.
$checks = 0;
$eq = static function ($actual, $expected) use (&$checks): void {
    if ($actual !== $expected) {
        throw new RuntimeException('Assertion failed: ' . var_export($actual, true));
    }
    $checks++;
};
foreach (['0' => 0, '0.01' => 1, '1.2' => 120, '9' => 900, '99.99' => 9999, '100.00' => 10000] as $value => $expected) {
    $eq(CourseRegistrationPriceGuard::cents((string) $value), $expected);
    $eq(CourseRegistrationPriceGuard::amount($expected), number_format($expected / 100, 2, '.', ''));
}
foreach (['', '-1', '1e2', '1,20', '1.001', '01.00', '9999999999.00'] as $invalid) {
    try {
        CourseRegistrationPriceGuard::cents($invalid);
        throw new LogicException('Accepted invalid monetary input');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $checks++;
    }
}
try {
    CourseRegistrationPriceGuard::cents(1.2);
    throw new LogicException('Accepted PHP float');
} catch (RuntimeException $e) {
    if ($e instanceof LogicException) { throw $e; }
    $checks++;
}

// Rejected credit and unverified promotions must fail BEFORE any database
// operation, IDPAG reservation, SMTP or INSERT, even without a live server.
if (!class_exists('mysqli')) { class mysqli {} }
$db = new class extends mysqli { public function __construct() {} };
foreach ([
    ['aplicarSaldo' => '1', 'saldoSeleccionat' => ''],
    ['aplicarSaldo' => '0', 'saldoSeleccionat' => 'fake-uuid'],
    ['aplicarSaldo' => '0', 'importSaldoSollicitat' => '1.00'],
] as $posted) {
    try {
        CourseRegistrationPriceGuard::validate($db, 1, 'CURS', '30', '1', '12345678Z', 'N', $posted);
        throw new LogicException('Accepted unverified balance or promotion');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $checks++;
    }
}

// Reusable meeting discounts and unique-code percentage formulas are exact
// without a database, including .5 cent boundaries.
foreach ([[10000, 10, 9000], [5, 10, 4], [6, 25, 4], [10001, 1, 9901],
          [1, 50, 0], [10000, 100, 0], [0, 0, 0]] as [$base, $pct, $expected]) {
    $eq(CourseRegistrationPromotionGuard::percentageNet($base, $pct), $expected);
}
foreach ([[-1, 50], [10, -1], [10, 101]] as [$base, $pct]) {
    try {
        CourseRegistrationPromotionGuard::percentageNet($base, $pct);
        throw new LogicException('Accepted invalid promotion percentage');
    } catch (RuntimeException $e) {
        if ($e instanceof LogicException) { throw $e; }
        $checks++;
    }
}
echo "CourseRegistrationPriceGuard: {$checks} offline checks PASS\n";
