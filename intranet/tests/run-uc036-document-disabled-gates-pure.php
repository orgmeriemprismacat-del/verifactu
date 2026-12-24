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
    'document' => $root . '/app/ajax/alumnes/sifDocument.php',
    'query' => $root . '/app/ajax/alumnes/sifFactures.php',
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

// Each complete PHP endpoint can declare global helper functions even when
// its OFF path returns immediately. A new PHP process per case models a fresh
// HTTP request, avoids function redeclarations, and does not inherit secrets.
if (!function_exists('proc_open')) {
    fwrite(STDERR, "[NOT EXECUTED] proc_open required for isolated PHP requests\n");
    exit(2);
}
$run = static function (string $target, string $flag, ?string $value, string $method) use ($paths): array {
    $env = [
        'PATH' => (string) (getenv('PATH') ?: '/usr/bin:/bin'),
        'SIF_UC080_DOCUMENT_ENABLED' => '0',
        'SIF_UC007_QUERY_ENABLED' => '0',
        'SIF_ENV' => 'local',
        'UC036_TEST_METHOD' => $method,
    ];
    if ($value === null) {
        unset($env[$flag]);
    } else {
        $env[$flag] = $value;
    }

    $code = <<<'CHILD'
$_SERVER['REQUEST_METHOD'] = getenv('UC036_TEST_METHOD') ?: 'POST';
http_response_code(200);
ob_start();
try {
    require $argv[1];
    $body = (string) ob_get_clean();
    echo json_encode([
        'status' => http_response_code(),
        'body64' => base64_encode($body),
    ], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    ob_end_clean();
    fwrite(STDERR, get_class($error) . ': ' . $error->getMessage());
    exit(1);
}
CHILD;
    $process = @proc_open(
        [PHP_BINARY, '-r', $code, $paths[$target]],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes,
        dirname(__DIR__),
        $env
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot launch isolated PHP endpoint');
    }
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0 || !is_string($out)) {
        throw new RuntimeException('Endpoint child failed: ' . trim((string) $err));
    }
    $envelope = json_decode($out, true);
    $body = is_array($envelope) && is_string($envelope['body64'] ?? null)
        ? base64_decode($envelope['body64'], true)
        : false;
    if (!is_array($envelope) || !is_int($envelope['status'] ?? null)
        || !is_string($body)) {
        throw new RuntimeException('Malformed child endpoint response');
    }
    return [$envelope['status'], json_decode($body, true), $body];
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
