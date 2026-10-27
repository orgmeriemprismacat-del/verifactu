<?php

declare(strict_types=1);

// UC-036: the actual INTRANET HTTP endpoints must be inert while OFF.
// Test exclusively on PHP's loopback server with a sterile child environment:
// no application DB, SIF, HMAC, credentials, fiscal writes or external network.
// This is independent of the existing SIF/PAY HTTP boundary test.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
if (!function_exists('proc_open') || !function_exists('stream_socket_server')) {
    fwrite(STDERR, "[NOT EXECUTED] PHP process/socket functions unavailable\n");
    exit(2);
}

$root = dirname(__DIR__);
$routes = [
    '/ajax/alumnes/sifDocument.php',
    '/ajax/alumnes/sifFactures.php',
    '/ajax/alumnes/descarregaFactura.php',
];
foreach ($routes as $route) {
    if (!is_file($root . $route)) {
        fwrite(STDERR, "[NOT EXECUTED] Missing canonical route: {$route}\n");
        exit(2);
    }
}

$listener = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if (!is_resource($listener)) {
    fwrite(STDERR, "[NOT EXECUTED] Loopback unavailable\n");
    exit(2);
}
$bound = stream_socket_get_name($listener, false);
fclose($listener);
if (!is_string($bound) || preg_match('/:(\d+)$/D', $bound, $match) !== 1) {
    fwrite(STDERR, "[NOT EXECUTED] Failed to determine bound port\n");
    exit(2);
}
$port = (int) $match[1];

// Do not inherit the parent process credentials or app configuration.
$childEnvironment = [
    'SIF_UC080_DOCUMENT_ENABLED' => '0',
    'SIF_UC007_QUERY_ENABLED' => '0',
    'SIF_ENV' => 'local',
    'PATH' => getenv('PATH') ?: '/usr/bin:/bin',
];
$process = @proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $root],
    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
    $pipes,
    $root,
    $childEnvironment
);
if (!is_resource($process)) {
    fwrite(STDERR, "[NOT EXECUTED] Could not create PHP test server\n");
    exit(2);
}
fclose($pipes[0]);

$passed = 0;
$failed = 0;
$check = static function (string $name, bool $ok) use (&$passed, &$failed): void {
    if ($ok) {
        ++$passed;
        fwrite(STDOUT, "[PASS] {$name}\n");
    } else {
        ++$failed;
        fwrite(STDERR, "[FAIL] {$name}\n");
    }
};

$request = static function (string $route, string $method) use ($port): array {
    $socket = @stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $errstr, 2);
    if (!is_resource($socket)) {
        throw new RuntimeException('Cannot connect to isolated local HTTP server');
    }
    stream_set_timeout($socket, 5);
    try {
        $wire = "{$method} {$route} HTTP/1.1\r\n"
            . "Host: 127.0.0.1\r\n"
            . "Connection: close\r\n"
            . "Content-Type: application/json\r\n"
            . "Content-Length: 2\r\n\r\n{}";
        $length = strlen($wire);
        for ($sent = 0; $sent < $length;) {
            $n = fwrite($socket, substr($wire, $sent));
            if ($n === false || $n === 0) {
                throw new RuntimeException('Incomplete local HTTP request write');
            }
            $sent += $n;
        }
        $response = stream_get_contents($socket);
        if ((stream_get_meta_data($socket)['timed_out'] ?? false)
            || !is_string($response)) {
            throw new RuntimeException('Local HTTP response was incomplete');
        }
    } finally {
        fclose($socket);
    }
    if (preg_match('/^HTTP\/1\.[01] (\d{3})\b/', $response, $status) !== 1) {
        throw new RuntimeException('Missing local HTTP status');
    }
    $parts = preg_split('/\r\n\r\n/', $response, 2);
    if (!is_array($parts) || count($parts) !== 2) {
        throw new RuntimeException('Incomplete local HTTP response');
    }
    return [(int) $status[1], $parts[0], $parts[1]];
};

try {
    $ready = false;
    for ($attempt = 0; $attempt < 60; ++$attempt) {
        $socket = @stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $errstr, 0.15);
        if (is_resource($socket)) {
            fclose($socket);
            $ready = true;
            break;
        }
        usleep(50000);
    }
    if (!$ready) {
        throw new RuntimeException('Local PHP test server did not start');
    }

    foreach (['GET', 'POST'] as $method) {
        [$status, $headers, $body] = $request('/ajax/alumnes/sifDocument.php', $method);
        $decoded = json_decode($body, true);
        $check("UC-080 {$method} remains disabled with 503", $status === 503
            && is_array($decoded) && ($decoded['ok'] ?? true) === false
            && ($decoded['error'] ?? '') === 'SIF document delivery is disabled'
            && stripos($headers, 'no-store') !== false
            && !str_starts_with($body, '%PDF-'));

        [$status, $headers, $body] = $request('/ajax/alumnes/sifFactures.php', $method);
        $decoded = json_decode($body, true);
        $check("UC-007 {$method} returns no enabled query results", $status === 200
            && is_array($decoded) && ($decoded['ok'] ?? false) === true
            && ($decoded['resolution'] ?? '') === 'FEATURE_DISABLED'
            && ($decoded['results'] ?? null) === []
            && ($decoded['count'] ?? -1) === 0
            && stripos($headers, 'no-store') !== false);

        [$status, $headers, $body] = $request('/ajax/alumnes/descarregaFactura.php', $method);
        $expectedStatus = $method === 'GET' ? 405 : 410;
        $expectedMessage = $method === 'GET' ? 'mètode no permès' : 'descàrrega històrica retirada';
        $check("Legacy PDF {$method} remains retired with {$expectedStatus}",
            $status === $expectedStatus
            && str_contains($body, $expectedMessage)
            && stripos($headers, 'no-store') !== false
            && !str_starts_with($body, '%PDF-'));
    }
} catch (Throwable $error) {
    $check('loopback HTTP execution: ' . get_class($error), false);
} finally {
    proc_terminate($process);
    foreach ([$pipes[1], $pipes[2]] as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }
    proc_close($process);
}
echo "UC-036 INTRANET real OFF HTTP: {$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed === 6 ? 0 : 1);
