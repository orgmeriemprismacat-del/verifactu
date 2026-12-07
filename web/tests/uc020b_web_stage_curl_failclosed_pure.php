<?php

declare(strict_types=1);

// Run through run-uc020b-web-stage-offline.php. Static PHP builds retain cURL
// even with -n: runners disable these native functions in this child only.
if (PHP_SAPI !== 'cli') exit(70);
foreach (['curl_init','curl_setopt_array','curl_exec','curl_getinfo','curl_close'] as $native) {
    if (function_exists($native)) {
        fwrite(STDERR, "Requires CLI with native cURL functions disabled. Use the offline runner.\n");
        exit(70);
    }
}
foreach ([
    'CURLOPT_POST', 'CURLOPT_POSTFIELDS', 'CURLOPT_HTTPHEADER',
    'CURLOPT_FOLLOWLOCATION', 'CURLOPT_CONNECTTIMEOUT', 'CURLOPT_TIMEOUT',
    'CURLOPT_SSL_VERIFYPEER', 'CURLOPT_SSL_VERIFYHOST', 'CURLOPT_PROTOCOLS',
    'CURLOPT_WRITEFUNCTION', 'CURLPROTO_HTTPS', 'CURLINFO_RESPONSE_CODE',
] as $key => $name) {
    if (!defined($name)) define($name, $key + 101);
}
$GLOBALS['UC020B_CURL_FAKE'] = [
    'configured' => false, 'executed' => 0, 'closed' => 0,
    'options' => [], 'http_status' => 200, 'result' => [],
];
if (!function_exists('curl_init')) {
function curl_init(string $url): object { return (object)['url' => $url]; }
function curl_setopt_array(object $curl, array $options): bool {
    $GLOBALS['UC020B_CURL_FAKE']['options'] = $options;
    return $GLOBALS['UC020B_CURL_FAKE']['configured'];
}
function curl_exec(object $curl): bool {
    ++$GLOBALS['UC020B_CURL_FAKE']['executed'];
    if ($GLOBALS['UC020B_CURL_FAKE']['http_status'] === 0) return false;
    $body = json_encode([
        'ok' => true,
        'result' => $GLOBALS['UC020B_CURL_FAKE']['result'],
    ], JSON_THROW_ON_ERROR);
    ($GLOBALS['UC020B_CURL_FAKE']['options'][CURLOPT_WRITEFUNCTION])($curl, $body);
    return true;
}
function curl_getinfo(object $curl, int $option): int {
    return $GLOBALS['UC020B_CURL_FAKE']['http_status'];
}
function curl_close(object $curl): void { ++$GLOBALS['UC020B_CURL_FAKE']['closed']; }
}
require __DIR__ . '/../app/inc/UC020bWebStageClient.php';

putenv('SIF_ENV=development');
putenv('WEB_DB_NAME=web_dev');
putenv('WEB_UC020B_SIF_STAGE_DEV_ENABLED=1');
$client = new UC020bWebStageClient(
    'https://pay-dev.prisma.cat/api/discount-sensitive/stage-pending.php',
    'test-key', str_repeat('s', 32), 'web-service', ['WEB_PENDING_OPERATOR']
);
$hash = str_repeat('a', 64);
$passes = 0;
$fails = 0;
function check(bool $ok, string $message): void {
    global $passes, $fails;
    if ($ok) { ++$passes; echo "PASS {$message}\n"; }
    else { ++$fails; fwrite(STDERR, "FAIL {$message}\n"); }
}
function rejected(int $code, callable $fn, string $message): void {
    try { $fn(); check(false, $message); }
    catch (RuntimeException $e) { check($e->getCode() === $code, $message); }
}
$mock =& $GLOBALS['UC020B_CURL_FAKE'];
rejected(503, fn() => $client->stage(712, $hash), 'curl option failure returns 503');
check($mock['executed'] === 0, 'configuration failure never executes curl');
check($mock['closed'] === 1, 'failed setup closes curl handle');
check($mock['options'][CURLOPT_SSL_VERIFYPEER] === true, 'TLS peer verification configured');
check($mock['options'][CURLOPT_SSL_VERIFYHOST] === 2, 'TLS host verification configured');
check($mock['options'][CURLOPT_FOLLOWLOCATION] === false, 'redirects disabled');
check($mock['options'][CURLOPT_PROTOCOLS] === CURLPROTO_HTTPS, 'HTTPS is the only protocol');
check($mock['options'][CURLOPT_TIMEOUT] === 20, 'request timeout bounded');
$mock['configured'] = true;
$mock['http_status'] = 0;
rejected(503, fn() => $client->stage(712, $hash), 'transport uncertainty returns 503');
check($mock['executed'] === 1, 'configured transport calls curl once');
$mock['http_status'] = 200;
$mock['result'] = [
    'uuid_operation' => '11111111-1111-4111-8111-111111111111',
    'subject_party_key' => 'INSCRIPCIO:712', 'id_insc' => 712,
    'status' => 'PENDING_VALIDATION', 'idempotency_reused' => false,
    'sif_case_created' => false, 'payment_enabled' => false,
    'fiscal_authorized' => false,
];
$success = $client->stage(712, $hash);
check($success['status'] === 'SIF_OPERATION_STAGED', 'canonical SIF status accepted');
check($success['payment_enabled'] === false, 'stage success does not authorize payment');
$mock['result']['status'] = 'REJECTED';
rejected(409, fn() => $client->stage(712, $hash), 'rejected SIF stage is not successful');
$mock['result']['status'] = 'PENDING_VALIDATION';
$mock['result']['fiscal_authorized'] = true;
rejected(409, fn() => $client->stage(712, $hash), 'SIF fiscal grant is rejected');
check($mock['closed'] === 5, 'all five requests close transport');
printf("UC020b cURL failclosed mock: %d PASS / %d FAIL\n", $passes, $fails);
exit($fails === 0 ? 0 : 1);
