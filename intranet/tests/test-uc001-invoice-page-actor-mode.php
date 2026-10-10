<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/Uc001InvoicePageActorMode.php';

$passed = 0;
$failed = [];

$check = static function (string $name, bool $valid) use (&$passed, &$failed): void {
    if ($valid) {
        ++$passed;
    } else {
        $failed[] = $name;
    }
};

$token = str_repeat('a', 64);
$called = 0;
$approved = Uc001InvoicePageActorMode::forAuthorizedReader(
    static fn (): bool => true,
    static function () use ($token, &$called): string {
        ++$called;
        return $token;
    }
);
$check('editor enabled', $approved['enabled'] === true);
$check('editor receives CSRF', $approved['csrf'] === $token);
$check('CSRF generated exactly once', $called === 1);

$called = 0;
$viewer = Uc001InvoicePageActorMode::forAuthorizedReader(
    static function (): void {
        throw new RuntimeException('Edit denied', 403);
    },
    static function () use (&$called): string {
        ++$called;
        throw new RuntimeException('Token must not be generated', 500);
    }
);
$check('reader stays able to consult', $viewer['enabled'] === false);
$check('reader does not receive token', $viewer['csrf'] === '');
$check('reader never requests CSRF', $called === 0);

foreach ([401, 400, 409, 422, 500, 503, 0] as $code) {
    $issuedToken = false;
    try {
        Uc001InvoicePageActorMode::forAuthorizedReader(
            static function () use ($code): void {
                throw new RuntimeException('Access failure', $code);
            },
            static function () use (&$issuedToken): string {
                $issuedToken = true;
                return str_repeat('c', 64);
            }
        );
        $check('non-403 fails closed ' . $code, false);
    } catch (RuntimeException $e) {
        $check('non-403 fails closed ' . $code,
            $e->getCode() === $code && !$issuedToken);
    }
}

foreach (['', 'short', str_repeat('G', 64), str_repeat('B', 64),
    str_repeat('A', 64), str_repeat('a', 63), str_repeat('a', 65)] as $bad) {
    try {
        Uc001InvoicePageActorMode::forAuthorizedReader(
            static fn (): bool => true,
            static fn (): string => $bad
        );
        $check('invalid token fails closed ' . strlen($bad), false);
    } catch (RuntimeException $e) {
        $check('invalid token fails closed ' . strlen($bad), $e->getCode() === 503);
    }
}

try {
    Uc001InvoicePageActorMode::forAuthorizedReader(
        static function (): void { throw new LogicException('Unexpected exception'); },
        static fn (): string => str_repeat('a', 64)
    );
    $check('unexpected exception propagates', false);
} catch (LogicException $e) {
    $check('unexpected exception propagates', true);
}

foreach ($failed as $failure) {
    fwrite(STDERR, "FAIL: $failure\n");
}
echo sprintf("UC-001 authorized reader mode: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
