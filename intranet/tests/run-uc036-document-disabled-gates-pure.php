<?php

declare(strict_types=1);

// UC-036/UC-007/UC-080: exercise the real INTRANET entrypoints only while
// disabled. They must return before requiring session, config, SQL, network
// clients, billing logic or any document bytes. No flags are enabled here.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}

$root = dirname(__DIR__);
$paths = [
    'document' => $root . '/ajax/alumnes/sifDocument.php',
    'query' => $root . '/ajax/alumnes/sifFactures.php',
];
foreach ($paths as $path) {
    if (!is_file($path)) {
        fwrite(STDERR, "[NOT EXECUTED] Missing canonical endpoint: {$path}\n");
        exit(2);
    }
}

$passed = 0;
$failed = 0;
$reports = [];
$assert = static function (bool $condition, string $name) use (&$passed, &$failed, &$reports): void {
    if ($condition) {
        ++$passed;
        $reports[] = "[PASS] {$name}";
    } else {
        ++$failed;
        $reports[] = "[FAIL] {$name}";
    }
};

// The early return itself is a safety invariant, not merely a JSON fixture.
foreach ([
    'document' => ['SIF_UC080_DOCUMENT_ENABLED', "=== '1'", 'SifInvoiceReadContext.php'],
    'query' => ['SIF_UC007_QUERY_ENABLED', "=== '1'", 'SifInvoiceReadContext.php'],
] as $target => [$flag, $strictValueCheck, $firstDependency]) {
    $source = file_get_contents($paths[$target]);
    $flagPosition = is_string($source) ? strpos($source, $flag) : false;
    $guardPosition = is_string($source) ? strpos($source, 'if (!$uc0') : false;
    $dependencyPosition = is_string($source) ? strpos($source, $firstDependency) : false;
    $assert(
        is_string($source)
            && str_contains($source, $strictValueCheck)
            && $flagPosition !== false
            && $guardPosition !== false
            && $dependencyPosition !== false
            && $flagPosition < $guardPosition
            && $guardPosition < $dependencyPosition,
        "{$target} uses a strict OFF guard before dependencies"
    );
}

$run = static function (string $target, string $flag, ?string $value, string $method) use ($paths): array {
    $oldEnv = getenv($flag);
    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    if ($value === null) {
        putenv($flag);
    } else {
        putenv($flag . '=' . $value);
    }
    $_SERVER['REQUEST_METHOD'] = $method;
    http_response_code(200);
    $startingLevel = ob_get_level();
    ob_start();
    try {
        (static function (string $file): void {
            require $file;
        })($paths[$target]);
        $body = (string) ob_get_clean();
        $status = http_response_code();
        return [$status, json_decode($body, true), $body];
    } finally {
        while (ob_get_level() > $startingLevel) {
            ob_end_clean();
        }
        if ($oldEnv === false) {
            putenv($flag);
        } else {
            putenv($flag . '=' . $oldEnv);
        }
        if ($oldMethod === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $oldMethod;
        }
    }
};

foreach ([null, '0', 'false', 'true'] as $disabledValue) {
    $label = $disabledValue === null ? 'unset' : $disabledValue;
    foreach ([
        ['document', 'SIF_UC080_DOCUMENT_ENABLED', 503],
        ['query', 'SIF_UC007_QUERY_ENABLED', 200],
    ] as [$target, $flag, $expectedStatus]) {
        try {
            [$status, $payload, $raw] = $run($target, $flag, $disabledValue, 'POST');
            $shape = $target === 'document'
                ? is_array($payload)
                    && ($payload['ok'] ?? true) === false
                    && ($payload['error'] ?? '') === 'SIF document delivery is disabled'
                : is_array($payload)
                    && ($payload['ok'] ?? false) === true
                    && ($payload['resolution'] ?? '') === 'FEATURE_DISABLED'
                    && ($payload['results'] ?? null) === []
                    && ($payload['count'] ?? -1) === 0;
            $assert($status === $expectedStatus && $shape
                && !str_starts_with($raw, '%PDF-'),
                "{$target} {$flag}={$label} does not reach private document access");
        } catch (Throwable $error) {
            $assert(false, "{$target} {$flag}={$label}: " . get_class($error));
        }
    }
}

// Even GET must not bypass a disabled document-delivery gate.
try {
    [$status, $payload] = $run('document', 'SIF_UC080_DOCUMENT_ENABLED', '0', 'GET');
    $assert($status === 503 && ($payload['ok'] ?? true) === false,
        'UC-080 disabled gate takes precedence over HTTP method');
} catch (Throwable $error) {
    $assert(false, 'UC-080 disabled GET: ' . get_class($error));
}

foreach ($reports as $report) {
    fwrite(str_starts_with($report, '[FAIL]') ? STDERR : STDOUT, $report . PHP_EOL);
}
echo "UC-036 disabled document entrypoints: {$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed === 11 ? 0 : 1);
