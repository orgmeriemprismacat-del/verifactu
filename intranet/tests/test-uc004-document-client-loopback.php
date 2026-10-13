<?php

declare(strict_types=1);

/**
 * UC-004: loopback transport smoke test (no MySQL, no external HTTP).
 *
 * Exercises SifUc004DocumentClient on 127.0.0.1 through a real HTTP server:
 * signed status + PDF, invalid signature, and redirect suppression.
 * Run: php intranet/tests/test-uc004-document-client-loopback.php
 */
require dirname(__DIR__) . '/SifUc004DocumentClient.php';
require dirname(__DIR__) . '/SifUc004DocumentResponseGuard.php';

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "CLI only\n");
    exit(2);
}
if (!function_exists('proc_open') || !function_exists('stream_socket_server')) {
    fwrite(STDERR, "[INFRA] proc_open and stream sockets are required\n");
    exit(2);
}

$uuid = '11111111-1111-4111-8111-111111111111';
$secret = str_repeat('k', 64); // Test-only, never a deployment credential.
$keyId = 'uc004-loopback-test';
$path = '/api/factures/before-payment-document.php';
$tmp = sys_get_temp_dir() . '/uc004-http-' . bin2hex(random_bytes(6));
if (!mkdir($tmp, 0700) && !is_dir($tmp)) {
    throw new RuntimeException('Cannot create loopback test directory');
}
$router = $tmp . '/router.php';
$hitMarker = $tmp . '/redirect-hit';
$php = <<<'ROUTER'
<?php
$uri = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if ($uri === '/redirect-target') {
    file_put_contents(getenv('UC004_TEST_REDIRECT_MARKER'), 'UNSAFE');
    echo 'Redirect followed';
    return true;
}
if ($uri === '/redirect') {
    header('Location: /redirect-target', true, 302);
    echo 'REDIRECT';
    return true;
}
$body = file_get_contents('php://input') ?: '';
$roles = array_unique(array_filter(array_map(
    static fn (string $role): string => strtoupper(trim($role)),
    explode(',', (string) ($_SERVER['HTTP_X_SIF_ACTOR_ROLES'] ?? ''))
)));
$canonical = implode("\n", [
    'POST',
    '/api/factures/before-payment-document.php',
    (string) ($_SERVER['HTTP_X_SIF_TIMESTAMP'] ?? ''),
    strtolower((string) ($_SERVER['HTTP_X_SIF_REQUEST_ID'] ?? '')),
    (string) ($_SERVER['HTTP_X_SIF_ACTOR_ID'] ?? ''),
    implode(',', $roles),
    hash('sha256', $body),
]);
$signature = hash_hmac('sha256', $canonical, (string) getenv('UC004_TEST_SECRET'));
$valid = (string) ($_SERVER['HTTP_X_SIF_KEY_ID'] ?? '') === getenv('UC004_TEST_KEY_ID')
    && hash_equals($signature, (string) ($_SERVER['HTTP_X_SIF_SIGNATURE'] ?? ''))
    && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
        (string) ($_SERVER['HTTP_X_SIF_REQUEST_ID'] ?? '')) === 1
    && abs(time() - (int) ($_SERVER['HTTP_X_SIF_TIMESTAMP'] ?? 0)) < 60;
if (!$valid) {
    header('Content-Type: application/json', true, 401);
    echo '{"ok":false,"error":"Invalid test signature"}';
    return true;
}
$request = json_decode($body, true);
$invoiceUuid = (string) ($request['uuid_factura'] ?? '');
if (($request['action'] ?? '') === 'status') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => true, 'uuid_factura' => $invoiceUuid,
        'document_status' => 'READY', 'download_available' => true, 'document_id' => 9,
    ], JSON_UNESCAPED_SLASHES);
} elseif (($request['action'] ?? '') === 'download') {
    header('Content-Type: application/pdf');
    header('X-SIF-Invoice-UUID: ' . $invoiceUuid);
    header('X-SIF-Document-Type: PDF');
    echo "%PDF-1.7\n% uc004 loopback only\n";
} else {
    header('Content-Type: application/json', true, 422);
    echo '{"ok":false,"error":"Unknown test action"}';
}
return true;
ROUTER;
file_put_contents($router, $php);

$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
if ($socket === false) {
    throw new RuntimeException('Cannot allocate loopback port: ' . $errstr);
}
$socketName = stream_socket_get_name($socket, false);
$port = (int) substr((string) $socketName, strrpos((string) $socketName, ':') + 1);
fclose($socket);
if ($port <= 0) {
    throw new RuntimeException('Invalid loopback port');
}
$address = 'http://127.0.0.1:' . $port;
$env = array_merge($_ENV, [
    'UC004_TEST_SECRET' => $secret,
    'UC004_TEST_KEY_ID' => $keyId,
    'UC004_TEST_REDIRECT_MARKER' => $hitMarker,
]);
$spec = [
    0 => ['pipe', 'r'],
    1 => ['file', $tmp . '/server.stdout', 'a'],
    2 => ['file', $tmp . '/server.stderr', 'a'],
];
$process = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, $router],
    $spec, $pipes, $tmp, $env
);
if (!is_resource($process)) {
    throw new RuntimeException('Could not start PHP loopback server');
}
fclose($pipes[0]);
$originalHttpFlag = getenv('SIF_INTERNAL_API_ALLOW_HTTP');
$originalEnv = getenv('SIF_ENV');
putenv('SIF_ENV=test');
putenv('SIF_INTERNAL_API_ALLOW_HTTP=1');

try {
    $alive = false;
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $clientSocket = @stream_socket_client(
            'tcp://127.0.0.1:' . $port, $errorNumber, $errorText, 0.15
        );
        if (is_resource($clientSocket)) {
            fclose($clientSocket);
            $alive = true;
            break;
        }
        usleep(100000);
    }
    if (!$alive) {
        throw new RuntimeException('Loopback server did not start');
    }

    $client = new SifUc004DocumentClient(
        $address . $path, $path, $keyId, $secret, 3
    );
    $response = $client->beforePaymentStatus('STAFF1', ['ADMIN'], $uuid);
    if ($response['status'] !== 200) {
        throw new RuntimeException('Signed status HTTP result was not 200');
    }
    $decoded = json_decode((string) $response['bytes'], true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Signed status did not return JSON');
    }
    SifUc004DocumentResponseGuard::assertStatusPayload(
        $decoded, $response['headers'], $uuid
    );
    echo "[PASS] real loopback HTTP signed status + UUID + JSON\n";

    $result = $client->downloadBeforePayment('STAFF1', ['ADMIN'], $uuid, 9);
    if ($result['status'] !== 200) {
        throw new RuntimeException('Signed PDF HTTP result was not 200');
    }
    SifUc004DocumentResponseGuard::assertPdf(
        $result['headers'], $result['bytes'], $uuid
    );
    echo "[PASS] real loopback HTTP signed private PDF representation\n";

    $bad = new SifUc004DocumentClient($address . $path, $path, $keyId, str_repeat('w', 64), 3);
    $invalid = $bad->beforePaymentStatus('STAFF1', ['ADMIN'], $uuid);
    if ($invalid['status'] !== 401) {
        throw new RuntimeException('Incorrect test signature was not rejected');
    }
    echo "[PASS] real loopback HTTP rejects incorrect HMAC signature\n";

    try {
        new SifUc004DocumentClient($address . '/redirect', '/redirect', $keyId, $secret, 3);
        throw new LogicException('Unexpected redirect route acceptance');
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 503) throw $error;
    }
    echo "[PASS] redirect route rejected before signed HTTP request\n";

    echo "3 UC-004 loopback HTTP checks and 1 target guard passed; NO MySQL or production endpoints\n";
} finally {
    putenv($originalEnv === false ? 'SIF_ENV' : 'SIF_ENV=' . $originalEnv);
    if ($originalHttpFlag === false) {
        putenv('SIF_INTERNAL_API_ALLOW_HTTP');
    } else {
        putenv('SIF_INTERNAL_API_ALLOW_HTTP=' . $originalHttpFlag);
    }
    proc_terminate($process);
    proc_close($process);
    foreach (glob($tmp . '/*') ?: [] as $file) {
        @unlink($file);
    }
    @rmdir($tmp);
}
