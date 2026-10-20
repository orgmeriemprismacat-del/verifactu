<?php

declare(strict_types=1);

// UC-054 raw worker-config guard: runs without DB, HTTP, SOAP, certificates.
// Environment changes are limited to this process and restored afterward.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\AeatQueueOperationalAlerts;

$keys = ['SIF_AEAT_MAX_ATTEMPTS', 'SIF_AEAT_BASE_RETRY_SECONDS', 'SIF_AEAT_MAX_RETRY_SECONDS'];
$saved = [];
foreach ($keys as $key) {
    $saved[$key] = getenv($key);
}

$normal = ['max_attempts' => 3, 'base_retry_seconds' => 60, 'max_retry_seconds' => 3600];
$cases = [
    ['defaults_without_env', [], $normal, true],
    ['explicit_valid_default', ['SIF_AEAT_MAX_ATTEMPTS' => '3'], $normal, true],
    ['explicit_valid_padded', ['SIF_AEAT_MAX_ATTEMPTS' => '0003'], $normal, true],
    ['explicit_max_zero_hidden_by_php_fallback', ['SIF_AEAT_MAX_ATTEMPTS' => '0'], $normal, false],
    ['explicit_max_empty', ['SIF_AEAT_MAX_ATTEMPTS' => ''], $normal, false],
    ['explicit_max_negative', ['SIF_AEAT_MAX_ATTEMPTS' => '-1'], $normal, false],
    ['explicit_max_decimal', ['SIF_AEAT_MAX_ATTEMPTS' => '2.5'], $normal, false],
    ['explicit_max_non_numeric', ['SIF_AEAT_MAX_ATTEMPTS' => 'oops'], $normal, false],
    ['explicit_max_overflow', ['SIF_AEAT_MAX_ATTEMPTS' => ((string) PHP_INT_MAX) . '0'], $normal, false],
    ['explicit_max_mismatch', ['SIF_AEAT_MAX_ATTEMPTS' => '4'], $normal, false],
    ['explicit_valid_custom', ['SIF_AEAT_MAX_ATTEMPTS' => '4'], array_replace($normal, ['max_attempts' => 4]), true],
    ['config_max_zero', [], array_replace($normal, ['max_attempts' => 0]), false],
    ['config_max_string', [], array_replace($normal, ['max_attempts' => '3']), false],
    ['explicit_base_retry_zero', ['SIF_AEAT_BASE_RETRY_SECONDS' => '0'], $normal, false],
    ['explicit_max_retry_zero', ['SIF_AEAT_MAX_RETRY_SECONDS' => '0'], $normal, false],
    ['explicit_base_retry_invalid', ['SIF_AEAT_BASE_RETRY_SECONDS' => '60.0'], $normal, false],
    ['explicit_max_retry_mismatch', ['SIF_AEAT_MAX_RETRY_SECONDS' => '120'], $normal, false],
    ['inverted_retry_bounds', [], array_replace($normal, ['base_retry_seconds' => 3601]), false],
    ['valid_retry_bounds_equal', [
        'SIF_AEAT_BASE_RETRY_SECONDS' => '60',
        'SIF_AEAT_MAX_RETRY_SECONDS' => '60',
    ], array_replace($normal, ['max_retry_seconds' => 60]), true],
];

$failed = 0;
try {
    foreach ($cases as [$name, $overrides, $config, $expected]) {
        foreach ($keys as $key) {
            putenv($key);
        }
        foreach ($overrides as $key => $value) {
            putenv($key . '=' . $value);
        }
        $actual = AeatQueueOperationalAlerts::configuredWorkerLimitsValid($config);
        if ($actual !== $expected) {
            $failed++;
            fwrite(STDERR, '[FAIL] UC054 worker config: ' . $name . PHP_EOL);
        } else {
            echo '[PASS] UC054 worker config: ' . $name . PHP_EOL;
        }
    }
} finally {
    foreach ($saved as $key => $value) {
        $value === false ? putenv($key) : putenv($key . '=' . $value);
    }
}
exit($failed === 0 ? 0 : 1);
