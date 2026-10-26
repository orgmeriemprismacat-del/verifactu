<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/inc/RedsysExactMoney.php';
require_once dirname(__DIR__) . '/inc/apiRedsys.php';

function checkSame(mixed $expected, mixed $actual, string $name): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($name . ': expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
}
function checkThrows(callable $work, string $name): void
{
    try {
        $work();
    } catch (RuntimeException $error) {
        return;
    }
    throw new RuntimeException($name . ': expected a controlled exception');
}

foreach ([
    '0' => ['0.00', 0],
    '0.01' => ['0.01', 1],
    '0,1' => ['0.10', 10],
    '00012,30' => ['12.30', 1230],
    '12.3' => ['12.30', 1230],
    '30' => ['30.00', 3000],
    '20.00' => ['20.00', 2000],
    '50.00' => ['50.00', 5000],
    '9999999999.99' => ['9999999999.99', 999999999999],
] as $raw => [$normalized, $cents]) {
    checkSame($normalized, RedsysExactMoney::canonicalizeRequest((string) $raw), $raw . ' normalized');
    checkSame($cents, RedsysExactMoney::cents($normalized), $raw . ' cents');
}
foreach ([
    '', ' ', '1.001', '0.009', '-1', '+1', '1e3', '1 000', '1.2.3',
    '99999999999', 'INF', 'NaN', '1,234', '1.2345',
] as $bad) {
    checkThrows(static fn () => RedsysExactMoney::canonicalizeRequest($bad), 'invalid raw ' . $bad);
}
foreach (['01.00', '1', '1.2', '1,20', '-0.01', '1e3', '1.001'] as $bad) {
    checkThrows(static fn () => RedsysExactMoney::cents($bad), 'invalid canonical ' . $bad);
}
checkSame(5000, RedsysExactMoney::cents('30.00') + RedsysExactMoney::cents('20.00'), '30 + 20');
checkSame(true, RedsysExactMoney::cents('80.00') < RedsysExactMoney::cents('110.00'), 'pending versus receipt');

// C-03: check the real RedsysAPI JSON boundary, not just a money parser.
// The former float * 100 could serialize 0.29 as 28.999999999999996.
foreach ([
    '0.01' => 1,
    '0.29' => 29,
    '0.58' => 58,
    '1.13' => 113,
    '19.99' => 1999,
    '9999999999.99' => 999999999999,
] as $decimal => $expectedCents) {
    $minorUnits = RedsysExactMoney::cents(
        RedsysExactMoney::canonicalizeRequest((string) $decimal)
    );
    checkSame($expectedCents, $minorUnits, $decimal . ' exact integer cents');
    $gateway = new RedsysAPI();
    $gateway->setParameter('DS_MERCHANT_AMOUNT', $minorUnits);
    $parameters = $gateway->createMerchantParameters();
    $decoded = base64_decode($parameters, true);
    if ($decoded === false) {
        throw new RuntimeException('Could not decode Redsys merchant parameters');
    }
    $merchant = json_decode($decoded, true, 512, JSON_THROW_ON_ERROR);
    checkSame(true, is_int($merchant['DS_MERCHANT_AMOUNT'] ?? null),
        $decimal . ' Redsys amount must be an integer');
    checkSame($expectedCents, $merchant['DS_MERCHANT_AMOUNT'],
        $decimal . ' Redsys encoded cents');
}

echo "PASS RedsysExactMoney and merchant parameters; no database or Redsys network\n";
