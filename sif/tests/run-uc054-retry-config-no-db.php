<?php

declare(strict_types=1);

// UC-054: real config parser, no PDO, SOAP, HTTP, secrets or fiscal writes.
// Explicit invalid retry settings must be rejected, never silently defaulted.
$root = dirname(__DIR__);
$names = [
    'SIF_RUNTIME_SECRETS_FILE',
    'SIF_ENV',
    'SIF_AEAT_MAX_ATTEMPTS',
    'SIF_AEAT_BASE_RETRY_SECONDS',
    'SIF_AEAT_MAX_RETRY_SECONDS',
];
$original = [];
foreach ($names as $name) {
    $original[$name] = getenv($name);
}
$missingFixture = __DIR__ . '/fixtures/uc054-absent-private-runtime-secrets.ini';
if (file_exists($missingFixture)) {
    fwrite(STDERR, '[FAIL] UC054 fixture path must not exist.' . PHP_EOL);
    exit(1);
}
$cases = [
    ['default_unset', [], [3, 60, 3600]],
    ['attempts_one', ['SIF_AEAT_MAX_ATTEMPTS' => '1'], [1, 60, 3600]],
    ['attempts_leading_zeroes', ['SIF_AEAT_MAX_ATTEMPTS' => '0004'], [4, 60, 3600]],
    ['valid_backoff', ['SIF_AEAT_BASE_RETRY_SECONDS' => '0020', 'SIF_AEAT_MAX_RETRY_SECONDS' => '0400'], [3, 20, 400]],
    ['zero_attempts', ['SIF_AEAT_MAX_ATTEMPTS' => '0'], null],
    ['empty_attempts', ['SIF_AEAT_MAX_ATTEMPTS' => ''], null],
    ['negative_attempts', ['SIF_AEAT_MAX_ATTEMPTS' => '-1'], null],
    ['nonnumeric_attempts', ['SIF_AEAT_MAX_ATTEMPTS' => 'bad'], null],
    ['decimal_attempts', ['SIF_AEAT_MAX_ATTEMPTS' => '1.5'], null],
    ['spaced_attempts', ['SIF_AEAT_MAX_ATTEMPTS' => ' 3 '], null],
    ['overflow_attempts', ['SIF_AEAT_MAX_ATTEMPTS' => '9999999999999999999999999999'], null],
    ['zero_base_retry', ['SIF_AEAT_BASE_RETRY_SECONDS' => '0'], null],
    ['zero_max_retry', ['SIF_AEAT_MAX_RETRY_SECONDS' => '0'], null],
    ['invalid_base_retry', ['SIF_AEAT_BASE_RETRY_SECONDS' => 'bad'], null],
    ['overflow_max_retry', ['SIF_AEAT_MAX_RETRY_SECONDS' => '99999999999999999999999999'], null],
    ['inverted_backoff', ['SIF_AEAT_BASE_RETRY_SECONDS' => '120', 'SIF_AEAT_MAX_RETRY_SECONDS' => '60'], null],
];
$failures = 0;
try {
    putenv('SIF_RUNTIME_SECRETS_FILE=' . $missingFixture);
    putenv('SIF_ENV=local');
    foreach ($cases as [$title, $overrides, $expected]) {
        foreach (array_slice($names, 2) as $name) {
            putenv($name);
        }
        foreach ($overrides as $name => $value) {
            putenv($name . '=' . $value);
        }
        $rejected = false;
        $unexpected = false;
        $actual = null;
        try {
            $config = require $root . '/config/sif.php';
            $actual = [
                $config['aeat']['max_attempts'],
                $config['aeat']['base_retry_seconds'],
                $config['aeat']['max_retry_seconds'],
            ];
        } catch (InvalidArgumentException $exception) {
            $rejected = true;
        } catch (Throwable $exception) {
            $unexpected = true;
        }
        $ok = !$unexpected && ($expected === null ? $rejected : (!$rejected && $expected === $actual));
        echo ($ok ? '[PASS] ' : '[FAIL] ') . 'UC054 retry config ' . $title . PHP_EOL;
        if (!$ok) {
            $failures++;
        }
    }
} finally {
    foreach ($original as $name => $value) {
        if ($value === false) {
            putenv($name);
        } else {
            putenv($name . '=' . $value);
        }
    }
}
exit($failures === 0 ? 0 : 1);
