<?php
declare(strict_types=1);

/** Real loopback HTTP and HMAC with synthetic identity; never contacts SIF/AEAT. */
require dirname(__DIR__) . '/Uc030RejectedHeadClient.php';
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$passed; echo '[PASS] ' . $label . PHP_EOL;
};
$reject = static function (callable $call, int $code, string $label) use ($check): void {
    try { $call(); } catch (Throwable $error) { $check($error->getCode() === $code, $label); return; }
    throw new RuntimeException('FAIL accepted ' . $label);
};
$path = '/api/aeat/rejected-head-review.php';
putenv('SIF_INTERNAL_API_KEY_ID=uc030-test'); putenv('SIF_INTERNAL_API_SECRET=' . str_repeat('synthetic-secret-', 3));
putenv('SIF_ENV=development'); putenv('SIF_INTERNAL_API_ALLOW_HTTP');
putenv('SIF_UC030_HEAD_REVIEW_API_URL=https://pay-dev.prisma.cat' . $path);
$check(new Uc030RejectedHeadClient() instanceof Uc030RejectedHeadClient, 'fixed DEV HTTPS endpoint accepted without network');
foreach (['http://pay-dev.prisma.cat', 'https://pay.prisma.cat', 'https://pay-dev.prisma.cat:444',
    'https://user@pay-dev.prisma.cat', 'https://pay-dev.prisma.cat.evil.invalid'] as $base) {
    putenv('SIF_UC030_HEAD_REVIEW_API_URL=' . $base . $path);
    $reject(fn () => new Uc030RejectedHeadClient(), 503, 'endpoint environment/authority rejected ' . $base);
}
foreach ([$path . '?x=1', $path . '#frag', '/api/aeat/operations.php'] as $candidatePath) {
    putenv('SIF_UC030_HEAD_REVIEW_API_URL=https://pay-dev.prisma.cat' . $candidatePath);
    $reject(fn () => new Uc030RejectedHeadClient(), 503, 'noncanonical path/query rejected');
}
putenv('SIF_UC030_HEAD_REVIEW_API_URL');
putenv('SIF_INTERNAL_QUERY_API_URL=https://pay-dev.prisma.cat/api/factures/query.php');
$check(new Uc030RejectedHeadClient() instanceof Uc030RejectedHeadClient, 'optional endpoint derived only from canonical query base');
putenv('SIF_INTERNAL_QUERY_API_URL=https://pay-dev.prisma.cat/api/aeat/operations.php');
$reject(fn () => new Uc030RejectedHeadClient(), 503, 'unrelated base cannot derive review endpoint');
putenv('SIF_ENV=test'); putenv('SIF_UC030_HEAD_REVIEW_API_URL=http://127.0.0.1:9999' . $path);
$reject(fn () => new Uc030RejectedHeadClient(), 503, 'loopback HTTP requires explicit test opt-in');
putenv('SIF_INTERNAL_API_ALLOW_HTTP=1');
putenv('SIF_UC030_HEAD_REVIEW_API_URL=http://example.invalid' . $path);
$reject(fn () => new Uc030RejectedHeadClient(), 503, 'test HTTP cannot leave loopback');

$temp = sys_get_temp_dir() . '/uc030-client-' . bin2hex(random_bytes(6));
if (!mkdir($temp, 0700)) throw new RuntimeException('Could not create synthetic server directory');
$router = <<<'PHP'
<?php
$raw = file_get_contents('php://input');
$request = json_decode($raw, true);
$id = $request['head_queue_id'] ?? 0;
if ($id === 901) { header('Location: /redirect-target'); http_response_code(302); echo '{}'; return; }
if ($_SERVER['REQUEST_URI'] === '/redirect-target') { file_put_contents(__DIR__ . '/redirected', 'yes'); echo '{}'; return; }
if ($id === 902) { echo 'not-json'; return; }
if ($id === 903) { echo str_repeat('x', 1048577); return; }
if ($id === 904) { http_response_code(409); echo '{"ok":false,"error":"synthetic conflict"}'; return; }
$canonical = implode("\n", ['POST', '/api/aeat/rejected-head-review.php', $_SERVER['HTTP_X_SIF_TIMESTAMP'] ?? '',
    $_SERVER['HTTP_X_SIF_REQUEST_ID'] ?? '', $_SERVER['HTTP_X_SIF_ACTOR_ID'] ?? '',
    $_SERVER['HTTP_X_SIF_ACTOR_ROLES'] ?? '', hash('sha256', $raw)]);
header('Content-Type: application/json');
echo json_encode(['ok' => true, 'path' => $_SERVER['REQUEST_URI'], 'actor' => $_SERVER['HTTP_X_SIF_ACTOR_ID'] ?? '',
    'roles' => $_SERVER['HTTP_X_SIF_ACTOR_ROLES'] ?? '', 'request_id' => $_SERVER['HTTP_X_SIF_REQUEST_ID'] ?? '',
    'signature_valid' => hash_equals(hash_hmac('sha256', $canonical, getenv('SIF_INTERNAL_API_SECRET')),
        $_SERVER['HTTP_X_SIF_SIGNATURE'] ?? ''), 'request' => $request]);
PHP;
file_put_contents($temp . '/router.php', $router);
$socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($socket === false) throw new RuntimeException('Loopback socket unavailable');
$address = stream_socket_get_name($socket, false); fclose($socket);
$process = proc_open([PHP_BINARY, '-S', $address, $temp . '/router.php'],
    [0 => ['pipe', 'r'], 1 => ['file', $temp . '/server.log', 'a'], 2 => ['file', $temp . '/server.log', 'a']], $pipes, $temp);
if (!is_resource($process)) throw new RuntimeException('Synthetic HTTP server unavailable');
fclose($pipes[0]);
try {
    $ready = false;
    for ($try = 0; $try < 100; ++$try) {
        $probe = @stream_socket_client('tcp://' . $address, $errno, $error, 0.1);
        if ($probe !== false) { fclose($probe); $ready = true; break; }
        usleep(20000);
    }
    if (!$ready) throw new RuntimeException('Synthetic loopback HTTP did not start');
    putenv('SIF_UC030_HEAD_REVIEW_API_URL=http://' . $address . $path);
    $client = new Uc030RejectedHeadClient();
    $discovered = $client->request('session-actor', ['REVIEWER'], ['action' => 'discover']);
    $check($discovered['path'] === $path && $discovered['request'] === ['action' => 'discover']
        && $discovered['signature_valid'] === true, 'discovery uses the same signed route with no browser identifiers');
    $input = ['action' => 'status', 'head_queue_id' => 10];
    $response = $client->request('session-actor', [' reviewer ', 'SECOND', 'reviewer'], $input);
    $check($response['_http_status'] === 200 && $response['path'] === $path && $response['request'] === $input,
        'HTTP sends exact fixed path and JSON payload');
    $check($response['actor'] === 'session-actor' && $response['roles'] === 'REVIEWER,SECOND' && $response['signature_valid'] === true,
        'HMAC binds session actor, normalized roles, path, nonce and exact body');
    $again = $client->request('session-actor', ['REVIEWER'], $input);
    $check(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $response['request_id']) === 1
        && $again['request_id'] !== $response['request_id'], 'transport replay gets a fresh signed nonce');
    $reject(fn () => $client->request("actor\r\nX-Injected: 1", ['REVIEWER'], $input), 401, 'actor header injection rejected before HTTP');
    $reject(fn () => $client->request('actor', ['REVIEWER,ADMIN'], $input), 401, 'role header injection rejected before HTTP');
    $reject(fn () => $client->request('actor', [], $input), 401, 'empty session roles denied');
    $reject(fn () => $client->request('actor', ['REVIEWER'], ['action' => 'send_aeat']), 422, 'client cannot issue a fiscal send command');
    $reject(fn () => $client->request('actor', ['REVIEWER'], ['action' => 'status', 'head_queue_id' => 901]), 502, 'redirect rejected');
    $check(!is_file($temp . '/redirected'), 'redirect target never followed');
    $reject(fn () => $client->request('actor', ['REVIEWER'], ['action' => 'status', 'head_queue_id' => 902]), 502, 'invalid remote JSON rejected');
    $reject(fn () => $client->request('actor', ['REVIEWER'], ['action' => 'status', 'head_queue_id' => 903]), 502, 'remote response bounded to one MiB');
    $conflict = $client->request('actor', ['REVIEWER'], ['action' => 'status', 'head_queue_id' => 904]);
    $check($conflict['_http_status'] === 409 && $conflict['ok'] === false, 'canonical conflict retained for redacted adapter response');
} finally {
    proc_terminate($process); proc_close($process);
    foreach (glob($temp . '/*') ?: [] as $file) unlink($file);
    rmdir($temp);
}
echo "UC030 client: {$passed} PASS / 0 FAIL (synthetic loopback HTTP/HMAC; no SIF or AEAT)\n";
