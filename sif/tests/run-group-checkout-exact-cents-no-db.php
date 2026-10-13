<?php

declare(strict_types=1);

// Offline C-03 regression: neither MySQL nor Redsys credentials/network needed.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require_once dirname(__DIR__, 2) . '/web/inc/CheckoutExactMoney.php';
require_once dirname(__DIR__, 2) . '/web/inc/apiRedsys.php';

$passed = 0;
$failed = 0;
$check = static function (string $name, callable $test) use (&$passed, &$failed): void {
    try {
        $test();
        echo "[PASS] $name\n";
        ++$passed;
    } catch (Throwable $error) {
        fwrite(STDERR, "[FAIL] $name: " . $error->getMessage() . "\n");
        ++$failed;
    }
};
$same = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true));
    }
};

foreach ([
    ['0.01', '0.01', 1],
    ['0.29', '0.29', 29],
    ['0,58', '0.58', 58],
    ['1.13', '1.13', 113],
    ['19.99', '19.99', 1999],
    ['50', '50.00', 5000],
    ['001.2', '1.20', 120],
    ['9999999999.99', '9999999999.99', 999999999999],
] as [$raw, $canonical, $expectedCents]) {
    $check("exact cents $raw", static function () use ($raw, $canonical, $expectedCents, $same): void {
        $normalized = CheckoutExactMoney::normalizeRequested($raw);
        $same($canonical, $normalized);
        $minor = CheckoutExactMoney::cents($normalized);
        $same($expectedCents, $minor);
        $same($canonical, CheckoutExactMoney::decimal($minor));

        // Follow the same setParameter/createMerchantParameters used by PAY.
        $redsys = new RedsysAPI();
        $redsys->setParameter('DS_MERCHANT_AMOUNT', $minor);
        $encoded = $redsys->createMerchantParameters();
        $parsed = json_decode(base64_decode($encoded, true), true, 512, JSON_THROW_ON_ERROR);
        $same(true, is_int($parsed['DS_MERCHANT_AMOUNT'] ?? null));
        $same($expectedCents, $parsed['DS_MERCHANT_AMOUNT']);
    });
}

foreach (['', '0', '0.00', '-0.01', '1.234', '1e2', '1 2', '10000000000.00'] as $bad) {
    $check("reject invalid input " . var_export($bad, true), static function () use ($bad): void {
        try {
            CheckoutExactMoney::normalizeRequested($bad);
        } catch (RuntimeException $error) {
            if ($error->getMessage() === 'GROUP_PAYMENT_AMOUNT_INVALID') {
                return;
            }
            throw $error;
        }
        throw new RuntimeException('Invalid value was accepted');
    });
}

foreach (['1.2', '01.20', ' 1.20', '1.200', '1e2'] as $bad) {
    $check("reject noncanonical SIF amount " . var_export($bad, true), static function () use ($bad): void {
        try {
            CheckoutExactMoney::cents($bad);
        } catch (RuntimeException $error) {
            if ($error->getMessage() === 'CHECKOUT_MONEY_NON_CANONICAL') {
                return;
            }
            throw $error;
        }
        throw new RuntimeException('Noncanonical SIF amount was accepted');
    });
}

$check('exact partial comparison 0.29 < 0.30', static function () use ($same): void {
    $same(true, CheckoutExactMoney::cents('0.30') > CheckoutExactMoney::cents('0.29'));
});
$check('Redsys cutover routes use exact helper and preserve legacy branch', static function () use ($same): void {
    $route = file_get_contents(dirname(__DIR__, 2) . '/web/pagina_efectuar_pagament_grup_automatic.php');
    if (!is_string($route)) {
        throw new RuntimeException('Checkout route not readable');
    }
    foreach ([
        "CheckoutExactMoney::normalizeRequested(",
        "CheckoutExactMoney::cents((string) \$validatedGroupIntent['amount'])",
        "CheckoutExactMoney::cents((string) \$validatedPackCheckout['payment_amount'])",
        "GROUP_INTENT_AMOUNT_MISMATCH",
        '$amount = $importPagare * 100;',
    ] as $needle) {
        $same(true, str_contains($route, $needle));
    }
});

echo "C-03 exact cents: $passed passed, $failed failed; network=false, mysql=false\n";
exit($failed === 0 && $passed === 23 ? 0 : 1);
