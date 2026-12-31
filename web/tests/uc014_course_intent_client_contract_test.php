<?php

declare(strict_types=1);

/**
 * Offline contract regression for the real PAY client. No network/DB/flags.
 * Run: php -n web/tests/uc014_course_intent_client_contract_test.php
 * -n is mandatory: fake cURL functions must never replace a live transport.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (extension_loaded('curl')) {
    fwrite(STDERR, "Use PHP CLI with -n (without the cURL extension).\n");
    exit(2);
}
foreach (['CURLOPT_POST', 'CURLOPT_POSTFIELDS', 'CURLOPT_RETURNTRANSFER',
    'CURLOPT_CONNECTTIMEOUT', 'CURLOPT_TIMEOUT', 'CURLOPT_SSL_VERIFYPEER',
    'CURLOPT_SSL_VERIFYHOST', 'CURLOPT_HTTPHEADER', 'CURLINFO_RESPONSE_CODE'] as $i => $name) {
    define($name, $i + 1);
}
if (!function_exists('curl_init')) {
    function curl_init(string $url): object
    {
        $GLOBALS['transport']['calls']++;
        $GLOBALS['transport']['url'] = $url;
        return new stdClass();
    }
    function curl_setopt_array(object $handle, array $options): bool
    {
        $GLOBALS['transport']['options'] = $options;
        return !($GLOBALS['transport']['configuration_fails'] ?? false);
    }
    function curl_exec(object $handle): string|false {
        $GLOBALS['transport']['exec_calls'] = ($GLOBALS['transport']['exec_calls'] ?? 0) + 1;
        return $GLOBALS['transport']['raw'];
    }
    function curl_getinfo(object $handle, int $option): int { return $GLOBALS['transport']['status']; }
    function curl_error(object $handle): string { return $GLOBALS['transport']['error']; }
    function curl_errno(object $handle): int { return $GLOBALS['transport']['errno'] ?? 0; }
    function curl_close(object $handle): void { $GLOBALS['transport']['closed'] = true; }
}

set_error_handler(static function (int $level, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $level, $file, $line);
});
require dirname(__DIR__) . '/app/SifRedsysCourseIntentClient.php';

function ensure(bool $condition, string $message): void
{
    if (!$condition) { throw new LogicException($message); }
}
function responseFor(array $intent): string
{
    return json_encode(['ok' => true, 'intent' => $intent], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
}
function resetCase(): array
{
    putenv('SIF_ENV=test');
    putenv('SIF_INTERNAL_API_BASE_URL=https://pay-test.example.invalid');
    putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-test.example.invalid');
    putenv('SIF_INTERNAL_API_KEY_ID=offline-test-key');
    putenv('SIF_INTERNAL_API_SECRET=synthetic-offline-test-secret-not-a-credential');
    $intent = ['idpag' => 12, 'amount' => '12.34', 'ds_order' => '1234AbCd90',
        'terminal' => '1', 'currency' => 'EUR'];
    $GLOBALS['transport'] = ['calls' => 0, 'raw' => responseFor($intent),
        'status' => 200, 'error' => '', 'closed' => false, 'options' => []];
    return $intent;
}
function createIntent(int $id = 12, string $amount = '12.34', string $terminal = '1'): array
{
    return (new SifRedsysCourseIntentClient())->create($id, $amount, $terminal, ['fixture' => 'billing-held-by-PAY']);
}
function rejected(callable $action, int $expectedCalls): void
{
    $rejected = false;
    try { $action(); } catch (RuntimeException $exception) { $rejected = true; }
    ensure($rejected, 'Invalid contract was accepted');
    ensure($GLOBALS['transport']['calls'] === $expectedCalls, 'Unexpected transport access');
    if ($expectedCalls > 0) { ensure($GLOBALS['transport']['closed'], 'Transport was not closed'); }
}
$tests = [];
$tests['canonical integer identity and signed request'] = static function (): void {
    $intent = resetCase();
    ensure(createIntent() === $intent, 'Canonical response changed');
    $transport = $GLOBALS['transport'];
    ensure($transport['calls'] === 1 && $transport['closed'], 'Expected one closed request');
    ensure($transport['url'] === 'https://pay-test.example.invalid/api/redsys/course-intent.php', 'Wrong destination');
    $options = $transport['options'];
    ensure($options[CURLOPT_SSL_VERIFYPEER] === true && $options[CURLOPT_SSL_VERIFYHOST] === 2, 'TLS validation changed');
    ensure($options[CURLOPT_CONNECTTIMEOUT] === 5 && $options[CURLOPT_TIMEOUT] === 10, 'Timeouts changed');
    $body = $options[CURLOPT_POSTFIELDS];
    ensure(json_decode($body, true, 512, JSON_THROW_ON_ERROR) === [
        'idpag' => 12, 'requested_amount' => '12.34', 'terminal' => '1',
        'billing_confirmation' => ['fixture' => 'billing-held-by-PAY'],
    ], 'Signed payload changed');
    $headers = [];
    foreach ($options[CURLOPT_HTTPHEADER] as $header) {
        [$key, $value] = explode(': ', $header, 2);
        $headers[$key] = $value;
    }
    ensure($headers['X-SIF-Actor-Id'] === 'pay-prisma-cat'
        && $headers['X-SIF-Actor-Roles'] === 'PAYMENT_CHANNEL', 'Actor/role changed');
    ensure(preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',
        $headers['X-SIF-Request-Id']) === 1, 'Invalid request UUID');
    $canonical = implode("\n", ['POST', '/api/redsys/course-intent.php',
        $headers['X-SIF-Timestamp'], $headers['X-SIF-Request-Id'],
        'pay-prisma-cat', 'PAYMENT_CHANNEL', hash('sha256', $body)]);
    ensure(hash_equals(hash_hmac('sha256', $canonical, (string) getenv('SIF_INTERNAL_API_SECRET')),
        $headers['X-SIF-Signature']), 'Request HMAC changed');
};
$tests['failed cURL configuration closes handle without sending request'] = static function (): void {
    resetCase();
    $GLOBALS['transport']['configuration_fails'] = true;
    rejected(static fn() => createIntent(), 1);
    ensure(($GLOBALS['transport']['exec_calls'] ?? 0) === 0, 'Transport ran despite failed options setup');
};
$tests['DEV PAY bounded timeout; one signed POST only'] = static function (): void {
    $intent = resetCase();
    putenv('SIF_ENV=development');
    putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');
    putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-dev.prisma.cat');
    ensure(createIntent() === $intent, 'DEV canonical response changed');
    $transport = $GLOBALS['transport'];
    ensure($transport['options'][CURLOPT_CONNECTTIMEOUT] === 5
        && $transport['options'][CURLOPT_TIMEOUT] === 30, 'DEV deadline not applied');
    ensure($transport['options'][CURLOPT_SSL_VERIFYPEER] === true
        && $transport['options'][CURLOPT_SSL_VERIFYHOST] === 2, 'DEV TLS changed');
    ensure($transport['calls'] === 1 && $transport['exec_calls'] === 1
        && $transport['closed'], 'DEV must send exactly one request');
};
$tests['DEV timeout is ambiguous and never retried'] = static function (): void {
    resetCase();
    putenv('SIF_ENV=development');
    putenv('SIF_INTERNAL_API_BASE_URL=https://pay-dev.prisma.cat');
    putenv('SIF_REDSYS_EXPECTED_PAY_HOST=pay-dev.prisma.cat');
    $GLOBALS['transport']['raw'] = false;
    $GLOBALS['transport']['status'] = 0;
    $GLOBALS['transport']['errno'] = 28;
    $GLOBALS['transport']['error'] = 'private diagnostic must not escape';
    try {
        createIntent();
        throw new LogicException('Timeout was accepted');
    } catch (RuntimeException $exception) {
        ensure($exception->getMessage() === 'SIF course intent request failed: transport error 28',
            'Transport diagnostic was not safely classified');
    }
    ensure($GLOBALS['transport']['calls'] === 1 && $GLOBALS['transport']['exec_calls'] === 1
        && $GLOBALS['transport']['closed'], 'Ambiguous POST retried or handle left open');
};
foreach ([['development', 'pay-test.example.invalid'], ['test', 'pay-dev.prisma.cat'],
    ['preproduction', 'pay-pre.prisma.cat'], ['production', 'pay.prisma.cat']] as [$env, $host]) {
    $tests['original deadline preserved ' . $env . '/' . $host] = static function () use ($env, $host): void {
        resetCase();
        putenv('SIF_ENV=' . $env);
        putenv('SIF_INTERNAL_API_BASE_URL=https://' . $host);
        putenv('SIF_REDSYS_EXPECTED_PAY_HOST=' . $host);
        createIntent();
        ensure($GLOBALS['transport']['options'][CURLOPT_TIMEOUT] === 10, 'Unexpected deadline change');
    };
}
$tests['canonical string identity'] = static function (): void {
    $intent = resetCase(); $intent['idpag'] = '12';
    $GLOBALS['transport']['raw'] = responseFor($intent);
    ensure(createIntent() === $intent, 'String identity rejected');
};
foreach (['0.01', '9999999999.99'] as $amount) {
    $tests['exact amount ' . $amount] = static function () use ($amount): void {
        $intent = resetCase(); $intent['amount'] = $amount;
        $GLOBALS['transport']['raw'] = responseFor($intent);
        ensure(createIntent(amount: $amount) === $intent, 'Exact cents not preserved');
    };
}
$tests['existing input comma normalization preserved'] = static function (): void {
    $intent = resetCase(); ensure(createIntent(amount: ' 12,34 ') === $intent, 'Input compatibility changed');
};
$tests['terminal spelling preserved'] = static function (): void {
    $intent = resetCase(); $intent['terminal'] = '001';
    $GLOBALS['transport']['raw'] = responseFor($intent);
    ensure(createIntent(terminal: '001') === $intent, 'Terminal spelling changed');
};
$tests['maximum integer identity without float conversion'] = static function (): void {
    $intent = resetCase(); $intent['idpag'] = (string) PHP_INT_MAX;
    $GLOBALS['transport']['raw'] = responseFor($intent);
    ensure(createIntent(id: PHP_INT_MAX) === $intent, 'Integer boundary changed');
};
$invalid = [
    'idpag' => [12.9, 12.0, '12.9', '1.2e1', '012', '+12', '12 ', true, null, [], '13'],
    'amount' => [12.34, ' 12.34 ', '12.340', '012.34', '12,34', '12.35', null, []],
    'ds_order' => [1234, ' 1234AbCd90 ', 'ABCD1234', '1234!', null, []],
    'terminal' => [1, ' 1 ', '2', null, []],
    'currency' => ['USD', '978', ' EUR ', null, []],
];
foreach ($invalid as $field => $values) {
    foreach ($values as $index => $value) {
        $tests['reject response ' . $field . ' case ' . $index] = static function () use ($field, $value): void {
            $intent = resetCase(); $intent[$field] = $value;
            $GLOBALS['transport']['raw'] = responseFor($intent);
            rejected(static fn() => createIntent(), 1);
        };
    }
    $tests['reject missing response ' . $field] = static function () use ($field): void {
        $intent = resetCase(); unset($intent[$field]);
        $GLOBALS['transport']['raw'] = responseFor($intent);
        rejected(static fn() => createIntent(), 1);
    };
}
foreach (['0.00', '00.00', '012.34', '-1.00', '0.001', '10000000000.00'] as $amount) {
    $tests['reject input amount ' . $amount] = static function () use ($amount): void {
        $intent = resetCase(); $intent['amount'] = $amount;
        $GLOBALS['transport']['raw'] = responseFor($intent);
        rejected(static fn() => createIntent(amount: $amount), 0);
    };
}
foreach (['', ' 1 ', '1.0', '1234'] as $terminal) {
    $tests['reject input terminal ' . json_encode($terminal)] = static function () use ($terminal): void {
        $intent = resetCase(); $intent['terminal'] = $terminal;
        $GLOBALS['transport']['raw'] = responseFor($intent);
        rejected(static fn() => createIntent(terminal: $terminal), 0);
    };
}
$tests['reject input zero identity before transport'] = static function (): void {
    resetCase(); rejected(static fn() => createIntent(id: 0), 0);
};
foreach (['http://pay-test.example.invalid', 'https://different.example.invalid',
    'https://user@pay-test.example.invalid', 'https://pay-test.example.invalid:443',
    'https://pay-test.example.invalid/nested', 'https://pay-test.example.invalid?x=1',
    'https://pay-test.example.invalid#fragment'] as $url) {
    $tests['reject API origin ' . $url] = static function () use ($url): void {
        resetCase(); putenv('SIF_INTERNAL_API_BASE_URL=' . $url);
        rejected(static fn() => createIntent(), 0);
    };
}
foreach (['SIF_INTERNAL_API_KEY_ID', 'SIF_INTERNAL_API_SECRET', 'SIF_REDSYS_EXPECTED_PAY_HOST'] as $key) {
    $tests['reject missing configuration ' . $key] = static function () use ($key): void {
        resetCase(); putenv($key); rejected(static fn() => createIntent(), 0);
    };
}
foreach ([['raw', false], ['raw', 'not-json'], ['raw', '{"ok":true}'],
    ['raw', '{"ok":1,"intent":{}}'], ['raw', '{"ok":false,"error":[]}'],
    ['status', 409], ['status', 302], ['error', 'offline simulated timeout']] as $index => [$field, $value]) {
    $tests['reject transport/envelope ' . $index] = static function () use ($field, $value): void {
        resetCase(); $GLOBALS['transport'][$field] = $value;
        rejected(static fn() => createIntent(), 1);
    };
}
$failures = 0;
foreach ($tests as $name => $test) {
    try { $test(); echo "PASS $name\n"; }
    catch (Throwable $exception) {
        $failures++; echo "FAIL $name: " . get_class($exception) . ': ' . $exception->getMessage() . "\n";
    }
}
printf("RESULT %d PASS / %d FAIL / %d total; offline fake cURL, no HTTP or DB\n",
    count($tests) - $failures, $failures, count($tests));
exit($failures === 0 ? 0 : 1);
