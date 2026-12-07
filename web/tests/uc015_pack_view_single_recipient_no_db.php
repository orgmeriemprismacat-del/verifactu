<?php

declare(strict_types=1);

// UC-015 PACK read-only display boundaries. No MySQL, Redsys or HTTP effects.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

require_once dirname(__DIR__) . '/app/PagamentGrupAutomatic.php';

$reference = new ReflectionMethod(PagamentGrupAutomatic::class, 'packIdFromLegacyObservations');
$balance = new ReflectionMethod(PagamentGrupAutomatic::class, 'assertDisplayBalance');
$passes = 0;
$check = static function (bool $good, string $why) use (&$passes): void {
    if (!$good) {
        throw new RuntimeException('FAIL: ' . $why);
    }
    ++$passes;
};
$deny = static function (ReflectionMethod $method, array $arguments, string $why)
    use ($check): void {
    try {
        $method->invokeArgs(null, $arguments);
    } catch (RuntimeException) {
        $check(true, $why);
        return;
    }
    throw new RuntimeException('Unexpected accepted PACK view: ' . $why);
};

foreach ([
    ['PACK|21 PACK_ORDINAL|1', 21],
    ['PACK|00021 PACK_TOTAL|10.00', 21],
    ['PACK|21 PACK|21', 21],
    ['PACK|2147483647', 2147483647],
] as [$text, $id]) {
    $check($reference->invoke(null, $text) === $id, 'legacy PACK id ' . $id);
}
foreach ([
    '', 'PACK', 'PACK|0', 'PACK|2147483648', 'PACK|21 PACK|22',
    'PACK|21junk', 'PACK|-21', 'PACK|1e2',
] as $bad) {
    $deny($reference, [$bad], 'reject PACK reference ' . $bad);
}
foreach ([
    ['10.00', '0.00'], ['10.00', '2.50'], ['0.01', '0.01'],
] as $good) {
    $check($balance->invoke(null, $good[0], $good[1]) === null,
        'valid display balance');
}
foreach ([
    ['0.00', '0.00'], ['10.00', '10.01'], ['10.00', '0.001'],
    ['10.00', '-0.01'], [null, '0.00'],
] as $bad) {
    $deny($balance, $bad, 'invalid display balance');
}

// This is a source-contract regression, not a MySQL execution test.
// An incomplete amount or a member with unknown type must fail closed.
$viewSource = file_get_contents(dirname(__DIR__) . '/app/PagamentGrupAutomatic.php');
$check(is_string($viewSource)
    && str_contains($viewSource, 'COUNT(*) = COUNT(p.A_PAGAR)')
    && str_contains($viewSource, 'mixed.TIPUS_INSC IS NULL OR mixed.TIPUS_INSC'),
    'query denies null commercial amounts and unknown member types');

echo "UC015 PACK view single recipient: {$passes} PASS (no database)" . PHP_EOL;
exit($passes === 21 ? 0 : 1);
