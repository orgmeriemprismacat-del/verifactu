<?php

declare(strict_types=1);

/**
 * UC-016 GRUP: the callback amount boundary must reject non-canonical money.
 *
 * Exact private-method regression against the current canonical SIF class.
 * There is intentionally no PDO, network, payment registration or fiscal write.
 *
 * This test exercises the current owner branch before any merge to main.
 * The fiscal stage and the callback also reject coercible, ambiguous IDPAG.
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

// The persisted Redsys IDPAG and the frozen SIF snapshot must preserve the
// exact same positive group identity; never cast an exponent, float or
// overflowing string into another IDPAG while replaying a receipt.
$groupIdMethod = $reflection->getMethod('idpag');
$canonicalIdMethod = $reflection->getMethod('positiveGroupIdpag');
foreach ([7, '7', 2048, '2048'] as $value) {
    foreach ([
        'validated notification' => static fn () => $groupIdMethod->invoke($subject, ['IDPAG' => $value]),
        'frozen snapshot ID parser' => static fn () => $canonicalIdMethod->invoke($subject, $value),
    ] as $label => $call) {
        try {
            if ($call() !== (int) $value) throw new RuntimeException('Group IDPAG lost its identity');
            ++$passed;
        } catch (Throwable $error) {
            ++$failed;
            fwrite(STDERR, 'FAIL accepted: ' . $label . PHP_EOL);
        }
    }
}
foreach ([
    null, '', 0, '0', '-1', '+7', '07', ' 7 ', '7.0',
    '7e0', 7.0, true, false, [], '9223372036854775808',
] as $value) {
    foreach ([
        'validated notification' => static fn () => $groupIdMethod->invoke($subject, ['IDPAG' => $value]),
        'frozen snapshot ID parser' => static fn () => $canonicalIdMethod->invoke($subject, $value),
    ] as $label => $call) {
        try {
            $call();
            ++$failed;
            fwrite(STDERR, 'FAIL accepted invalid group IDPAG: ' . $label . PHP_EOL);
        } catch (SifException $error) {
            if ($error->getCode() === 422) ++$passed;
            else ++$failed;
        } catch (Throwable $error) {
            ++$failed;
            fwrite(STDERR, 'FAIL unexpected group IDPAG error: ' . $label . PHP_EOL);
        }
    }
}
$serviceSource = file_get_contents(
    dirname(__DIR__) . '/src/Service/RedsysGroupInvoiceService.php'
);
if (is_string($serviceSource)
    && str_contains($serviceSource, '$idpag = $this->positiveGroupIdpag(')
    && str_contains($serviceSource, "'payment'] ?? null")) {
    ++$passed;
} else {
    ++$failed;
    fwrite(STDERR, 'FAIL stageCommercialPayload does not recheck frozen IDPAG' . PHP_EOL);
}

printf("UC-016 GRUP callback exact-money contract: PASS %d / FAIL %d\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
