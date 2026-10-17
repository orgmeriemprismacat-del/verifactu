<?php

declare(strict_types=1);

/**
 * UC-112: a no-discount course receipt must respect the frozen contract too.
 * Directly executes the actual CourseIntentSnapshotValidator with no PDO,
 * bank network, fiscal writes, secrets, migrations or flags.
 *
 *   php sif/tests/run-uc112-course-frozen-nondiscount-no-db.php
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CourseIntentSnapshotValidator;

$base = [
    'inscription' => [
        'ID' => 7, 'IDPAG' => 42, 'ANY' => 2026, 'MES' => 10,
        'CURS' => 15, 'NOM' => 'Test', 'DNI' => 'TEST123',
    ],
    'course' => ['NOM_CURS' => 'Curs sintètic'],
    'payment' => [
        'amount' => '30.00',
        'contract_total' => '50.00',
        'paid_before' => '20.00',
    ],
];

$cases = [
    ['non-discount exact remaining balance', [], null],
    ['non-discount old full receipt without contract remains valid',
        ['payment' => ['amount' => '30.00']], null],
    ['non-discount full contract can be collected',
        ['payment' => ['amount' => '50.00', 'contract_total' => '50.00', 'paid_before' => '0.00']], null],
    ['non-discount contract may omit old paid_before',
        ['payment' => ['amount' => '20.00', 'contract_total' => '50.00']], null],
    ['non-discount receipt over frozen contract denied',
        ['payment' => ['amount' => '60.00', 'contract_total' => '50.00', 'paid_before' => '0.00']], 409],
    ['non-discount double installment exceeds frozen contract',
        ['payment' => ['amount' => '20.00', 'contract_total' => '50.00', 'paid_before' => '40.00']], 409],
    ['non-discount zero contract cannot authorize a receipt',
        ['payment' => ['amount' => '10.00', 'contract_total' => '0.00']], 409],
    ['non-discount malformed contract fails closed',
        ['payment' => ['amount' => '10.00', 'contract_total' => 'not-an-amount']], 422],
    ['non-discount malformed prior paid amount fails closed',
        ['payment' => ['amount' => '20.00', 'contract_total' => '50.00', 'paid_before' => 'twenty']], 422],
    ['frozen discount installment at contract boundary remains valid',
        ['discount' => ['origin' => 'ALUMNE_PRISMA', 'mode' => 'FIXED_PRICE',
            'base' => '100.00', 'amount' => '50.00']], null],
    ['frozen discount previously over-collected installment remains denied',
        ['payment' => ['amount' => '30.00', 'contract_total' => '50.00', 'paid_before' => '30.00'],
         'discount' => ['origin' => 'ALUMNE_PRISMA', 'mode' => 'FIXED_PRICE',
            'base' => '100.00', 'amount' => '50.00']], 409],
    ['payment amount cannot differ from expected amount',
        ['payment' => ['amount' => '31.00', 'contract_total' => '50.00', 'paid_before' => '20.00']], 409, '30.00'],
    ['non-discount fractional cent overage denied',
        ['payment' => ['amount' => '0.02', 'contract_total' => '50.00', 'paid_before' => '49.99']], 409],
    ['non-discount fractional cent boundary accepted',
        ['payment' => ['amount' => '0.02', 'contract_total' => '50.00', 'paid_before' => '49.98']], null],
    ['non-discount prior paid with no contract total keeps legacy shape',
        ['payment' => ['amount' => '30.00', 'paid_before' => '20.00']], null],
    ['idpag mismatch denied', ['inscription' => ['IDPAG' => 43]], 409],
    ['frozen payment IDPAG agrees with inscription', ['payment' => ['idpag' => 42]], null],
    ['frozen payment IDPAG with numeric formatting remains equivalent', ['payment' => ['idpag' => '0042']], null],
    ['frozen payment IDPAG mismatch is rejected', ['payment' => ['idpag' => 43]], 409],
    ['frozen payment IDPAG zero is rejected', ['payment' => ['idpag' => 0]], 422],
    ['frozen payment IDPAG garbage is rejected', ['payment' => ['idpag' => 'not-an-id']], 422],
    ['frozen payment IDPAG null is rejected', ['payment' => ['idpag' => null]], 422],
    ['discounted snapshot cannot change payment IDPAG', [
        'payment' => ['idpag' => 43],
        'discount' => ['origin' => 'ALUMNE_PRISMA', 'mode' => 'FIXED_PRICE',
            'base' => '100.00', 'amount' => '50.00'],
    ], 409],
    ['both inscription IDPAG aliases agree', ['inscription' => ['idpag' => '0042']], null],
    ['inscription aliases conflict even when primary agrees', ['inscription' => ['idpag' => 43]], 409],
    ['malformed secondary inscription IDPAG alias is rejected',
        ['inscription' => ['idpag' => 'not-an-id']], 422],
    ['secondary alias cannot override a null primary IDPAG',
        ['inscription' => ['IDPAG' => null, 'idpag' => 42]], 422],
    ['matching course source ID alias is allowed', ['inscription' => ['id' => '007']], null],
    ['contradictory course source ID alias is rejected', ['inscription' => ['id' => 8]], 409],
    ['malformed course source ID alias is rejected', ['inscription' => ['id' => 'wrong']], 422],
    ['matching legacy payment amount alias is allowed', ['payment' => ['IMPORT' => '30.0']], null],
    ['matching lower-case payment amount alias is allowed', ['payment' => ['import' => '30.00']], null],
    ['conflicting legacy payment amount alias is rejected', ['payment' => ['IMPORT' => '31.00']], 409],
    ['conflicting lower-case payment amount alias is rejected', ['payment' => ['import' => '31.00']], 409],
    ['malformed legacy payment amount alias is rejected', ['payment' => ['IMPORT' => 'thirty']], 422],
    ['null legacy payment amount alias is rejected', ['payment' => ['IMPORT' => null]], 422],
    ['historical uppercase payment IDPAG agrees with owner', ['payment' => ['IDPAG' => 42]], null],
    ['historical uppercase payment IDPAG mismatch denied', ['payment' => ['IDPAG' => 43]], 409],
    ['malformed uppercase payment IDPAG denied', ['payment' => ['IDPAG' => 'invalid']], 422],
    ['payment IDPAG aliases cannot contradict each other', ['payment' => ['idpag' => 42, 'IDPAG' => 43]], 409],
    ['null uppercase payment IDPAG cannot hide behind valid lower alias',
        ['payment' => ['idpag' => 42, 'IDPAG' => null]], 422],
    ['overflow inscription ID cannot match saturated source ID',
        ['inscription' => ['ID' => '9223372036854775808']], 422, null, 42, (string) PHP_INT_MAX],
    ['overflow inscription IDPAG cannot match saturated request owner',
        ['inscription' => ['IDPAG' => '9223372036854775808']], 422, null, PHP_INT_MAX],
    ['overflow payment IDPAG cannot match legitimate maximum request owner',
        ['inscription' => ['IDPAG' => (string) PHP_INT_MAX],
         'payment' => ['idpag' => '9223372036854775808']], 422, null, PHP_INT_MAX],
    ['legitimate PHP maximum integer remains valid as a frozen payer ID',
        ['inscription' => ['IDPAG' => (string) PHP_INT_MAX],
         'payment' => ['idpag' => (string) PHP_INT_MAX]], null, null, PHP_INT_MAX],
    ['leading zeros preserve the normal payer identity',
        ['inscription' => ['IDPAG' => '00042'], 'payment' => ['idpag' => '00042']], null],
    ['JSON boolean payment IDPAG cannot become payer number one',
        ['inscription' => ['IDPAG' => 1], 'payment' => ['idpag' => true]], 422, null, 1],
    ['JSON float payment IDPAG cannot masquerade as an integer',
        ['payment' => ['idpag' => 42.0]], 422],
    ['oversized alternate source alias is rejected as invalid',
        ['inscription' => ['id' => '9223372036854775808']], 422],
    ['frozen pending balance matches total less previously paid',
        ['inscription' => ['A_PAGAR' => '50.00'], 'payment' => ['pending_before' => '30.00']], null],
    ['frozen pending balance cannot exceed contractual remainder',
        ['payment' => ['pending_before' => '31.00']], 409],
    ['frozen pending balance cannot be smaller than contractual remainder',
        ['payment' => ['pending_before' => '29.99']], 409],
    ['frozen pending balance cannot be smaller than current receipt',
        ['payment' => ['pending_before' => '20.00']], 409],
    ['malformed frozen pending balance is rejected',
        ['payment' => ['pending_before' => 'not-money']], 422],
    ['null frozen pending balance is rejected',
        ['payment' => ['pending_before' => null]], 422],
    ['inscription price agrees with frozen contract',
        ['inscription' => ['A_PAGAR' => '50.00']], null],
    ['inscription price may be monetarily equivalent with one decimal',
        ['inscription' => ['A_PAGAR' => '50.0']], null],
    ['inscription price disagrees with frozen contract',
        ['inscription' => ['A_PAGAR' => '51.00']], 409],
    ['malformed frozen inscription price is rejected',
        ['inscription' => ['A_PAGAR' => 'fifty']], 422],
    ['explicit null frozen inscription price is rejected',
        ['inscription' => ['A_PAGAR' => null]], 422],
    ['trusted legacy decimal comma price matches contractual cents',
        ['inscription' => ['A_PAGAR' => '50,00']], null],
    ['trusted legacy comma with one decimal is equivalent',
        ['inscription' => ['A_PAGAR' => '50,0']], null],
    ['trusted legacy comma cannot disguise a different price',
        ['inscription' => ['A_PAGAR' => '50,01']], 409],
    ['legacy comma with three decimal places is rejected',
        ['inscription' => ['A_PAGAR' => '50,001']], 422],
    ['ambiguous mixed decimal separators are rejected',
        ['inscription' => ['A_PAGAR' => '50,0.0']], 422],
    ['legacy enrollment floating point is not accepted',
        ['inscription' => ['A_PAGAR' => 50.0]], 422],
    ['legacy enrollment boolean is not accepted',
        ['inscription' => ['A_PAGAR' => true]], 422],
    ['discounted course respects frozen pending balance and price',
        ['discount' => ['origin' => 'ALUMNE_PRISMA', 'mode' => 'FIXED_PRICE',
            'base' => '100.00', 'amount' => '50.00'],
         'inscription' => ['A_PAGAR' => '50.00'], 'payment' => ['pending_before' => '30.00']], null],
    ['discounted course rejects inconsistent pending balance',
        ['discount' => ['origin' => 'ALUMNE_PRISMA', 'mode' => 'FIXED_PRICE',
            'base' => '100.00', 'amount' => '50.00'],
         'payment' => ['pending_before' => '31.00']], 409],
    ['historical receipt without contract can still freeze known pending balance',
        ['payment' => ['contract_total' => null, 'pending_before' => '30.00']], 422],
    ['receipt float is never frozen as an exact EUR amount',
        ['payment' => ['amount' => 30.0]], 422],
    ['receipt boolean cannot masquerade as exact EUR amount',
        ['payment' => ['amount' => true]], 422],
    ['frozen contract total float is rejected',
        ['payment' => ['contract_total' => 50.0]], 422],
    ['frozen contract total boolean is rejected',
        ['payment' => ['contract_total' => false]], 422],
    ['frozen previously-paid float is rejected',
        ['payment' => ['paid_before' => 20.0]], 422],
    ['frozen previously-paid boolean is rejected',
        ['payment' => ['paid_before' => true]], 422],
    ['frozen pending float is rejected',
        ['payment' => ['pending_before' => 30.0]], 422],
    ['frozen pending boolean is rejected',
        ['payment' => ['pending_before' => false]], 422],
    ['legacy numeric amount alias float is rejected',
        ['payment' => ['IMPORT' => 30.0]], 422],
    ['legacy numeric amount alias boolean is rejected',
        ['payment' => ['import' => true]], 422],
    ['discount base float is rejected before TPV',
        ['discount' => ['origin' => 'ALUMNE_PRISMA', 'mode' => 'FIXED_PRICE',
            'base' => 100.0, 'amount' => '50.00']], 422],
    ['discount amount float is rejected before TPV',
        ['discount' => ['origin' => 'ALUMNE_PRISMA', 'mode' => 'FIXED_PRICE',
            'base' => '100.00', 'amount' => 50.0]], 422],
    ['integer snapshot money remains exact if positive',
        ['payment' => ['amount' => 30, 'contract_total' => 50, 'paid_before' => 20]], null],
];

$passed = 0;
$failed = 0;
foreach ($cases as $case) {
    [$label, $changes, $expectedCode] = $case;
    $snapshot = $base;
    foreach ($changes as $section => $values) {
        $snapshot[$section] = array_replace($snapshot[$section] ?? [], $values);
    }
    $expectedAmount = (string) ($case[3] ?? $snapshot['payment']['amount']);
    $intentIdpag = $case[4] ?? 42;
    $sourceId = $case[5] ?? '7';
    $actualCode = null;
    try {
        (new CourseIntentSnapshotValidator())->validate($snapshot, $intentIdpag, $sourceId, $expectedAmount);
    } catch (SifException $error) {
        $actualCode = $error->getCode();
    } catch (Throwable $error) {
        $actualCode = 'unexpected: ' . get_class($error);
    }

    if ($actualCode === $expectedCode) {
        echo '[PASS] ' . $label . PHP_EOL;
        ++$passed;
    } else {
        echo '[FAIL] ' . $label . ' (expected '
            . var_export($expectedCode, true) . ', got ' . var_export($actualCode, true) . ')' . PHP_EOL;
        ++$failed;
    }
}
// Deterministic, cent-exact matrix over one frozen 1.00 EUR contract.
// This checks the complete small range, not just hand-picked examples.
$matrixPassed = 0;
$matrixFailed = 0;
$formatCents = static fn (int $cents): string => intdiv($cents, 100) . '.'
    . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
$validator = new CourseIntentSnapshotValidator();
for ($previous = 0; $previous <= 100; ++$previous) {
    for ($requested = 1; $requested <= 100; ++$requested) {
        $snapshot = $base;
        $snapshot['payment'] = [
            'amount' => $formatCents($requested),
            'contract_total' => '1.00',
            'paid_before' => $formatCents($previous),
        ];
        $expectedCode = $previous + $requested <= 100 ? null : 409;
        $actualCode = null;
        try {
            $validator->validate($snapshot, 42, '7', $snapshot['payment']['amount']);
        } catch (SifException $error) {
            $actualCode = $error->getCode();
        } catch (Throwable $error) {
            $actualCode = 'unexpected: ' . get_class($error);
        }
        if ($actualCode === $expectedCode) {
            ++$matrixPassed;
        } else {
            ++$matrixFailed;
            if ($matrixFailed <= 5) {
                echo '[FAIL] cent matrix paid=' . $previous . ' requested=' . $requested
                    . ' expected=' . var_export($expectedCode, true)
                    . ' got=' . var_export($actualCode, true) . PHP_EOL;
            }
        }
    }
}
echo "UC-112 cent matrix: {$matrixPassed} PASS / {$matrixFailed} FAIL" . PHP_EOL;
echo "UC-112 frozen non-discount course snapshot: {$passed} example PASS / {$failed} example FAIL (no DB or bank)" . PHP_EOL;
exit($failed === 0 && $matrixFailed === 0 ? 0 : 1);
