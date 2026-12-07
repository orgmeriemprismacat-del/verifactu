<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/inc/RedsysGroupIntentSourceIdGuard.php';

$passed = 0;
$failed = 0;

$valid = [
    ['first payment', 950, '0.00', 'IDPAG:950|PAID_BEFORE:0'],
    ['after 80 EUR', 950, '80.00', 'IDPAG:950|PAID_BEFORE:8000'],
    ['after 80 and 120 EUR', 950, '200.00', 'IDPAG:950|PAID_BEFORE:20000'],
    ['cent-sized previous charge', 950, '0.01', 'IDPAG:950|PAID_BEFORE:1'],
    ['mixed invoice prior amount', 18, '30.20', 'IDPAG:18|PAID_BEFORE:3020'],
    ['largest canonical amount', 18, '9999999999.99', 'IDPAG:18|PAID_BEFORE:999999999999'],
];
$invalid = [
    ['obsolete IDPAG-only check', 950, '0.00', 'IDPAG:950'],
    ['wrong installment state', 950, '80.00', 'IDPAG:950|PAID_BEFORE:0'],
    ['wrong group', 950, '80.00', 'IDPAG:951|PAID_BEFORE:8000'],
    ['decimal cents in source', 950, '80.00', 'IDPAG:950|PAID_BEFORE:80.00'],
    ['prefix injection', 950, '80.00', 'IDPAG:950|PAID_BEFORE:8000|EXTRA:1'],
    ['leading-zero source cents', 950, '80.00', 'IDPAG:950|PAID_BEFORE:08000'],
    ['leading-zero euro amount', 950, '080.00', 'IDPAG:950|PAID_BEFORE:8000'],
    ['third decimal', 950, '80.001', 'IDPAG:950|PAID_BEFORE:8000'],
    ['scientific notation', 950, '1e2', 'IDPAG:950|PAID_BEFORE:10000'],
    ['negative paid-before', 950, '-0.01', 'IDPAG:950|PAID_BEFORE:-1'],
    ['out-of-range amount', 950, '99999999999.99', 'IDPAG:950|PAID_BEFORE:9999999999999'],
    ['empty source', 950, '0.00', ''],
    ['zero IDPAG', 0, '0.00', 'IDPAG:0|PAID_BEFORE:0'],
    ['missing paid-before', 950, null, 'IDPAG:950|PAID_BEFORE:0'],
    ['non-string paid-before', 950, 80.0, 'IDPAG:950|PAID_BEFORE:8000'],
    ['non-string source', 950, '80.00', ['IDPAG:950|PAID_BEFORE:8000']],
];

foreach ($valid as [$label, $idpag, $paidBefore, $source]) {
    try {
        RedsysGroupIntentSourceIdGuard::assertMatches($idpag, [
            'source_id' => $source, 'paid_before' => $paidBefore,
        ]);
        $passed++;
    } catch (Throwable $exception) {
        $failed++;
        fwrite(STDERR, "FAIL accepted {$label}: {$exception->getMessage()}\n");
    }
}
foreach ($invalid as [$label, $idpag, $paidBefore, $source]) {
    try {
        RedsysGroupIntentSourceIdGuard::assertMatches($idpag, [
            'source_id' => $source, 'paid_before' => $paidBefore,
        ]);
        $failed++;
        fwrite(STDERR, "FAIL rejected {$label}: guard accepted invalid contract\n");
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== 'GROUP_INTENT_CONTRACT_MISMATCH') {
            $failed++;
            fwrite(STDERR, "FAIL wrong error {$label}: {$exception->getMessage()}\n");
        } else {
            $passed++;
        }
    }
}

printf("UC-016 group source-ID contract: PASS %d / FAIL %d\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
