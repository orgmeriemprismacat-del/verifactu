<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\EnrollmentCancellationInputValidator as Input;

$passes = 0;
$failures = 0;

foreach ([
    'integer' => [42, 42],
    'numeric_string' => ['42', 42],
    'leading_zeros' => ['00042', 42],
    'max_integer' => [(string) PHP_INT_MAX, PHP_INT_MAX],
] as $name => [$input, $expected]) {
    try {
        $actual = Input::positiveEnrollmentId($input, 'Invalid cancellation inscription ID');
        if ($actual !== $expected) {
            throw new RuntimeException('Unexpected normalized enrollment ID');
        }
        ++$passes;
        echo "[PASS] {$name}\n";
    } catch (Throwable $e) {
        ++$failures;
        echo "[FAIL] {$name}: {$e->getMessage()}\n";
    }
}

foreach ([
    'zero_integer' => 0,
    'zero_string' => '000',
    'negative_integer' => -4,
    'decimal_string' => '2.7',
    'float' => 2.7,
    'exponential' => '1e2',
    'signed_string' => '+42',
    'spaced_string' => ' 42 ',
    'boolean' => true,
    'array' => [42],
    'overflow' => (string) PHP_INT_MAX . '0',
] as $name => $input) {
    try {
        Input::positiveEnrollmentId($input, 'Invalid cancellation inscription ID');
        throw new RuntimeException('Invalid value was accepted');
    } catch (SifException $e) {
        if ($e->getCode() !== 422) {
            ++$failures;
            echo "[FAIL] {$name}: unexpected error code\n";
        } else {
            ++$passes;
            echo "[PASS] {$name}\n";
        }
    } catch (Throwable $e) {
        ++$failures;
        echo "[FAIL] {$name}: {$e->getMessage()}\n";
    }
}

echo "UC-072 HTTP input boundary: {$passes} pass, {$failures} fail\n";
exit($failures === 0 && $passes === 15 ? 0 : 1);
