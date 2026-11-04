<?php

declare(strict_types=1);

/** UC-016: same-environment WEB→PAY GRUP billing form without DB/HTTP. */
require dirname(__DIR__) . '/app/inc/GroupBillingHandoffPolicy.php';

$originalEnv = getenv('SIF_ENV');
$pass = 0;
$check = static function (bool $condition, string $label) use (&$pass): void {
    if (!$condition) throw new RuntimeException('UC016_GROUP_HANDOFF_FAIL: ' . $label);
    ++$pass;
};
$expectDenied = static function (callable $action, string $label) use ($check): void {
    try {
        $action();
    } catch (RuntimeException $error) {
        $check($error->getCode() === 403, $label);
        return;
    }
    throw new RuntimeException('UC016_GROUP_HANDOFF_UNSAFE: ' . $label);
};
$pay = [
    'REQUEST_METHOD' => 'POST',
    'HTTP_HOST' => 'pay-dev.prisma.cat',
    'HTTP_ORIGIN' => 'https://pay-dev.prisma.cat',
    'HTTP_SEC_FETCH_SITE' => 'same-origin',
];
$web = $pay;
$web['HTTP_ORIGIN'] = 'https://web-dev.prisma.cat';
$web['HTTP_SEC_FETCH_SITE'] = 'same-site';

try {
    putenv('SIF_ENV=development');
    $check(GroupBillingHandoffPolicy::assertPost($web, null) === false,
        'initial HMAC form may hand off only same-environment WEB to PAY');
    $check(GroupBillingHandoffPolicy::assertPost($pay, null) === false,
        'initial form from PAY itself stays supported');
    $check(GroupBillingHandoffPolicy::assertPost($pay, '1') === true,
        'billing confirmation returns to same-origin PAY');
    $expectDenied(static fn() => GroupBillingHandoffPolicy::assertPost($web, '1'),
        'WEB origin cannot submit CSRF confirmation to PAY');
    $expectDenied(static fn() => GroupBillingHandoffPolicy::assertPost(
        $web + ['INVALID' => 'x'], []
    ), 'array confirmation flag rejected');
    $expectDenied(static fn() => GroupBillingHandoffPolicy::assertPost(
        array_replace($web, ['HTTP_ORIGIN' => 'https://www.prisma.cat']), null
    ), 'foreign environment WEB origin rejected');
    $expectDenied(static fn() => GroupBillingHandoffPolicy::assertPost(
        array_replace($web, ['HTTP_ORIGIN' => 'https://web-pre.prisma.cat']), null
    ), 'preproduction WEB cannot create development PAY handoff');
    $expectDenied(static fn() => GroupBillingHandoffPolicy::assertPost(
        array_replace($web, ['HTTP_ORIGIN' => 'http://web-dev.prisma.cat']), null
    ), 'HTTP downgrade of WEB origin rejected');
    $expectDenied(static fn() => GroupBillingHandoffPolicy::assertPost(
        array_replace($web, ['HTTP_HOST' => 'pay.prisma.cat']), null
    ), 'payment host from another environment rejected');
    $expectDenied(static fn() => GroupBillingHandoffPolicy::assertPost(
        array_replace($web, ['REQUEST_METHOD' => 'GET']), null
    ), 'GET cannot open group-billing session');
    $expectDenied(static fn() => GroupBillingHandoffPolicy::assertPost(
        array_replace($web, ['HTTP_SEC_FETCH_SITE' => 'cross-site']), null
    ), 'cross-site browser form denied');
    $expectDenied(static fn() => GroupBillingHandoffPolicy::assertPost(
        array_replace($pay, ['HTTP_ORIGIN' => '', 'HTTP_SEC_FETCH_SITE' => '']), null
    ), 'request without Origin or browser fetch site denied');
    $check(GroupBillingHandoffPolicy::assertPost(
        array_replace($pay, ['HTTP_ORIGIN' => '']), null
    ) === false, 'same-origin Fetch Metadata accepts missing Origin');
    $check(GroupBillingHandoffPolicy::assertPost(
        array_replace($web, ['HTTP_SEC_FETCH_SITE' => '']), null
    ) === false, 'exact authorized WEB Origin supports older browser without Fetch Metadata');

    putenv('SIF_ENV=preproduction');
    $check(GroupBillingHandoffPolicy::assertPost([
        'REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'pay-pre.prisma.cat',
        'HTTP_ORIGIN' => 'https://web-pre.prisma.cat',
        'HTTP_SEC_FETCH_SITE' => 'same-site'
    ], null) === false, 'PRE WEB-to-PAY handoff allowed without DEV/PROD mix');
    putenv('SIF_ENV=production');
    $check(GroupBillingHandoffPolicy::assertPost([
        'REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'pay.prisma.cat',
        'HTTP_ORIGIN' => 'https://www.prisma.cat',
        'HTTP_SEC_FETCH_SITE' => 'same-site'
    ], null) === false, 'PROD WEB-to-PAY origin maps to www.prisma.cat');
    putenv('SIF_ENV=test');
    $check(GroupBillingHandoffPolicy::assertPost([
        'REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'pay-test.prisma.cat',
        'HTTP_ORIGIN' => 'https://pay-test.prisma.cat',
        'HTTP_SEC_FETCH_SITE' => 'same-origin'
    ], '1') === true, 'PAY-TEST same-origin POST remains supported');
    $expectDenied(static fn() => GroupBillingHandoffPolicy::assertPost([
        'REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'pay-test.prisma.cat',
        'HTTP_ORIGIN' => 'https://web-dev.prisma.cat',
        'HTTP_SEC_FETCH_SITE' => 'same-site'
    ], null), 'WEB-TEST origin is not invented');

    putenv('SIF_ENV=development');
    $fields = ['nom-titular' => 'Pagador Escola', 'nif' => 'B12345678',
        'dniInscrit' => '00000000T', 'dni' => '11111111H'];
    $payer = GroupBillingHandoffPolicy::declaredPayer($fields, ['name' => 'Responsable']);
    $check($payer === ['name' => 'Pagador Escola', 'document' => 'B12345678'],
        'editable NIF not participant hidden DNI is declared payer');

    $unicodeName = str_repeat('À', 150);
    $check(GroupBillingHandoffPolicy::declaredPayer(
        array_replace($fields, ['nom-titular' => $unicodeName]),
        ['name' => 'Responsable']
    )['name'] === $unicodeName,
        'full 150 Unicode-character payer name survives byte-safe WEB handoff');
    try {
        GroupBillingHandoffPolicy::declaredPayer(
            array_replace($fields, ['nom-titular' => str_repeat('A', 601)]),
            ['name' => 'Responsable']
        );
        throw new LogicException('Overlong payer name accepted');
    } catch (RuntimeException $error) {
        if ($error instanceof LogicException) throw $error;
        $check(true, 'overlong payer name rejected before session or DB');
    }

    $check(GroupBillingHandoffPolicy::declaredPayer(
        array_replace($fields, ['nom-titular' => '  ']), ['name' => 'Responsable']
    )['name'] === 'Responsable', 'blank payer name retains fiscal default for editing');
    $check(GroupBillingHandoffPolicy::declaredPayer(
        array_replace($fields, ['nom-titular' => '']), ['name' => 'Responsable']
    )['name'] === 'Responsable', 'empty payer name retains explicitly editable fiscal default');
    $check(GroupBillingHandoffPolicy::declaredPayer(
        ['nif' => 'B12345678'], ['name' => 'Responsable']
    )['name'] === 'Responsable', 'missing payer name retains explicit confirmation-stage default');
    $check(GroupBillingHandoffPolicy::formString(['nif' => '12345678Z'], 'nif', 30)
        === '12345678Z', 'string field is preserved without numerical casts');
    foreach ([null, [], 123, false, '', str_repeat('x', 31)] as $invalid) {
        try {
            GroupBillingHandoffPolicy::formString(['nif' => $invalid], 'nif', 30);
            throw new LogicException('Invalid payer field accepted');
        } catch (RuntimeException $error) {
            if ($error instanceof LogicException) throw $error;
            $check(true, 'invalid payer document is rejected before session/DB');
        }
    }
    foreach ([
        ['nom-titular' => 'Pagador', 'dniInscrit' => '12345678Z'],
        ['nom-titular' => 'Pagador', 'dni' => '12345678Z'],
        ['nom-titular' => 'Pagador', 'nif' => ['bad']],
    ] as $invalid) {
        try {
            GroupBillingHandoffPolicy::declaredPayer($invalid, ['name' => 'Responsable']);
            throw new LogicException('Unsupported payer transport field accepted');
        } catch (RuntimeException $error) {
            if ($error instanceof LogicException) throw $error;
            $check(true, 'payer cannot fall back to untrusted legacy participant field');
        }
    }
    echo "PASS UC016 GROUP billing WEB/PAY handoff: {$pass} assertions, no DB/network\n";
} finally {
    if ($originalEnv === false) putenv('SIF_ENV');
    else putenv('SIF_ENV=' . $originalEnv);
}
