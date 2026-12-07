<?php

declare(strict_types=1);

/** UC-016: deny foreign GRUP POSTs before allocating an SIF bank intent. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/inc/PayGroupReturnContext.php';

$before = $_SERVER;
$priorEnv = getenv('SIF_ENV');
$pass = 0;
$fail = 0;
$test = static function (string $name, array $fields, bool $allowed) use (&$pass, &$fail): void {
    $defaults = [
        'HTTP_HOST' => 'pay-dev.prisma.cat',
        'HTTP_ORIGIN' => 'https://pay-dev.prisma.cat',
        'HTTP_SEC_FETCH_SITE' => 'same-origin',
        'REQUEST_METHOD' => 'POST',
    ];
    $_SERVER = array_replace($defaults, $fields);
    try {
        PayGroupReturnContext::assertSameOriginPost();
        if (!$allowed) throw new LogicException('foreign request accepted');
        ++$pass;
    } catch (RuntimeException $e) {
        if ($allowed || $e->getCode() !== 403 || !in_array($e->getMessage(), [
            'GROUP_RETURN_HOST_INVALID', 'GROUP_RETURN_ORIGIN_INVALID',
        ], true)) {
            ++$fail;
            fwrite(STDERR, 'FAIL ' . $name . ': ' . $e->getMessage() . PHP_EOL);
        } else {
            ++$pass;
        }
    } catch (Throwable $e) {
        ++$fail;
        fwrite(STDERR, 'FAIL ' . $name . ': ' . $e->getMessage() . PHP_EOL);
    }
};
try {
    putenv('SIF_ENV=development');
    $test('strict same-origin POST', [], true);
    $test('missing Sec-Fetch-Site but valid Origin', ['HTTP_SEC_FETCH_SITE' => ''], true);
    $test('null Origin plus same-origin browser evidence', ['HTTP_ORIGIN' => 'null'], true);
    $test('GET not a payment confirmation', ['REQUEST_METHOD' => 'GET'], false);
    $test('HEAD not a payment confirmation', ['REQUEST_METHOD' => 'HEAD'], false);
    $test('foreign PAY host', ['HTTP_HOST' => 'pay.prisma.cat'], false);
    $test('WEB host not PAY', ['HTTP_HOST' => 'web-dev.prisma.cat'], false);
    $test('cross-origin initiator', ['HTTP_ORIGIN' => 'https://evil.example'], false);
    $test('cross-environment initiator', ['HTTP_ORIGIN' => 'https://pay.prisma.cat'], false);
    $test('no Origin must not pass silently', ['HTTP_ORIGIN' => ''], false);
    $test('null Origin without same-origin signal', [
        'HTTP_ORIGIN' => 'null', 'HTTP_SEC_FETCH_SITE' => '',
    ], false);
    $test('same-site does not mean same-origin', [
        'HTTP_SEC_FETCH_SITE' => 'same-site',
    ], false);
    $test('cross-site evidence overrides correct Origin', [
        'HTTP_SEC_FETCH_SITE' => 'cross-site',
    ], false);
    $test('foreign Sec-Fetch-Site overrides valid Origin', [
        'HTTP_SEC_FETCH_SITE' => 'none',
    ], false);
} finally {
    $_SERVER = $before;
    if ($priorEnv === false) putenv('SIF_ENV');
    else putenv('SIF_ENV=' . $priorEnv);
}
printf("UC016 group origin preflight: PASS %d / FAIL %d\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
