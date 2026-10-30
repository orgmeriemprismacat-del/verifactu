<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/app/inc/RedsysExactMoney.php';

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
echo "PASS RedsysExactMoney pure PHP; no database or Redsys\n";
