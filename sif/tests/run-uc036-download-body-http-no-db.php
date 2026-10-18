<?php

declare(strict_types=1);

// UC-036: bounded real HTTP request to the real PAY download.php endpoint.
// Only 405 and oversized 413 paths are exercised; both run BEFORE config,
// ConnectionFactory, HMAC claims, invoice DB, storage or AEAT. Loopback only.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
if (!function_exists('proc_open') || !function_exists('stream_socket_server')) {
    fwrite(STDERR, "[NOT EXECUTED] PHP process/socket support is required\n");
    exit(2);
}

$publicRoot = dirname(__DIR__) . '/public';
$listener = @stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
if (!is_resource($listener)) {
    fwrite(STDERR, "[NOT EXECUTED] No loopback test port: {$errorMessage}\n");
    exit(2);
}
$bound = stream_socket_get_name($listener, false);
fclose($listener);
if (!is_string($bound) || preg_match('/:(\d+)$/D', $bound, $m) !== 1) {
    fwrite(STDERR, "[NOT EXECUTED] Test port could not be resolved\n");
    exit(2);
}
$port = (int) $m[1];
$process = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $publicRoot],
    [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
    $pipes,
    dirname(__DIR__),
    ['SIF_ENV' => 'development']
);
if (!is_resource($process)) {
    fwrite(STDERR, "[NOT EXECUTED] Local PHP server could not be started\n");
    exit(2);
}
fclose($pipes[0]);

$passed = 0;
$failed = 0;
$assert = static function (bool $ok, string $name) use (&$passed, &$failed): void {
    if ($ok) {
        ++$passed;
        echo "[PASS] {$name}\n";
    } else {
        ++$failed;
        fwrite(STDERR, "[FAIL] {$name}\n");
    }
};

try {
    $ready = false;
    for ($i = 0; $i < 60; ++$i) {
        $probe = @stream_socket_client('tcp://127.0.0.1:' . $port, $code, $error, 0.15);
        if (is_resource($probe)) {
            fclose($probe);
            $ready = true;
            break;
        }
        usleep(50000);
    }
    if (!$ready) {
        fwrite(STDERR, "[NOT EXECUTED] Local PHP server failed to start\n");
        exit(2);
    }

    $request = static function (string $method, string $body) use ($port): array {
        $socket = @stream_socket_client('tcp://127.0.0.1:' . $port, $code, $error, 2);
        if (!is_resource($socket)) {
            throw new RuntimeException('Loopback request failed: ' . $error);
        }
        stream_set_timeout($socket, 5);
        $wire = $method . " /api/documents/download.php HTTP/1.1\r\n"
            . "Host: localhost\r\n"
            . "Connection: close\r\n"
            . "Content-Type: application/json\r\n"
            . "Content-Length: " . strlen($body) . "\r\n\r\n"
            . $body;
        $sent = 0;
        while ($sent < strlen($wire)) {
            $n = fwrite($socket, substr($wire, $sent));
            if ($n === false || $n === 0) {
                fclose($socket);
                throw new RuntimeException('Incomplete request write');
            }
            $sent += $n;
        }
        $response = stream_get_contents($socket);
        $timedOut = stream_get_meta_data($socket)['timed_out'] ?? false;
        fclose($socket);
        if ($timedOut || !is_string($response)) {
            throw new RuntimeException('HTTP response timeout');
        }
        $firstLine = strtok($response, "\r\n");
        preg_match('/^HTTP\/1\.[01] (\d{3})\b/', (string) $firstLine, $match);
        $parts = preg_split('/\r\n\r\n/', $response, 2);
        return [(int) ($match[1] ?? 0), (string) ($parts[1] ?? '')];
    };

    [$getStatus, $getBody] = $request('GET', '');
    $assert($getStatus === 405, 'GET rejected before DB with 405');
    $assert(str_contains($getBody, 'Method not allowed'), 'GET response is JSON method error');

    foreach ([131073, 150000] as $size) {
        [$status, $body] = $request('POST', str_repeat('x', $size));
        $assert($status === 413, "{$size} byte POST rejected before DB with 413");
        $decoded = json_decode($body, true);
        $assert(is_array($decoded)
            && ($decoded['ok'] ?? true) === false
            && ($decoded['error'] ?? '') === 'Document request body too large',
            "{$size} byte POST returns bounded JSON failure");
    }
} catch (Throwable $e) {
    ++$failed;
    fwrite(STDERR, "[FAIL] local HTTP boundary: {$e->getMessage()}\n");
} finally {
    proc_terminate($process);
    foreach ([$pipes[1], $pipes[2]] as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }
    proc_close($process);
}

echo "{$passed} passed, {$failed} failed\n";
exit($failed === 0 && $passed > 0 ? 0 : 1);
