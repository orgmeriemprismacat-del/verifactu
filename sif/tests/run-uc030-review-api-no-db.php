<?php
declare(strict_types=1);

/** Fixed-route HMAC, nonce and inactive endpoint boundaries; SQLite memory only. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
if (count($argv) !== 1) { fwrite(STDERR, "Usage: php sif/tests/run-uc030-review-api-no-db.php\n"); exit(2); }
require __DIR__ . '/bootstrap.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\{AeatRejectedHeadReviewService, InternalApiAuthenticator};

if (!in_array('sqlite', PDO::getAvailableDrivers(), true) || !is_callable('proc_open')) {
    fwrite(STDERR, "NO EXECUTAT: SQLite memory and isolated PHP processes are required.\n");
    exit(2);
}
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new RuntimeException('[FAIL] ' . $label);
    ++$passed; echo '[PASS] ' . $label . PHP_EOL;
};
$denied = static function (callable $fn, int $code, string $label) use ($check): void {
    try { $fn(); } catch (SifException $error) { $check($error->getCode() === $code, $label); return; }
    $check(false, $label);
};
$preview = ['action' => 'preview', 'head_queue_id' => 2, 'successor_queue_id' => 3,
    'attempt_uuid' => '10000000-0000-4000-8000-000000000030'];
$confirm = array_replace($preview, ['action' => 'confirm', 'confirmed' => true,
    'command_id' => '20000000-0000-4000-8000-000000000030', 'expected_fingerprint' => str_repeat('a', 64),
    'reason' => 'Synthetic human review with no real invoice.']);
$check(AeatRejectedHeadReviewService::normalize($preview) === $preview, 'preview contract preserves only caller identities');
$check(AeatRejectedHeadReviewService::normalize($confirm) === $confirm, 'explicit confirmation contract preserves stable command');
$check(AeatRejectedHeadReviewService::normalize(['action' => 'status', 'head_queue_id' => 2]) ===
    ['action' => 'status', 'head_queue_id' => 2], 'status can recover by head after losing browser command state');
foreach ([['actor_id' => 'forged'], ['roles' => ['ADMIN']], ['aeat' => []], ['payload' => []],
    ['url' => 'https://example.invalid/'], ['release_id' => 'forged-release']] as $injection) {
    $key = array_key_first($injection);
    $denied(static fn () => AeatRejectedHeadReviewService::normalize($confirm + $injection), 422,
        'request cannot supply authority, target or fiscal evidence: ' . $key);
}
foreach ([['head_queue_id' => 1.0], ['head_queue_id' => '2'], ['successor_queue_id' => 0],
    ['attempt_uuid' => []], ['command_id' => 'not-a-uuid'], ['confirmed' => 'true'], ['reason' => 'short'],
    ['expected_fingerprint' => str_repeat('z', 64)]] as $invalid) {
    $key = array_key_first($invalid);
    $denied(static fn () => AeatRejectedHeadReviewService::normalize(array_replace($confirm, $invalid)), 422,
        'typed review boundary rejects invalid ' . $key);
}

$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->exec('CREATE TABLE internal_api_request (REQUEST_ID TEXT PRIMARY KEY, KEY_ID TEXT, ACTOR_ID TEXT,
    ACTOR_ROLES TEXT, HTTP_METHOD TEXT, REQUEST_PATH TEXT, BODY_HASH TEXT, REQUESTED_AT TEXT)');
$key = 'uc030-synthetic-only';
$secret = str_repeat('SYNTHETIC-NOT-A-SECRET-', 3);
$path = '/api/aeat/rejected-head-review.php';
$body = json_encode($confirm, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
$headers = static function (string $requestId) use ($key, $secret, $path, $body): array {
    $time = (string) time();
    $signature = hash_hmac('sha256', implode("\n", ['POST', $path, $time, $requestId,
        'synthetic-reviewer', 'SYNTHETIC_STAFF', hash('sha256', $body)]), $secret);
    return ['HTTP_X_SIF_KEY_ID' => $key, 'HTTP_X_SIF_TIMESTAMP' => $time,
        'HTTP_X_SIF_REQUEST_ID' => $requestId, 'HTTP_X_SIF_ACTOR_ID' => 'synthetic-reviewer',
        'HTTP_X_SIF_ACTOR_ROLES' => 'SYNTHETIC_STAFF', 'HTTP_X_SIF_SIGNATURE' => $signature];
};
$auth = new InternalApiAuthenticator($db, new InternalApiRequestRepository(), $key, $secret);
$signed = $headers('30000000-0000-4000-8000-000000000030');
$actor = $auth->authenticate($signed, $body, 'POST', $path);
$check($actor['actor_id'] === 'synthetic-reviewer' && $actor['roles'] === ['SYNTHETIC_STAFF'],
    'canonical authenticator binds the new exact path, body and human identity');
$denied(static fn () => $auth->authenticate($signed, $body, 'POST', $path), 409, 'same signed nonce cannot be replayed');
$signed2 = $headers('30000000-0000-4000-8000-000000000031');
$denied(static fn () => $auth->authenticate($signed2, $body, 'POST', '/api/aeat/operations.php'), 401,
    'review signature cannot be reused at the reconciliation endpoint');
$denied(static fn () => $auth->authenticate($signed2, $body . ' ', 'POST', $path), 401, 'signed body changes are rejected');
$denied(static fn () => $auth->authenticate(array_replace($signed2, ['HTTP_X_SIF_ACTOR_ID' => 'other']), $body, 'POST', $path),
    401, 'reviewer identity cannot be replaced after signing');
$denied(static fn () => $auth->authenticate(array_replace($signed2, ['HTTP_X_SIF_ACTOR_ROLES' => 'ADMIN']), $body, 'POST', $path),
    401, 'review roles cannot be escalated after signing');
$denied(static fn () => $auth->authenticate(array_replace($signed2, ['HTTP_X_SIF_TIMESTAMP' => (string) (time() - 1000)]), $body, 'POST', $path),
    401, 'expired signed review requests are rejected');
$check((int) $db->query('SELECT COUNT(*) FROM internal_api_request')->fetchColumn() === 1,
    'invalid signatures do not create durable nonce claims');
$auth->authenticate($signed2, $body, 'POST', $path);
$check((int) $db->query('SELECT COUNT(*) FROM internal_api_request')->fetchColumn() === 2,
    'recovery can use a fresh transport nonce for the same functional command');

$endpoint = dirname(__DIR__) . '/public/api/aeat/rejected-head-review.php';
$probeEndpoint = static function (string $method, ?bool $enabled, string $type, string $runtimeFile) use ($endpoint): array {
    $program = 'putenv(' . var_export('SIF_UC030_HEAD_REVIEW_ENABLED'
            . ($enabled === null ? '' : '=' . ($enabled ? '1' : '0')), true) . ');'
        . 'putenv("SIF_UC030_HEAD_REVIEW_ROLES=SYNTHETIC_STAFF");'
        . 'putenv(' . var_export('SIF_RUNTIME_SECRETS_FILE=' . $runtimeFile, true) . ');'
        . 'putenv("SIF_RUNTIME_SECRETS_LOADED");'
        . '$_SERVER["REQUEST_METHOD"]=' . var_export($method, true) . ';'
        . '$_SERVER["CONTENT_TYPE"]=' . var_export($type, true) . ';'
        . 'ob_start(); require ' . var_export($endpoint, true) . ';'
        . '$data=json_decode(ob_get_clean(),true,32,JSON_THROW_ON_ERROR);'
        . 'echo json_encode(["status"=>http_response_code(),"data"=>$data],JSON_THROW_ON_ERROR);';
    $command = [PHP_BINARY];
    if (is_string($ini = php_ini_loaded_file()) && $ini !== '') array_push($command, '-c', $ini);
    array_push($command, '-r', $program);
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Endpoint probe could not start');
    fclose($pipes[0]); $output = stream_get_contents($pipes[1]); fclose($pipes[1]); $code = proc_close($process);
    $result = json_decode($output, true, 32, JSON_THROW_ON_ERROR);
    if ($code !== 0 || !is_array($result)) throw new RuntimeException('Endpoint probe failed');
    return $result;
};
$runtimeFile = tempnam(sys_get_temp_dir(), 'uc030-synthetic-config-');
if (!is_string($runtimeFile)) throw new RuntimeException('Could not create isolated synthetic configuration');
try {
    // Always select our synthetic file; never read a hosting secret in these probes.
    file_put_contents($runtimeFile, "SIF_ENV=test\n");
    foreach ([['GET', false, '', 405], ['POST', false, 'application/json', 403],
        ['POST', true, 'text/plain', 415], ['POST', true, 'application/json', 422]] as [$method, $enabled, $type, $expected]) {
        $result = $probeEndpoint($method, $enabled, $type, $runtimeFile);
        $check(($result['status'] ?? null) === $expected && ($result['data']['ok'] ?? null) === false,
            'endpoint rejects ' . $method . '/' . ($enabled ? 'ON' : 'OFF') . '/' . $type . ' before opening application DB (' . $expected . ')');
    }
    file_put_contents($runtimeFile, "SIF_ENV=test\nSIF_UC030_HEAD_REVIEW_ENABLED=1\nSIF_UC030_HEAD_REVIEW_ROLES=SYNTHETIC_STAFF\n");
    $result = $probeEndpoint('POST', null, 'text/plain', $runtimeFile);
    $check(($result['status'] ?? null) === 415, 'private INI gate is loaded before evaluation without connecting to DB');
    file_put_contents($runtimeFile, "SIF_ENV=test\nSIF_UC030_HEAD_REVIEW_ENABLED=0\nSIF_UC030_HEAD_REVIEW_ROLES=SYNTHETIC_STAFF\n");
    $result = $probeEndpoint('POST', true, 'application/json', $runtimeFile);
    $check(($result['status'] ?? null) === 403, 'private INI OFF takes canonical precedence over a process ON value');
    file_put_contents($runtimeFile, "SIF_ENV=test\nSIF_UC030_HEAD_REVIEW_ENABLED=1\nSIF_UC030_HEAD_REVIEW_ROLES=INVALID/ROLE\n");
    $result = $probeEndpoint('POST', null, 'application/json', $runtimeFile);
    $check(($result['status'] ?? null) === 503, 'invalid private review configuration fails before DB and nonce access');
} finally {
    unlink($runtimeFile);
}
echo 'UC030 API boundary: ' . $passed . " PASS / 0 FAIL; synthetic nonce journal and isolated entrypoint probes.\n";
echo "NO EXECUTAT: real HTTP routing, real Intranet sessions, MySQL or hosting.\n";
