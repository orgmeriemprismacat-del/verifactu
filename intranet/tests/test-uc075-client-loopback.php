<?php

declare(strict_types=1);

/** Real shared client to a synthetic loopback PHP server; no SIF/AEAT/DB host. */
require dirname(__DIR__) . '/SifInternalApiClient.php';
$temporary = sys_get_temp_dir() . '/uc075-client-' . bin2hex(random_bytes(10));
mkdir($temporary, 0700);
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $message);
if (!is_resource($socket)) throw new RuntimeException('Cannot reserve local test port');
$address = stream_socket_get_name($socket, false); fclose($socket);
$port = (int) substr($address, strrpos($address, ':') + 1);
$router = <<<'PHP'
<?php
$body = file_get_contents('php://input');
$headers = array_change_key_case(getallheaders(), CASE_LOWER);
$path = '/api/factures/fiscal-record-correction.php';
$canonical = implode("\n", ['POST', $path, $headers['x-sif-timestamp'], $headers['x-sif-request-id'],
    $headers['x-sif-actor-id'], $headers['x-sif-actor-roles'], hash('sha256', $body)]);
$verified = hash_equals(hash_hmac('sha256', $canonical, 'synthetic-loopback-secret'), $headers['x-sif-signature']);
header('Content-Type: application/json');
echo json_encode(['ok' => $verified, 'synthetic_path' => $_SERVER['REQUEST_URI'],
    'synthetic_payload' => json_decode($body, true), 'synthetic_actor' => $headers['x-sif-actor-id'],
    'synthetic_roles' => $headers['x-sif-actor-roles']]);
PHP;
file_put_contents($temporary . '/router.php', $router);
$command = [PHP_BINARY];
if (is_string(php_ini_loaded_file())) array_push($command, '-c', php_ini_loaded_file());
array_push($command, '-S', '127.0.0.1:' . $port, $temporary . '/router.php');
$process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $temporary . '/stdout', 'a'],
    2 => ['file', $temporary . '/stderr', 'a']], $pipes);
if (!is_resource($process)) throw new RuntimeException('Cannot start synthetic HTTP server');
fclose($pipes[0]);
$oldHttp = getenv('SIF_INTERNAL_API_ALLOW_HTTP');
try {
    $ready = false;
    for ($i = 0; $i < 30; ++$i) {
        $connection = @stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $message, 0.05);
        if (is_resource($connection)) { fclose($connection); $ready = true; break; }
        usleep(20000);
    }
    if (!$ready) throw new RuntimeException('Synthetic HTTP server did not start');
    putenv('SIF_INTERNAL_API_ALLOW_HTTP=1'); // Test process only, not an application enable flag.
    $client = new SifInternalApiClient('http://127.0.0.1:' . $port . '/sif/public/api/factures/query.php',
        '/api/factures/query.php', 'synthetic-key', 'synthetic-loopback-secret');
    $payload = ['action' => 'approve_record', 'uuid_factura' => '00000000-0000-4000-8000-000000000075',
        'record_type' => 'ANULACIO', 'input' => ['reason' => 'SYNTHETIC_TEST']];
    $response = $client->manageFiscalRecordCorrection('server-actor', [' APPROVER ', 'EXECUTOR'], $payload);
    $checks = [
        'shared canonical HMAC verified' => ($response['ok'] ?? false) === true,
        'dedicated fiscal endpoint preserves nested deployment' => ($response['synthetic_path'] ?? '') === '/sif/public/api/factures/fiscal-record-correction.php',
        'payload unchanged by transport' => ($response['synthetic_payload'] ?? null) === $payload,
        'actor bound in signed headers' => ($response['synthetic_actor'] ?? '') === 'server-actor',
        'roles normalized by shared client' => ($response['synthetic_roles'] ?? '') === 'APPROVER,EXECUTOR',
        'HTTP result retained for caller policy' => ($response['_http_status'] ?? null) === 200,
    ];
    foreach ($checks as $label => $ok) {
        if (!$ok) throw new RuntimeException('FAIL ' . $label);
        echo '[PASS] ' . $label . PHP_EOL;
    }
    echo "UC-075 client: 6 PASS / 0 FAIL (loopback synthetic HTTP only)\n";
} finally {
    putenv($oldHttp === false ? 'SIF_INTERNAL_API_ALLOW_HTTP' : 'SIF_INTERNAL_API_ALLOW_HTTP=' . $oldHttp);
    proc_terminate($process); proc_close($process);
    foreach (glob($temporary . '/*') ?: [] as $file) unlink($file);
    rmdir($temporary);
}
