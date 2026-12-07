<?php

declare(strict_types=1);

/**
 * UC-112: commercial CURS staging must reject an inconsistent frozen
 * balance before any database operation. This tests the real stager class
 * (private pure guard via reflection + invalid stage() entrypoint).
 *
 * php sif/tests/run-uc112-course-staging-balance-no-db.php
 * No network, fixtures, schema, DB connection, banking, or fiscal writes.
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\CoursePaymentCommercialStager;

final class Uc112NoDbBeforeStagingPdo extends PDO
{
    public int $queries = 0;
    public function __construct() {}
    public function inTransaction(): bool { return false; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->queries;
        throw new LogicException('Database was accessed before frozen-balance validation');
    }
}

$stager = (new ReflectionClass(CoursePaymentCommercialStager::class))
    ->newInstanceWithoutConstructor();
$method = new ReflectionMethod(CoursePaymentCommercialStager::class, 'assertFrozenReceiptWithinContract');
$cases = [
    ['complete first payment', '50.00', '0.00', '50.00', null],
    ['exact partial remainder', '20.00', '30.00', '50.00', null],
    ['smallest positive cent', '0.01', '49.99', '50.00', null],
    ['discounted net contract still valid', '30.00', '20.00', '50.00', null],
    ['receipt beyond total', '51.00', '0.00', '50.00', 409],
    ['cumulative overpayment', '20.00', '40.00', '50.00', 409],
    ['previously overpaid source', '0.01', '50.01', '50.00', 409],
    ['already completely paid', '0.01', '50.00', '50.00', 409],
    ['zero requested amount', '0.00', '0.00', '50.00', 409],
    ['zero frozen total', '0.01', '0.00', '0.00', 409],
    ['invalid monetary text', '1.00', 'foo', '50.00', 422],
    ['negative prior payment', '1.00', '-1.00', '50.00', 422],
];

$passed = 0;
$failed = 0;
$run = static function (
    string $name, ?int $expected, callable $call
) use (&$passed, &$failed): void {
    $actual = null;
    try {
        $call();
    } catch (SifException $error) {
        $actual = $error->getCode();
    } catch (Throwable $error) {
        $actual = 'unexpected:' . get_class($error);
    }
    if ($actual === $expected) {
        echo '[PASS] ' . $name . PHP_EOL;
        ++$passed;
    } else {
        echo '[FAIL] ' . $name . ' expected=' . var_export($expected, true)
            . ' actual=' . var_export($actual, true) . PHP_EOL;
        ++$failed;
    }
};

foreach ($cases as [$name, $receipt, $paid, $total, $status]) {
    $run($name, $status, static fn () => $method->invoke($stager, $receipt, $paid, $total));
}

// A direct call must reject a bad frozen contract before any PDO prepare.
// This protects callers that do not use the PAY-specific controller.
$pdo = new Uc112NoDbBeforeStagingPdo();
$context = [
    'inscription' => ['ID' => 7, 'CURS' => '15', 'ANY' => 2026, 'MES' => '10'],
    'course' => ['NOM_CURS' => 'Synthetic course'],
];
$run('stager rejects overpaid receipt before any SQL', 409, static function () use ($stager, $pdo, $context) {
    $stager->stage($pdo, $context, 42, '20.00', '40.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects a zero contractual total before SQL', 409, static function () use ($stager, $pdo, $context) {
    $stager->stage($pdo, $context, 42, '1.00', '0.00', '0.00', false, 'synthetic-test');
});
$run('stager rejects zero requested amount before SQL', 409, static function () use ($stager, $pdo, $context) {
    $stager->stage($pdo, $context, 42, '0.00', '0.00', '50.00', false, 'synthetic-test');
});
$run('valid frozen receipt without transaction cannot stage rows', 409, static function () use ($stager, $pdo, $context) {
    $stager->stage($pdo, $context, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects zero payment owner before SQL', 422, static function () use ($stager, $pdo, $context) {
    $stager->stage($pdo, $context, 0, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects frozen other IDPAG before SQL', 409, static function () use ($stager, $pdo, $context) {
    $different = $context;
    $different['inscription']['IDPAG'] = 43;
    $stager->stage($pdo, $different, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects non-numeric frozen IDPAG before SQL', 422, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['IDPAG'] = 'invalid';
    $stager->stage($pdo, $invalid, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects explicit null frozen IDPAG before SQL', 422, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['IDPAG'] = null;
    $stager->stage($pdo, $invalid, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects conflicting IDPAG aliases before SQL', 409, static function () use ($stager, $pdo, $context) {
    $conflicting = $context;
    $conflicting['inscription']['IDPAG'] = 42;
    $conflicting['inscription']['idpag'] = 43;
    $stager->stage($pdo, $conflicting, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects malformed secondary IDPAG before SQL', 422, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['IDPAG'] = 42;
    $invalid['inscription']['idpag'] = 'invalid';
    $stager->stage($pdo, $invalid, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager cannot mask null primary with valid secondary', 422, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['IDPAG'] = null;
    $invalid['inscription']['idpag'] = 42;
    $stager->stage($pdo, $invalid, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects contradictory course source ID alias before SQL', 409, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['id'] = 8;
    $stager->stage($pdo, $invalid, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects malformed course source ID alias before SQL', 422, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['id'] = 'wrong';
    $stager->stage($pdo, $invalid, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects oversized frozen payer ID even if request ID saturated', 422, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['IDPAG'] = '9223372036854775808';
    $stager->stage($pdo, $invalid, PHP_INT_MAX, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects oversized inscription source ID before SQL', 422, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['ID'] = '9223372036854775808';
    $stager->stage($pdo, $invalid, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects oversized edition year before SQL', 422, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['ANY'] = '9223372036854775808';
    $stager->stage($pdo, $invalid, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects boolean secondary IDPAG before SQL', 422, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['idpag'] = true;
    $stager->stage($pdo, $invalid, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects float secondary inscription ID before SQL', 422, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['id'] = 7.0;
    $stager->stage($pdo, $invalid, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects a different frozen A_PAGAR before SQL', 409, static function () use ($stager, $pdo, $context) {
    $different = $context;
    $different['inscription']['A_PAGAR'] = '51.00';
    $stager->stage($pdo, $different, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects legacy comma A_PAGAR with mismatched contract before SQL', 409, static function () use ($stager, $pdo, $context) {
    $different = $context;
    $different['inscription']['A_PAGAR'] = '50,01';
    $stager->stage($pdo, $different, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects legacy comma A_PAGAR with three decimals before SQL', 422, static function () use ($stager, $pdo, $context) {
    $different = $context;
    $different['inscription']['A_PAGAR'] = '50,001';
    $stager->stage($pdo, $different, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects float legacy A_PAGAR before SQL', 422, static function () use ($stager, $pdo, $context) {
    $different = $context;
    $different['inscription']['A_PAGAR'] = 50.0;
    $stager->stage($pdo, $different, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects malformed A_PAGAR before SQL', 422, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['A_PAGAR'] = 'fifty';
    $stager->stage($pdo, $invalid, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager rejects explicit null A_PAGAR before SQL', 422, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['A_PAGAR'] = null;
    $stager->stage($pdo, $invalid, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
$run('stager keeps independent balance guard with matching A_PAGAR', 409, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['A_PAGAR'] = '50.00';
    $stager->stage($pdo, $invalid, 42, '20.00', '40.00', '50.00', true, 'synthetic-test');
});
$run('stager checks IDPAG before a matching A_PAGAR could touch SQL', 409, static function () use ($stager, $pdo, $context) {
    $invalid = $context;
    $invalid['inscription']['IDPAG'] = 43;
    $invalid['inscription']['A_PAGAR'] = '50.00';
    $stager->stage($pdo, $invalid, 42, '20.00', '0.00', '50.00', true, 'synthetic-test');
});
if ($pdo->queries !== 0) {
    echo '[FAIL] The staging guard touched PDO before rejecting invalid amounts' . PHP_EOL;
    ++$failed;
} else {
    echo '[PASS] No PDO query on rejected staging' . PHP_EOL;
    ++$passed;
}

// The full small-cent grid gives a deterministic, no-DB property test.
// Use subtraction, not addition, to check the same signed-safe invariant.
$gridPassed = 0;
$gridFailed = 0;
$money = static fn (int $cents): string => intdiv($cents, 100) . '.'
    . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
for ($previous = 0; $previous <= 100; ++$previous) {
    for ($receipt = 1; $receipt <= 100; ++$receipt) {
        $expected = $previous + $receipt <= 100 ? null : 409;
        $actual = null;
        try {
            $method->invoke($stager, $money($receipt), $money($previous), '1.00');
        } catch (SifException $error) {
            $actual = $error->getCode();
        } catch (Throwable $error) {
            $actual = 'unexpected:' . get_class($error);
        }
        if ($expected === $actual) ++$gridPassed;
        else {
            ++$gridFailed;
            if ($gridFailed <= 3) {
                echo '[FAIL] grid paid=' . $previous . ' receipt=' . $receipt . PHP_EOL;
            }
        }
    }
}
echo "UC-112 commercial stage examples: {$passed} PASS / {$failed} FAIL" . PHP_EOL;
echo "UC-112 commercial stage cent grid: {$gridPassed} PASS / {$gridFailed} FAIL" . PHP_EOL;
exit($failed === 0 && $gridFailed === 0 ? 0 : 1);
