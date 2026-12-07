<?php
declare(strict_types=1);

/**
 * UC107 backend-to-WEB cURL configuration boundary, with no curl extension.
 * Only pure PHP userland fakes; NO network, Moodle, MySQL, secrets or FIN tests.
 * Run: php -n web/tests/uc107_recovery_curl_setup_offline_test.php
 */
if (extension_loaded('curl')) {
    throw new RuntimeException('UC107_CURL_FAKE_REQUIRES_PHP_N');
}
foreach ([
    'CURLOPT_POST', 'CURLOPT_POSTFIELDS', 'CURLOPT_HTTPHEADER',
    'CURLOPT_FOLLOWLOCATION', 'CURLOPT_CONNECTTIMEOUT', 'CURLOPT_TIMEOUT',
    'CURLOPT_SSL_VERIFYPEER', 'CURLOPT_SSL_VERIFYHOST', 'CURLOPT_PROTOCOLS',
    'CURLOPT_WRITEFUNCTION', 'CURLPROTO_HTTPS', 'CURLINFO_RESPONSE_CODE'
] as $i => $name) {
    if (!defined($name)) define($name, $i + 101);
}

final class Uc107FakeCurl
{
    public array $options = [];
    public bool $closed = false;
    public function __construct(public string $url) {}
}
$GLOBALS['uc107_fake_curl'] = [];
function curl_init(string $url): Uc107FakeCurl
{
    $handle = new Uc107FakeCurl($url);
    $GLOBALS['uc107_fake_curl']['last'] = $handle;
    return $handle;
}
function curl_setopt_array(Uc107FakeCurl $handle, array $options): bool
{
    foreach ($options as $option => $value) {
        if (($GLOBALS['uc107_fake_curl']['fail_option'] ?? null) === $option) {
            return false; // cURL may stop applying options after a failure.
        }
        $handle->options[$option] = $value;
    }
    return true;
}
function curl_exec(Uc107FakeCurl $handle): bool
{
    ++$GLOBALS['uc107_fake_curl']['exec_count'];
    $body = $GLOBALS['uc107_fake_curl']['body'];
    $writer = $handle->options[CURLOPT_WRITEFUNCTION] ?? null;
    if (!is_callable($writer)) return true;
    return $writer($handle, $body) === strlen($body);
}
function curl_getinfo(Uc107FakeCurl $handle, int $option): int
{
    return $GLOBALS['uc107_fake_curl']['status'];
}
function curl_close(Uc107FakeCurl $handle): void
{
    $handle->closed = true;
    ++$GLOBALS['uc107_fake_curl']['close_count'];
}

require_once __DIR__ . '/../app/inc/Uc107RecoveryPrivateClient.php';

putenv('SIF_ENV=development');
putenv('UC107_CONFIRMATION_RECOVERY_ENABLED=1');
putenv('UC107_CONFIRMATION_RECOVERY_STAFF_ROLES=SECRETARIA');
putenv('UC107_RECOVERY_PORTAL_HMAC_SECRET=' . str_repeat('p', 48));
putenv('UC107_RECOVERY_SECRETARY_HMAC_SECRET=' . str_repeat('s', 48));

$expected = 'https://pay-dev.prisma.cat/confirmacio/#uc107v2.' . str_repeat('A', 39);
$reset = static function (?int $failedOption = null, int $status = 200, ?string $body = null)
    use ($expected): void {
    $GLOBALS['uc107_fake_curl'] = [
        'fail_option' => $failedOption,
        'status' => $status,
        'body' => $body ?? json_encode(['ok' => true, 'url' => $expected], JSON_THROW_ON_ERROR),
        'exec_count' => 0,
        'close_count' => 0,
    ];
};
$passed = 0;
$check = static function (bool $condition, string $label) use (&$passed): void {
    if (!$condition) throw new LogicException('UC107_CURL_SETUP_FAIL: ' . $label);
    ++$passed;
};
$refuse = static function (callable $action, int $expectedCode, string $label,
    string $expectedReason = 'UC107_RECOVERY_UNAVAILABLE') use ($check): void {
    try {
        $action();
    } catch (RuntimeException $error) {
        $check($error->getMessage() === $expectedReason
            && $error->getCode() === $expectedCode, $label . ' fails closed');
        return;
    }
    throw new LogicException('UC107_CURL_SETUP_FAIL: unexpectedly accepted ' . $label);
};
$portal = static fn (): string => Uc107RecoveryPrivateClient::portal([
    'origin' => 'https://campus.example.test',
    'user_id' => '501',
    'username' => 'student.one',
], '101');
$secretary = static fn (): string => Uc107RecoveryPrivateClient::secretary(
    'staff.operator', ['SECRETARIA'], '101', 'CASE-100', true
);

$reset();
$check($portal() === $expected, 'normal signed portal returns bounded V2 fragment URL');
$state = $GLOBALS['uc107_fake_curl'];
$options = $state['last']->options;
$check($state['exec_count'] === 1 && $state['close_count'] === 1, 'success sends and closes once');
$check($state['last']->url ===
    'https://web-dev.prisma.cat/ajax/uc107ConfirmationRecoveryInternal.php',
    'signed request targets WEB domain for the same environment');
$check(($options[CURLOPT_SSL_VERIFYPEER] ?? null) === true
    && ($options[CURLOPT_SSL_VERIFYHOST] ?? null) === 2,
    'certificate and hostname verification required');
$check(($options[CURLOPT_PROTOCOLS] ?? null) === CURLPROTO_HTTPS
    && ($options[CURLOPT_FOLLOWLOCATION] ?? null) === false,
    'HTTPS-only without redirects');
$check(($options[CURLOPT_CONNECTTIMEOUT] ?? null) === 5
    && ($options[CURLOPT_TIMEOUT] ?? null) === 15
    && isset($options[CURLOPT_WRITEFUNCTION]),
    'timeouts and bounded response callback are installed');
$check(str_contains($options[CURLOPT_POSTFIELDS] ?? '', '"moodleUserId":"501"'),
    'stable Moodle ID authenticated in signed body');
$headers = $options[CURLOPT_HTTPHEADER] ?? [];
$check(count(array_filter($headers, static fn (string $header): bool =>
    preg_match('/^X-UC107-Recovery-Signature: [a-f0-9]{64}$/D', $header) === 1)) === 1,
    'backend request still carries the signed HMAC header');
$check(in_array('X-UC107-Recovery-Channel: PORTAL', $headers, true),
    'HMAC purpose/channel is not weakened by transport hardening');

$reset();
$check($secretary() === $expected, 'valid distinct secretary channel also succeeds');
$check($GLOBALS['uc107_fake_curl']['exec_count'] === 1
    && $GLOBALS['uc107_fake_curl']['close_count'] === 1,
    'secretary transport closes');

foreach ([
    'first option' => CURLOPT_POST,
    'TLS certificate verification' => CURLOPT_SSL_VERIFYPEER,
    'TLS host verification' => CURLOPT_SSL_VERIFYHOST,
    'HTTPS restriction' => CURLOPT_PROTOCOLS,
    'bounded response callback' => CURLOPT_WRITEFUNCTION,
] as $label => $failedOption) {
    $reset($failedOption);
    $refuse($portal, 503, $label);
    $check($GLOBALS['uc107_fake_curl']['exec_count'] === 0,
        $label . ' rejects BEFORE network execution');
    $check($GLOBALS['uc107_fake_curl']['close_count'] === 1,
        $label . ' always closes the failed handle');
}
$reset(null, 403);
$refuse($portal, 403, 'validly configured transport with server-side refusal', 'UC107_RECOVERY_REFUSED');
$check($GLOBALS['uc107_fake_curl']['exec_count'] === 1, '403 is a real remote response');
$reset(null, 503);
$refuse($portal, 503, 'upstream server failure', 'UC107_RECOVERY_REFUSED');
$reset(null, 200, str_repeat('x', 2049));
$refuse($portal, 503, 'overlarge WEB response');
$check($GLOBALS['uc107_fake_curl']['close_count'] === 1,
    'oversized response does not leak the handle');
$reset(null, 200, json_encode(['ok' => true, 'url' =>
    'https://pay.prisma.cat/confirmacio/#uc107v2.' . str_repeat('A', 39)], JSON_THROW_ON_ERROR));
$refuse($portal, 503, 'cross-environment PAY response');
$check($GLOBALS['uc107_fake_curl']['close_count'] === 1,
    'cross-environment rejection closes the handle');

echo "UC107 private cURL setup: $passed PASS, 0 FAIL (synthetic/no network)\n";
