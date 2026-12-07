<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupConfirmedReceiptFundAttributionService;

/**
 * UC-016: exercises the production service's private money parser via
 * reflection. No constructor, PDO, bank, issued invoice or state mutation.
 *
 * Must reject nonstring SQL values before any normalization / rounding.
 */
$service = (new ReflectionClass(GroupConfirmedReceiptFundAttributionService::class))
    ->newInstanceWithoutConstructor();
$parse = new ReflectionMethod(GroupConfirmedReceiptFundAttributionService::class, 'cents');

$accepted = [
    'zero decimal' => ['0.00', 0],
    'zero integer representation' => ['0', 0],
    'one cent' => ['0.01', 1],
    'one decimal fractional digit' => ['1.5', 150],
    'no decimal point' => ['100', 10000],
    'two decimal places' => ['100.00', 10000],
    'trailing zero fractional' => ['100.0', 10000],
    'largest canonical supported amount' => ['9999999999.99', 999999999999],
];
$rejected = [
    'integer value instead of DECIMAL string' => 100,
    'floating amount' => 100.5,
    'floating integer amount' => 100.0,
    'boolean true' => true,
    'boolean false' => false,
    'null value' => null,
    'array value' => [],
    'trimmed leading whitespace' => ' 100.00',
    'trimmed trailing whitespace' => '100.00 ',
    'positive sign' => '+100.00',
    'leading zero alias' => '0100.00',
    'scientific notation' => '1e2',
    'subcent' => '1.234',
    'negative amount' => '-1.00',
    'too large' => '99999999999.00',
    'empty amount' => '',
    'comma decimal' => '100,00',
];

$pass = 0;
$fail = 0;
foreach ($accepted as $label => [$raw, $cents]) {
    try {
        $actual = $parse->invoke($service, $raw);
        if ($actual !== $cents) {
            throw new RuntimeException("Expected {$cents} cents, got " . var_export($actual, true));
        }
        echo "[PASS] {$label}\n";
        ++$pass;
    } catch (Throwable $e) {
        echo "[FAIL] {$label}: {$e->getMessage()}\n";
        ++$fail;
    }
}
foreach ($rejected as $label => $raw) {
    try {
        $parse->invoke($service, $raw);
        echo "[FAIL] {$label}: accepted noncanonical money\n";
        ++$fail;
    } catch (SifException $e) {
        if ($e->getCode() === 422) {
            echo "[PASS] {$label}\n";
            ++$pass;
        } else {
            echo "[FAIL] {$label}: unexpected code {$e->getCode()}\n";
            ++$fail;
        }
    } catch (Throwable $e) {
        echo "[FAIL] {$label}: {$e->getMessage()}\n";
        ++$fail;
    }
}
echo "{$pass} PASS / {$fail} FAIL (real parser via reflection; no DB)\n";
exit($fail === 0 ? 0 : 1);
