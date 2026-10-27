<?php

declare(strict_types=1);

require dirname(__DIR__) . '/Uc049InvoiceMailPageConfig.php';

$passed = 0;
$failed = 0;
$check = static function (bool $ok, string $label) use (&$passed, &$failed): void {
    if ($ok) { ++$passed; echo "PASS $label\n"; }
    else { ++$failed; fwrite(STDERR, "FAIL $label\n"); }
};
$reject = static function (int $code, callable $run, string $label) use ($check): void {
    try { $run(); $check(false, $label); }
    catch (Throwable $error) { $check($error->getCode() === $code, $label); }
};
$actor = static fn (): array => ['actor_id' => 'operator-test', 'roles' => ['FACTURACIO']];
$token = static fn (): string => str_repeat('a', 64);
$session = [];
$calls = 0;
$sentinel = static function () use (&$calls): never { ++$calls; throw new RuntimeException('unexpected'); };
foreach (['', 'dev', 'unknown', 'intranet-dev.prisma.cat'] as $env) {
    $result = Uc049InvoiceMailPageConfig::forAuthorizedReader($env, $sentinel, $sentinel, $session);
    $check($result === ['enabled' => false, 'qa_enabled' => false, 'development' => false,
        'csrf' => '', 'storage_scope' => ''], 'unconfigured environment hidden: ' . $env);
}
$check($calls === 0 && $session === [], 'unconfigured environment creates no identity/token/session data');
$result = Uc049InvoiceMailPageConfig::forAuthorizedReader('development',
    static fn () => throw new RuntimeException('read-only', 403), $sentinel, $session);
$check($result['enabled'] === false && $calls === 0 && $session === [], 'read-only actor gets no token');
$reject(401, static function () use (&$session, $token): void {
    Uc049InvoiceMailPageConfig::forAuthorizedReader('development',
        static fn () => throw new RuntimeException('expired session', 401), $token, $session);
}, 'expired session is not disguised as read-only');
$reject(503, static function () use (&$session, $token): void {
    Uc049InvoiceMailPageConfig::forAuthorizedReader('development',
        static fn () => ['actor_id' => '', 'roles' => ['FACTURACIO']], $token, $session);
}, 'missing authenticated identity denied');
$reject(503, static function () use (&$session, $actor): void {
    Uc049InvoiceMailPageConfig::forAuthorizedReader('development', $actor,
        static fn (): string => 'bad-token', $session);
}, 'malformed CSRF denied');
$first = Uc049InvoiceMailPageConfig::forAuthorizedReader('development', $actor, $token, $session);
$check($first['enabled'] === true && $first['qa_enabled'] === true
    && $first['development'] === true && $first['csrf'] === str_repeat('a', 64), 'authorized DEV offers fiscal and QA actions');
$check(preg_match('/^[a-f0-9]{64}$/D', $first['storage_scope']) === 1, 'opaque browser namespace');
$check(!str_contains(json_encode($first), 'operator-test'), 'raw actor absent from browser config');
$second = Uc049InvoiceMailPageConfig::forAuthorizedReader('development', $actor,
    static fn (): string => str_repeat('b', 64), $session);
$check($second['storage_scope'] === $first['storage_scope'], 'CSRF refresh preserves command namespace');
$other = Uc049InvoiceMailPageConfig::forAuthorizedReader('development',
    static fn (): array => ['actor_id' => 'another-operator', 'roles' => ['FACTURACIO']], $token, $session);
$check($other['storage_scope'] !== $first['storage_scope'], 'another actor cannot adopt journal');
$newSession = [];
$nextLogin = Uc049InvoiceMailPageConfig::forAuthorizedReader('development', $actor, $token, $newSession);
$check($nextLogin['storage_scope'] !== $first['storage_scope'], 'another login isolates journal');
$check(count($session) === 1 && isset($session['sif_uc049_browser_scope_salt']), 'only opaque salt stored server-side');
foreach (['test', 'preproduction', 'production'] as $env) {
    $result = Uc049InvoiceMailPageConfig::forAuthorizedReader($env, $actor, $token, $session);
    $check($result['enabled'] === true && $result['qa_enabled'] === false
        && $result['development'] === false, 'fiscal action only in ' . $env);
    $readonly = Uc049InvoiceMailPageConfig::forAuthorizedReader($env,
        static fn () => throw new RuntimeException('read-only', 403), $sentinel, $session);
    $check($readonly['enabled'] === false && $readonly['qa_enabled'] === false
        && $readonly['csrf'] === '' && $calls === 0, 'read-only has neither mail action in ' . $env);
}
echo "UC049 invoice mail page config: $passed PASS / $failed FAIL\n";
exit($failed ? 1 : 0);
