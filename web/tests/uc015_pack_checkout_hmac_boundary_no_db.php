<?php

declare(strict_types=1);

/**
 * UC-015: checkout handoff identity only. No database, HTTP, Redsys or money.
 * php web/tests/uc015_pack_checkout_hmac_boundary_no_db.php
 */
require_once dirname(__DIR__) . '/app/PackCheckoutToken.php';

$previousSecret = getenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET');
$testSecret = str_repeat('K', 48); // Synthetic fixture, never a hosting credential.
$passes = 0;

$check = static function (bool $ok, string $description) use (&$passes): void {
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $description);
    }
    ++$passes;
};

$rejects = static function (callable $action, string $message) use ($check): void {
    try {
        $action();
    } catch (RuntimeException $error) {
        $check($error->getMessage() === $message, 'expected denial: ' . $message);
        return;
    }
    $check(false, 'missing denial: ' . $message);
};

$signed = static function (string $payload) use ($testSecret): string {
    $mac = rtrim(strtr(base64_encode(
        hash_hmac('sha256', 'UC015|PACK_CHECKOUT|' . $payload, $testSecret, true)
    ), '+/', '-_'), '=');
    return $payload . '.' . $mac;
};

try {
    putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET=' . $testSecret);
    $issued = PackCheckoutToken::issue(1976);
    $verified = PackCheckoutToken::verify($issued);
    $check($verified['idpag'] === 1976, 'signed token retains the one approved IDPAG');
    $check($verified['expires_at'] > time(), 'signed token has a future expiry');
    $check(preg_match('/^p1\.1976\.[1-9][0-9]*\.[A-Za-z0-9_-]{43}$/D', $issued) === 1,
        'signed token has the specified HMAC envelope');
    $check(PackCheckoutToken::verify($issued) === $verified, 'same token reuses the same identity');

    $rejects(static fn () => PackCheckoutToken::issue(0), 'PACK_CHECKOUT_ID_INVALID');
    $rejects(static fn () => PackCheckoutToken::issue(-1), 'PACK_CHECKOUT_ID_INVALID');
    $rejects(static fn () => PackCheckoutToken::verify(''), 'PACK_CHECKOUT_TOKEN_INVALID');
    $rejects(static fn () => PackCheckoutToken::verify(' ' . $issued), 'PACK_CHECKOUT_TOKEN_INVALID');
    $rejects(static fn () => PackCheckoutToken::verify($issued . "\n"), 'PACK_CHECKOUT_TOKEN_INVALID');
    $rejects(static fn () => PackCheckoutToken::verify(str_repeat('X', 257)), 'PACK_CHECKOUT_TOKEN_INVALID');
    $rejects(static fn () => PackCheckoutToken::verify('p0.' . substr($issued, 3)), 'PACK_CHECKOUT_TOKEN_INVALID');
    $rejects(static fn () => PackCheckoutToken::verify(str_replace('p1.1976.', 'p1.1977.', $issued)),
        'PACK_CHECKOUT_TOKEN_INVALID');
    $rejects(static fn () => PackCheckoutToken::verify(str_replace('p1.1976.', 'p1.01976.', $issued)),
        'PACK_CHECKOUT_TOKEN_INVALID');
    $rejects(static fn () => PackCheckoutToken::verify('p1.0.' . explode('.', $issued)[2] . '.' . explode('.', $issued)[3]),
        'PACK_CHECKOUT_TOKEN_INVALID');
    $rejects(static fn () => PackCheckoutToken::verify(substr($issued, 0, -1) . '!'),
        'PACK_CHECKOUT_TOKEN_INVALID');
    $rejects(static fn () => PackCheckoutToken::verify($issued . '.extra'), 'PACK_CHECKOUT_TOKEN_INVALID');
    $rejects(static fn () => PackCheckoutToken::verify($signed('p1.1976.' . (time() - 120))),
        'PACK_CHECKOUT_TOKEN_EXPIRED');
    $rejects(static fn () => PackCheckoutToken::verify($signed('p1.1976.' . (time() + 3600))),
        'PACK_CHECKOUT_TOKEN_EXPIRED');

    putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET=' . str_repeat('Q', 48));
    $rejects(static fn () => PackCheckoutToken::verify($issued), 'PACK_CHECKOUT_TOKEN_INVALID');
    putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET');
    $rejects(static fn () => PackCheckoutToken::issue(1976), 'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED');
    putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET=short');
    $rejects(static fn () => PackCheckoutToken::issue(1976), 'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED');
    putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET=' . str_repeat('A', 32) . '<');
    $rejects(static fn () => PackCheckoutToken::issue(1976), 'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED');

    echo 'UC015 PACK checkout HMAC boundary: ' . $passes . ' PASS / 0 FAIL (PHP native, no DB)' . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'UC015 PACK checkout HMAC boundary: ' . $passes
        . ' PASS / 1 FAIL (' . get_class($error) . ': ' . $error->getMessage() . ')' . PHP_EOL);
    exit(1);
} finally {
    if ($previousSecret === false) {
        putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET');
    } else {
        putenv('SIF_UC015_PACK_CHECKOUT_HMAC_SECRET=' . $previousSecret);
    }
}
