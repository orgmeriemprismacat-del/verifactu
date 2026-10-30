<?php

declare(strict_types=1);

// Run with "php -n" to mock global cURL safely. No DB, HTTP, Redsys or mail.
if (PHP_SAPI !== 'cli' || extension_loaded('curl')) {
    fwrite(STDERR, "Use php -n web/tests/uc016_group_intent_curl_no_network.php\n");
    exit(2);
}
foreach ([
    'CURLOPT_POST', 'CURLOPT_POSTFIELDS', 'CURLOPT_RETURNTRANSFER',
    'CURLOPT_CONNECTTIMEOUT', 'CURLOPT_TIMEOUT', 'CURLOPT_SSL_VERIFYPEER',
    'CURLOPT_SSL_VERIFYHOST', 'CURLOPT_FOLLOWLOCATION', 'CURLOPT_HTTPHEADER',
    'CURLINFO_RESPONSE_CODE',
] as $index => $constant) {
    define($constant, 101 + $index);
}

$GLOBALS['uc016_curl'] = [];
function uc016ResetCurl(array $changes = []): void
{
    $GLOBALS['uc016_curl'] = array_replace([
        'init_fail' => false, 'options_ok' => true, 'status' => 200,
        'raw' => json_encode([
            'ok' => true,
            'intent' => [
                'ds_order' => '123456789012', 'amount' => '10.00',
                'expected_amount' => '10.00', 'total_amount' => '20.00', 'paid_before' => '0.00',
                'pending_before' => '20.00',
                'billing' => ['name' => 'Fiscal sintètic', 'nif' => 'TEST-NIF'],
            ],
        ], JSON_THROW_ON_ERROR),
        'error' => '', 'init_calls' => 0, 'exec_calls' => 0,
        'close_calls' => 0, 'options' => [], 'url' => '',
    ], $changes);
}
function curl_init(string $url): stdClass|false
{
    ++$GLOBALS['uc016_curl']['init_calls'];
    $GLOBALS['uc016_curl']['url'] = $url;
    return $GLOBALS['uc016_curl']['init_fail'] ? false : new stdClass();
}
function curl_setopt_array(stdClass $handle, array $options): bool
{
    $GLOBALS['uc016_curl']['options'] = $options;
    return $GLOBALS['uc016_curl']['options_ok'];
}
function curl_exec(stdClass $handle): string|false
{
    ++$GLOBALS['uc016_curl']['exec_calls'];
    return $GLOBALS['uc016_curl']['raw'];
}
function curl_getinfo(stdClass $handle, int $option): int
{
    return $GLOBALS['uc016_curl']['status'];
}
function curl_error(stdClass $handle): string
{
    return $GLOBALS['uc016_curl']['error'];
}
function curl_close(stdClass $handle): void
{
    ++$GLOBALS['uc016_curl']['close_calls'];
}

putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');
putenv('SIF_INTERNAL_API_KEY_ID=synthetic-key');
putenv('SIF_INTERNAL_API_SECRET=' . str_repeat('x', 32));
putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-dev.prisma.cat');
putenv('SIF_INTERNAL_API_ALLOW_HTTP=0');
require_once dirname(__DIR__) . '/app/inc/SifRedsysGroupIntentClient.php';

$passed = 0;
$failures = [];
$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
};
$test = static function (string $name, callable $fn) use (&$passed, &$failures): void {
    try { $fn(); ++$passed; }
    catch (Throwable $e) { $failures[] = $name . ': ' . $e->getMessage(); }
};
$client = new SifRedsysGroupIntentClient();
$billing = ['billing' => ['name' => 'Fiscal sintètic'], 'payer' => ['kind' => 'PERSON']];

$test('setopt-failure-closes-before-transport', static function () use ($client, $billing, $check): void {
    uc016ResetCurl(['options_ok' => false]);
    try { $client->create(77, '10.00', '1', $billing); }
    catch (RuntimeException $e) {
        $check($e->getMessage() === 'Could not configure SIF group intent request', 'Unexpected error for options failure');
        $check($GLOBALS['uc016_curl']['exec_calls'] === 0, 'Transport ran with incomplete cURL configuration');
        $check($GLOBALS['uc016_curl']['close_calls'] === 1, 'Handle was not closed');
        return;
    }
    throw new RuntimeException('cURL options failure did not stop the request');
});
$test('init-failure-no-transport', static function () use ($client, $billing, $check): void {
    uc016ResetCurl(['init_fail' => true]);
    try { $client->create(77, '10.00', '1', $billing); }
    catch (RuntimeException $e) {
        $check(str_contains($e->getMessage(), 'initialize'), 'Unexpected initialization error');
        $check($GLOBALS['uc016_curl']['exec_calls'] === 0, 'Transport ran after init failure');
        $check($GLOBALS['uc016_curl']['close_calls'] === 0, 'Closed nonexistent cURL handle');
        return;
    }
    throw new RuntimeException('Initialization failure accepted');
});
$test('valid-intent-hmac-and-tls-contract', static function () use ($client, $billing, $check): void {
    uc016ResetCurl();
    $intent = $client->create(77, '10.00', '1', $billing);
    $mock = $GLOBALS['uc016_curl'];
    $check(($intent['ds_order'] ?? '') === '123456789012', 'Intent not returned');
    $check($mock['url'] === 'https://pay-dev.prisma.cat/api/redsys/group-intent.php', 'Wrong SIF endpoint');
    $check($mock['exec_calls'] === 1 && $mock['close_calls'] === 1, 'Expected one request and close');
    $opts = $mock['options'];
    $check($opts[CURLOPT_SSL_VERIFYPEER] === true && $opts[CURLOPT_SSL_VERIFYHOST] === 2, 'TLS settings weakened');
    $check($opts[CURLOPT_FOLLOWLOCATION] === false, 'Redirect following was enabled');
    $body = $opts[CURLOPT_POSTFIELDS];
    $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    $check($decoded === ['idpag' => 77, 'requested_amount' => '10.00', 'terminal' => '1', 'billing_confirmation' => $billing], 'Unexpected signed request');
    $headers = [];
    foreach ($opts[CURLOPT_HTTPHEADER] as $line) {
        [$key, $value] = explode(': ', $line, 2);
        $headers[$key] = $value;
    }
    $canonical = implode("\n", [
        'POST', '/api/redsys/group-intent.php', $headers['X-SIF-Timestamp'],
        $headers['X-SIF-Request-Id'], 'pay-prisma-cat', 'PAYMENT_CHANNEL', hash('sha256', $body),
    ]);
    $check(hash_equals(hash_hmac('sha256', $canonical, str_repeat('x', 32)), $headers['X-SIF-Signature']), 'HMAC transport contract changed');
});
$test('backend-reject-closes', static function () use ($client, $billing, $check): void {
    uc016ResetCurl(['status' => 409, 'raw' => '{"ok":false,"error":"conflict"}']);
    try { $client->create(77, '10.00', '1', $billing); }
    catch (RuntimeException $e) {
        $check(str_contains($e->getMessage(), 'rejected'), 'Backend rejection was not surfaced');
        $check($GLOBALS['uc016_curl']['close_calls'] === 1, 'Handle leaked on backend reject');
        return;
    }
    throw new RuntimeException('Backend rejection was accepted');
});
$test('unexpected-host-no-request', static function () use ($client, $billing, $check): void {
    uc016ResetCurl();
    putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-pre.prisma.cat');
    try { $client->create(77, '10.00', '1', $billing); }
    catch (RuntimeException $e) {
        putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-dev.prisma.cat');
        $check(str_contains($e->getMessage(), 'host mismatch'), 'Host guard was bypassed');
        $check($GLOBALS['uc016_curl']['init_calls'] === 0, 'Unauthorized host reached cURL');
        return;
    }
    putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-dev.prisma.cat');
    throw new RuntimeException('Host mismatch accepted');
});

// Full PAY contract: the display, fraction flag and merchant amount must be
// derived from one cent-exact, internally coherent immutable SIF response.
$goodReceipt = static function (array $overrides = []): string {
    uc016ResetCurl();
    $response = json_decode($GLOBALS['uc016_curl']['raw'], true, 512, JSON_THROW_ON_ERROR);
    $response['intent'] = array_replace($response['intent'], $overrides);
    return json_encode($response, JSON_THROW_ON_ERROR);
};
$test('valid-partial-balance-coherent', static function () use ($client, $billing, $check, $goodReceipt): void {
    uc016ResetCurl(['raw' => $goodReceipt(['paid_before' => '5.00', 'pending_before' => '15.00'])]);
    $intent = $client->create(77, '10.00', '1', $billing);
    $check($intent['paid_before'] === '5.00' && $intent['pending_before'] === '15.00', 'Valid partial receipt changed');
});
$invalidReplies = [
    'wrong-charge' => ['amount' => '9.99'],
    'wrong-expected' => ['expected_amount' => '9.99'],
    'float-charge' => ['amount' => 10.0],
    'extra-zero-cent' => ['total_amount' => '20.000'],
    'scientific-paid' => ['paid_before' => '1e1'],
    'comma-pending' => ['pending_before' => '20,00'],
    'float-paid' => ['paid_before' => 0.0],
    'boolean-pending' => ['pending_before' => true],
    'negative-paid' => ['paid_before' => '-1.00'],
    'balance-not-conserved' => ['paid_before' => '1.00'],
    'pending-less-than-requested' => ['paid_before' => '10.01', 'pending_before' => '9.99'],
    'fully-covered' => ['paid_before' => '20.00', 'pending_before' => '0.00'],
    'total-zero' => ['total_amount' => '0.00'],
    'over-limit' => ['total_amount' => '10000000000.00'],
];
foreach ($invalidReplies as $label => $overrides) {
    $test('reject-response-' . $label, static function () use ($client, $billing, $check, $goodReceipt, $overrides): void {
        uc016ResetCurl(['raw' => $goodReceipt($overrides)]);
        try {
            $client->create(77, '10.00', '1', $billing);
        } catch (RuntimeException $error) {
            $check(str_contains($error->getMessage(), 'SIF group intent'), 'Unexpected response guard error: ' . $error->getMessage());
            $check($GLOBALS['uc016_curl']['exec_calls'] === 1, 'Response was rejected before transport');
            $check($GLOBALS['uc016_curl']['close_calls'] === 1, 'Handle leaked while rejecting invalid response');
            return;
        }
        throw new RuntimeException('Inconsistent SIF monetary response was accepted');
    });
}

$failed = count($failures);
echo json_encode([
    'scope' => 'UC016_GROUP_INTENT_CURL_PURE', 'php' => PHP_VERSION,
    'passed' => $passed, 'failed' => $failed, 'failures' => $failures,
    'http' => 'NOT_EXECUTED', 'redsys' => 'NOT_EXECUTED',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
exit($failed === 0 ? 0 : 1);
