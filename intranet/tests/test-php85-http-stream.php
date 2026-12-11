<?php
// CLI only, run with -d disable_functions=curl_init and a local fixture server.
if (PHP_SAPI !== 'cli' || function_exists('curl_init') || !isset($argv[1])
    || !preg_match('~^http://127\.0\.0\.1:\d+$~', $argv[1])) {
    exit(2);
}
require_once dirname(__DIR__) . '/app/SifInternalApiClient.php';
$reflection = new ReflectionClass(SifInternalApiClient::class);
$client = $reflection->newInstanceWithoutConstructor();
$reflection->getProperty('timeout')->setValue($client, 2);
$send = $reflection->getMethod('send');
function check(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    echo 'PASS ' . $label . PHP_EOL;
}
foreach ([200, 422, 302, 503] as $status) {
    $result = $send->invoke($client, $argv[1] . '/' . $status,
        ['Content-Type: application/json'], '{"test":true}');
    check($result === [$status, '{"test":true}'], 'HTTP ' . $status . ' body and status');
}
check(http_get_last_response_headers() !== null, 'prior headers exist');
try {
    @$send->invoke($client, $argv[1] . '/disconnect', ['Content-Type: application/json'], '{}');
    throw new LogicException('expected error');
} catch (RuntimeException $e) {
    check($e->getMessage() === 'Could not reach SIF internal API', 'connection failure contract');
}
check(http_get_last_response_headers() === null, 'no stale headers after failed request');
