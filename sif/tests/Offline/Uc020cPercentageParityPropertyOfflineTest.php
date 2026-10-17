<?php
declare(strict_types=1);

// Deterministic WEB -> PAY/SIF percentage parity over integer cents.
// No MySQL, HTTP, external clocks, Redsys, AEAT, or fiscal issuance.
require_once dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require_once dirname(__DIR__, 2) . '/src/Repository/TemporalCourseSnapshotPolicy.php';
require_once dirname(__DIR__, 3) . '/web/inc/CourseTemporalPromotionProof.php';

use Prisma\Sif\Repository\TemporalCourseSnapshotPolicy;

function moneyFromCents(int $value): string {
    return intdiv($value, 100) . '.' . str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);
}

$count = 0;
$bases = array_merge(range(1, 120), [125, 149, 150, 199, 200, 201, 250, 499, 500,
    501, 999, 1000, 1001, 1010, 1999, 2000, 9999, 10000, 10001, 10003, 10005,
    10505, 12345, 99999, 100000, 999999, 1000000, 10000000, 999999999]);
foreach ($bases as $baseCents) {
    foreach (range(1, 99) as $pct) {
        $reduction = intdiv($baseCents * $pct + 50, 100);
        $net = $baseCents - $reduction;
        // Zero-priced enrollment and reductions that round to zero are not
        // supported by a receipt-driven fiscal invoice; skip these cases.
        if ($reduction <= 0 || $net <= 0) {
            continue;
        }
        $catalogue = [
            'ID' => '33', 'ID_PREU' => '4', 'TIPUS' => '20',
            'CURS' => 'ABC', 'MES' => 'OCT',
            'START_EPOCH' => '1700000000', 'END_EPOCH' => null,
            'PERCENTATGE' => (string) $pct, 'PREU' => moneyFromCents($net),
        ];
        $proof = CourseTemporalPromotionProof::fromSelectedRow(
            $catalogue, 4, 'ABC', '30', 'OCT', moneyFromCents($baseCents), 1700000123
        );
        if ($proof['discount_amount'] !== moneyFromCents($reduction)
            || $proof['net_amount'] !== moneyFromCents($net)
            || $proof['discount_pct'] !== $pct) {
            throw new LogicException("WEB discount mismatch for {$baseCents}/{$pct}");
        }
        $row = [
            'IDPAG' => '8123', 'ID_PREU' => '4', 'TIPUS' => '20',
            'DESCOMPTE_ID' => '33',
            'CURS_SCOPE' => 'ABC', 'MES_SCOPE' => 'OCT',
            'ENROLLMENT_COURSE_CODE' => 'ABC',
            'ENROLLMENT_HOURS' => '30', 'ENROLLMENT_EDITION' => 'OCT',
            'RULE_VALID_FROM_EPOCH' => '1700000000', 'RULE_VALID_TO_EPOCH' => null,
            'RULE_EVALUATED_AT_EPOCH' => '1700000123',
            'PERCENTATGE' => (string) $pct,
            'BASE_AMOUNT' => moneyFromCents($baseCents),
            'DISCOUNT_AMOUNT' => moneyFromCents($reduction),
            'NET_AMOUNT' => moneyFromCents($net),
            'RULE_FINGERPRINT' => $proof['rule_fingerprint'],
        ];
        $inscription = [
            'ID' => 91, 'TIPUS_DESC' => 20, 'CURS' => 'ABC',
            'MES' => 'OCT', 'A_PAGAR' => moneyFromCents($net),
        ];
        $verified = TemporalCourseSnapshotPolicy::fromRow(
            $row, $inscription, ['ID_PREU' => 999, 'HORES' => '60'], 8123
        );
        if ($verified['base'] !== $row['BASE_AMOUNT']
            || $verified['amount'] !== $row['DISCOUNT_AMOUNT']
            || $verified['pct'] !== $pct
            || $verified['mode'] !== 'PERCENT') {
            throw new LogicException("SIF discount mismatch for {$baseCents}/{$pct}");
        }
        ++$count;
    }
}
if ($count < 12000) {
    throw new LogicException("Property sample too small: {$count}");
}
echo "UC-020c WEB-SIF percentage parity: {$count} PASS (integer cents, no DB)\n";
