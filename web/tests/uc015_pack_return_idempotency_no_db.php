<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/PayPackReturnContext.php';

ob_start();
$path = sys_get_temp_dir() . '/uc015-return-' . bin2hex(random_bytes(8));
if (!mkdir($path, 0700) || !is_dir($path)) {
    throw new RuntimeException('Synthetic PHP session store unavailable');
}
session_save_path($path);
putenv('SIF_ENV=development');
$_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';
$_SERVER['HTTP_ORIGIN'] = 'https://pay-dev.prisma.cat';
$_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
$_SERVER['REQUEST_METHOD'] = 'POST';
$count = 0;

function uc015Check(bool $condition, string $reason): void
{
    global $count;
    if (!$condition) throw new RuntimeException('UC015 PACK return: ' . $reason);
    ++$count;
}

function uc015Reject(callable $check, string $reason): void
{
    global $count;
    try { $check(); } catch (RuntimeException) { ++$count; return; }
    throw new RuntimeException('UC015 PACK return unexpectedly accepted: ' . $reason);
}

function uc015Intent(int $idpag): array
{
    return [
        'ds_order' => str_pad((string) $idpag, 12, '0', STR_PAD_LEFT),
        'idpag' => $idpag,
        'uuid_intent' => sprintf('00000000-0000-4000-8000-%012d', $idpag),
        'source_type' => 'PACK', 'status' => 'PENDING',
    ];
}

try {
    $intent = uc015Intent(900);
    $view = PayPackReturnContext::remember($intent, 900);
    $cookie = session_id();
    $_COOKIE['PRISMA_PAY_PACK_RETURN'] = $cookie;
    uc015Check(preg_match('/^[a-f0-9]{32}$/D', $view) === 1, 'opaque selector');
    uc015Check(PayPackReturnContext::resolve($view)['uuid_intent'] === $intent['uuid_intent'],
        'exact immutable intent');
    session_name('PRISMA_PAY_PACK_RETURN');
    session_id($cookie);
    session_start();
    $expiry = $_SESSION['pack_return_v1'][$view]['expires_at'];
    session_write_close();

    for ($i = 0; $i < 12; $i++) {
        uc015Check(PayPackReturnContext::remember($intent, 900) === $view,
            'same intent stable replay ' . $i);
    }
    session_name('PRISMA_PAY_PACK_RETURN');
    session_id($cookie);
    session_start();
    uc015Check(count($_SESSION['pack_return_v1']) === 1, 'replay cannot fill the session');
    uc015Check($_SESSION['pack_return_v1'][$view]['expires_at'] === $expiry,
        'replay cannot extend capability expiry');
    session_write_close();

    $otherUuid = $intent;
    $otherUuid['uuid_intent'] = '00000000-0000-4000-8000-000000000987';
    $view2 = PayPackReturnContext::remember($otherUuid, 900);
    uc015Check($view2 !== $view, 'same DS_ORDER different UUID uses a fresh view');
    uc015Check(PayPackReturnContext::resolve($view2)['uuid_intent'] === $otherUuid['uuid_intent'],
        'new view bound to new intent');
    uc015Check(PayPackReturnContext::resolve($view)['uuid_intent'] === $intent['uuid_intent'],
        'original view never silently changes identity');

    $view3 = PayPackReturnContext::remember(uc015Intent(901), 901);
    uc015Check($view3 !== $view2 && $view3 !== $view, 'independent PACK operation');
    uc015Reject(fn () => PayPackReturnContext::remember(
        array_replace($intent, ['source_type' => 'CURS']), 900
    ), 'foreign channel');
    uc015Reject(fn () => PayPackReturnContext::resolve(str_repeat('f', 32)),
        'unknown selector');
    $_SERVER['HTTP_ORIGIN'] = 'https://invalid.invalid';
    uc015Reject(fn () => PayPackReturnContext::remember($intent, 900), 'foreign Origin');
    $_SERVER['HTTP_ORIGIN'] = 'https://pay-dev.prisma.cat';
    $_SERVER['HTTP_SEC_FETCH_SITE'] = 'cross-site';
    uc015Reject(fn () => PayPackReturnContext::remember($intent, 900), 'foreign Fetch-Site');
    $_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
    $_SERVER['HTTP_HOST'] = 'pay.prisma.cat';
    uc015Reject(fn () => PayPackReturnContext::resolve($view2), 'foreign PAY host');
    $_SERVER['HTTP_HOST'] = 'pay-dev.prisma.cat';

    session_name('PRISMA_PAY_PACK_RETURN');
    session_id($cookie);
    session_start();
    $_SESSION['pack_return_v1'][$view]['expires_at'] = time() - 2;
    session_write_close();
    uc015Reject(fn () => PayPackReturnContext::resolve($view), 'expired capability');
    uc015Check(PayPackReturnContext::remember($intent, 900) !== $view,
        'expired same intent creates fresh selector');
    uc015Check(PayPackReturnContext::resolve($view3)['idpag'] === 901,
        'other operation unaffected by expiry');

    session_name('PRISMA_PAY_PACK_RETURN');
    session_id($cookie);
    session_start();
    $active = count($_SESSION['pack_return_v1']);
    session_write_close();
    $id = 902;
    for ($i = $active; $i < 20; $i++) {
        $next = PayPackReturnContext::remember(uc015Intent($id), $id);
        ++$id;
        uc015Check(strlen($next) === 32, 'bounded session slot ' . $i);
    }
    uc015Check(PayPackReturnContext::remember($otherUuid, 900) === $view2,
        'same intent replay allowed at capacity');
    uc015Reject(fn () => PayPackReturnContext::remember(uc015Intent(999), 999),
        'new session slot denied at capacity');
    unset($_COOKIE['PRISMA_PAY_PACK_RETURN']);
    uc015Reject(fn () => PayPackReturnContext::resolve($view2), 'missing PACK cookie');
    $_COOKIE['PRISMA_PAY_PACK_RETURN'] = $cookie;
    uc015Check(PayPackReturnContext::resolve($view2)['idpag'] === 900,
        'cookie restores only original capability');

    ob_end_clean();
    echo "UC015 PACK return idempotency: {$count}/{$count} PASS\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    if (ob_get_level() > 0) ob_end_clean();
    foreach (glob($path . '/*') ?: [] as $entry) unlink($entry);
    @rmdir($path);
}
