<?php

declare(strict_types=1);

/**
 * UC-016 GRUP: the callback amount boundary must reject non-canonical money.
 *
 * Exact private-method regression against the current canonical SIF class.
 * There is intentionally no PDO, network, payment registration or fiscal write.
 *
 * This test is expected to FAIL on main@40a7c5c (17/10/2026) until the
 * existing owner of RedsysGroupInvoiceService (#976) fixes the float boundary.
 * Never replace the service in a parallel PR to make this test pass.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysGroupInvoiceService;

$reflection = new ReflectionClass(RedsysGroupInvoiceService::class);
$subject = $reflection->newInstanceWithoutConstructor();
$method = $reflection->getMethod('amount');
$passed = 0;
$failed = 0;

$accept = [
    'minimum confirmed cent' => ['0.01', '0.01'],
    'ordinary charge' => ['80.00', '80.00'],
    'large canonical amount' => ['1000000.25', '1000000.25'],
];
foreach ($accept as $label => [$raw, $expected]) {
    try {
        $result = $method->invoke($subject, ['IMPORT' => $raw]);
        if ($result !== $expected) {
            throw new RuntimeException('Expected ' . $expected . ', got ' . var_export($result, true));
        }
        ++$passed;
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, 'FAIL accepted: ' . $label . ' (' . get_class($error) . ')'. PHP_EOL);
    }
}

$reject = [
    'fractional third decimal' => '1.005',
    'scientific notation' => '1e2',
    'negative charge' => '-1.00',
    'zero charge' => '0.00',
    'surrounding whitespace' => ' 1.00 ',
    'leading zeroes' => '01.00',
    'numeric float input' => 80.0,
    'decimal comma' => '1,00',
    'missing amount' => null,
];
foreach ($reject as $label => $raw) {
    try {
        $result = $method->invoke($subject, ['IMPORT' => $raw]);
        ++$failed;
        fwrite(STDERR, 'FAIL rejected: ' . $label
            . ' (normalized to ' . var_export($result, true) . ')' . PHP_EOL);
    } catch (SifException $error) {
        if ($error->getCode() !== 422) {
            ++$failed;
            fwrite(STDERR, 'FAIL rejection status: ' . $label . PHP_EOL);
        } else {
            ++$passed;
        }
    } catch (Throwable $error) {
        ++$failed;
        fwrite(STDERR, 'FAIL unexpected exception: ' . $label
            . ' (' . get_class($error) . ')' . PHP_EOL);
    }
}

printf("UC-016 GRUP callback exact-money contract: PASS %d / FAIL %d\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
