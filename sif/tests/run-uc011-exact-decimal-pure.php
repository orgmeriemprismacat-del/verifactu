<?php

declare(strict_types=1);

// Runs with PHP 8.4 and no MySQL or mbstring, against the actual new helper.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\HistoricalInvoiceDecimal as Decimal;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$passed = 0;
$errors = [];
$test = static function (string $name, callable $run) use (&$passed, &$errors): void {
    try {
        $run();
        $passed++;
    } catch (Throwable $error) {
        $errors[] = $name . ':' . get_class($error);
    }
};
$same = static function (mixed $expected, mixed $actual): void {
    if ($expected !== $actual) {
        throw new RuntimeException('Decimal canonicalization differs');
    }
};
$reject = static function (callable $run): void {
    try {
        $run();
    } catch (SifException $error) {
        if ($error->getCode() === 422) return;
        throw $error;
    }
    throw new RuntimeException('Unsupported decimal was accepted');
};

foreach ([
    '10'=>'10.00', '10.0'=>'10.00', '10.00'=>'10.00',
    '000010.00'=>'10.00', '+10'=>'10.00', '.50'=>'0.50',
    '10.'=>'10.00', '-0.00'=>'0.00', '-10.5'=>'-10.50',
    '9999999999.99'=>'9999999999.99',
] as $input=>$expected) {
    $test('valid-'.$input, static fn () => $same($expected, Decimal::canonical($input)));
}
foreach ([
    '10.001','10.004','10.000','0.001','10.999',
    '9999999999.999','10000000000.00','1e1',
    'invalid','10,00','0x11','--1','1.2.3','',
] as $input) {
    $test('invalid-'.$input, static fn () => $reject(static fn () => Decimal::canonical($input)));
}
foreach (['999.99'=>'999.99','00.10'=>'0.10','0'=>'0.00'] as $input=>$expected) {
    $test('pct-valid-'.$input, static fn () => $same($expected, Decimal::canonical($input,3)));
}
foreach (['1000.00','10.004','999.999','1e2'] as $input) {
    $test('pct-invalid-'.$input, static fn () => $reject(static fn () => Decimal::canonical($input,3)));
}
foreach (['10.00'=>1000,'10.01'=>1001,'-10.01'=>-1001,'0.01'=>1] as $input=>$expected) {
    $test('cents-'.$input, static fn () => $same($expected, Decimal::cents($input)));
}
foreach ([10,10.0,0.1] as $input) {
    $test('numeric-valid-'.(string)$input, static fn () =>
        $same(number_format($input,2,'.',''), Decimal::canonical($input)));
}
foreach ([INF,NAN,[],null,true] as $index=>$input) {
    $test('invalid-type-'.$index, static fn () => $reject(static fn () => Decimal::canonical($input)));
}
echo json_encode([
    'suite'=>'uc011-exact-decimal-pure','passed'=>$passed,'failed'=>count($errors),
    'php'=>PHP_VERSION,'mysql'=>'NOT_EXECUTED','failures'=>$errors,
], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), "\n";
exit($passed === 43 && $errors === [] ? 0 : 1);
