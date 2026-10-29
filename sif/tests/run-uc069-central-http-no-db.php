<?php
declare(strict_types=1);

/** Actual InvoiceService under PHP cli-server, loopback only, without DB. */
$listener = @stream_socket_server('tcp://127.0.0.1:0', $errno, $message);
if (!is_resource($listener)) throw new RuntimeException('No loopback port: ' . $message);
$hostPort = stream_socket_get_name($listener, false);
fclose($listener);
$parts = explode(':', (string) $hostPort);
$port = (int) end($parts);
if ($port < 1024 || $port > 65535) throw new RuntimeException('Invalid loopback port');

$log = tempnam(sys_get_temp_dir(), 'uc069-http-');
if (!is_string($log)) throw new RuntimeException('Cannot create test log');
$proc = null;
try {
    $proc = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', __DIR__ . '/fixtures'],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes,
        dirname(__DIR__)
    );
    if (!is_resource($proc)) throw new RuntimeException('Cannot start PHP loopback server');
    fclose($pipes[0]);
    $url = 'http://127.0.0.1:' . $port . '/uc069-test-http-central-guard.php';
    $passed = 0;
    foreach ([1, 2] as $requestNo) {
        $result = false;
        $headers = [];
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $result = @file_get_contents($url, false, stream_context_create([
                'http' => ['method' => 'GET', 'ignore_errors' => true, 'timeout' => 1],
            ]));
            $headers = $http_response_header ?? [];
            if ($result !== false && $headers !== []) break;
            usleep(50000);
        }
        if ($result !== 'UC069_HTTP_403_NO_GATE'
            || preg_match('/^HTTP\/\S+\s+403(?:\s|$)/', (string) ($headers[0] ?? '')) !== 1) {
            throw new RuntimeException('UC069 TEST HTTP allowed missing gate at request ' . $requestNo);
        }
        $passed++;
    }
    echo "UC069 central TEST HTTP entry: {$passed} PASS / 0 FAIL (loopback only)\n";
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    @unlink($log);
}
