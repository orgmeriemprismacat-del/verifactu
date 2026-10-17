<?php
declare(strict_types=1);

// Executes exact production WEB proof + SIF reader policy. No DB, Redsys,
// SMTP, actual tax invoice or user data. Policy DEC-UC020C-2026-10-17-01.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Repository/TemporalCourseSnapshotPolicy.php';
require_once dirname(__DIR__, 3) . '/web/inc/CourseTemporalPromotionProof.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\TemporalCourseSnapshotPolicy;

$checks = 0;
$ok = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new LogicException('UC020c percentage: ' . $label);
    ++$checks;
};
$reject = static function (callable $fn, string $label) use (&$checks): void {
    try { $fn(); }
    catch (RuntimeException $error) {
        ++$checks;
        return;
    }
    throw new LogicException('UC020c unexpectedly allowed ' . $label);
};
$catalogue = [
    'ID' => '33', 'ID_PREU' => '4', 'TIPUS' => '20',
    'CURS' => 'ABC', 'MES' => 'OCT',
    'START_EPOCH' => '100', 'END_EPOCH' => '300',
    'PERCENTATGE' => '20', 'PREU' => '80.00',
];
$asFrozen = static function (array $rule, string $base, string $net): array {
    $proof = CourseTemporalPromotionProof::fromSelectedRow(
        $rule, 4, 'ABC', '30', 'OCT', $base, 200
    );
    return [
        'IDPAG' => '8123', 'ID_PREU' => '4', 'TIPUS' => '20',
        'DESCOMPTE_ID' => (string) $proof['discount_id'],
        'CURS_SCOPE' => (string) $proof['course_scope'],
        'MES_SCOPE' => (string) $proof['edition_scope'],
        'ENROLLMENT_COURSE_CODE' => 'ABC',
        'ENROLLMENT_HOURS' => '30', 'ENROLLMENT_EDITION' => 'OCT',
        'RULE_VALID_FROM_EPOCH' => '100', 'RULE_VALID_TO_EPOCH' => '300',
        'RULE_EVALUATED_AT_EPOCH' => '200',
        'PERCENTATGE' => (string) $rule['PERCENTATGE'],
        'BASE_AMOUNT' => $base,
        'NET_AMOUNT' => $net,
        'DISCOUNT_AMOUNT' => $proof['discount_amount'],
        'RULE_FINGERPRINT' => $proof['rule_fingerprint'],
    ];
};
$row = $asFrozen($catalogue, '100.00', '80.00');
$inscription = ['CURS'=>'ABC','MES'=>'OCT','TIPUS_DESC'=>20,'A_PAGAR'=>'80.00'];
$discount = TemporalCourseSnapshotPolicy::fromRow($row, $inscription, [], 8123);
$ok($discount['mode'] === 'PERCENT', 'SIF percentage mode');
$ok($discount['pct'] === 20, 'SIF retains exact approved percent');
$ok($discount['base'] === '100.00', 'WEB original tariff frozen');
$ok($discount['amount'] === '20.00' && $discount['base'] !== $discount['amount'],
    'percentage is reduction, not final tariff');
$ok($discount['origin'] === 'PROMOCIO_TEMPORAL', 'fiscal origin');
$quarter = $catalogue;
$quarter['PERCENTATGE'] = '25';
$quarter['PREU'] = '75.00';
$quarterRow = $asFrozen($quarter,'100.00','75.00');
$quarterDiscount = TemporalCourseSnapshotPolicy::fromRow(
    $quarterRow, array_replace($inscription,['A_PAGAR'=>'75.00']), [], 8123
);
$ok($quarterDiscount['pct'] === 25 && $quarterDiscount['amount'] === '25.00',
    'second percentage on same ORIGINAL base');
$zero = $catalogue;
$zero['PERCENTATGE'] = '0';
$reject(static fn()=> $asFrozen($zero,'100.00','80.00'),'zero as implicit fixed amount WEB');
$reject(static fn()=> TemporalCourseSnapshotPolicy::fromRow(
    array_replace($row,['PERCENTATGE'=>'0']),$inscription,[],8123
), 'zero as implicit fixed amount SIF');
$badNet = $catalogue;
$badNet['PREU'] = '79.99';
$reject(static fn()=> $asFrozen($badNet,'100.00','79.99'),'percentage/net mismatch WEB');
$reject(static fn()=> TemporalCourseSnapshotPolicy::fromRow(
    array_replace($row,['NET_AMOUNT'=>'79.99']),$inscription,[],8123
), 'percentage/net mismatch SIF');
$badPct = $catalogue;
$badPct['PERCENTATGE'] = '100';
$badPct['PREU'] = '0.00';
$reject(static fn()=> $asFrozen($badPct,'100.00','0.00'),'zero-net is not a paid course');
$reject(static fn()=> TemporalCourseSnapshotPolicy::fromRow(
    array_replace($row,['PERCENTATGE'=>'100']),$inscription,[],8123
), '100 percent rejected by SIF');
echo "UC-020c approved percentage WEB-to-SIF: {$checks} PASS (no DB)\n";
