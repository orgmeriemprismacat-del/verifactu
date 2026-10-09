<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/ClaimLegacyMutationGuard.php';

final class Uc012UserFake
{
    public function __construct(private string $role) {}
    public function tePermisVisualitzacio(string $role): bool
    {
        return $this->role === $role;
    }
}

final class Uc012IntranetFake
{
    private const ROLE_BY_PAGE = [
        '/facturacio/primera-reclamacio/' => 'CLAIM_FIRST',
        '/facturacio/recordatori-pagament/' => 'CLAIM_COURSE_END',
        '/facturacio/reclamacio-final/' => 'CLAIM_FINAL',
        '/facturacio/morosos/' => 'CLAIM_DEFAULTER',
    ];
    public function consultaRolsEdiicio(string $page): string
    {
        return self::ROLE_BY_PAGE[$page] ?? '';
    }
}

$passed = 0;
$failed = [];
$oldServer = $_SERVER;
$oldOrigins = getenv('INTRANET_ALLOWED_ORIGINS');

function uc012Case(string $label, callable $fn, ?int $expectedCode = null): void
{
    global $passed, $failed;
    try {
        $fn();
        if ($expectedCode !== null) {
            $failed[] = "$label: expected HTTP $expectedCode, accepted";
        } else {
            ++$passed;
        }
    } catch (Throwable $e) {
        if ($expectedCode !== null && $e->getCode() === $expectedCode) {
            ++$passed;
        } else {
            $failed[] = "$label: unexpected " . $e->getMessage() . ' (' . $e->getCode() . ')';
        }
    }
}

try {
    putenv('INTRANET_ALLOWED_ORIGINS=https://intranet.prisma.cat');
    if (!session_start()) {
        throw new RuntimeException('Unable to start test session');
    }
    $_SESSION = [];
    $token = IntranetMutationCsrf::token(ClaimLegacyMutationGuard::CSRF_SCOPE);
    $base = [
        'REQUEST_METHOD' => 'POST',
        'HTTP_ORIGIN' => 'https://intranet.prisma.cat',
        'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        'HTTP_X_CSRF_TOKEN' => $token,
        'HTTP_REFERER' => 'https://intranet.prisma.cat/facturacio/morosos/',
    ];
    $intranet = new Uc012IntranetFake();
    $stages = ['FIRST', 'COURSE_END', 'FINAL', 'DEFAULTER'];
    foreach ($stages as $stage) {
        $_SERVER = $base;
        uc012Case('allowed ' . $stage, static fn () => ClaimLegacyMutationGuard::assertAllowed(
            new Uc012UserFake('CLAIM_' . $stage), $intranet, $stage
        ));
    }
    $_SERVER = $base;
    uc012Case('referer cannot elevate FIRST to morosos role', static fn () =>
        ClaimLegacyMutationGuard::assertAllowed(new Uc012UserFake('CLAIM_DEFAULTER'), $intranet, 'FIRST'), 403);
    uc012Case('unknown stage denied', static fn () =>
        ClaimLegacyMutationGuard::assertAllowed(new Uc012UserFake('CLAIM_FIRST'), $intranet, 'CUSTOM'), 422);
    uc012Case('lowercase stage denied', static fn () =>
        ClaimLegacyMutationGuard::assertAllowed(new Uc012UserFake('CLAIM_FIRST'), $intranet, 'first'), 422);
    uc012Case('missing user denied', static fn () =>
        ClaimLegacyMutationGuard::assertAllowed(null, $intranet, 'FIRST'), 403);
    uc012Case('missing intranet denied', static fn () =>
        ClaimLegacyMutationGuard::assertAllowed(new Uc012UserFake('CLAIM_FIRST'), null, 'FIRST'), 403);
    foreach ([
        'GET denied' => [['REQUEST_METHOD' => 'GET'] + $base, 405],
        'missing origin and referer' => [array_diff_key($base, array_flip(['HTTP_ORIGIN', 'HTTP_REFERER'])), 403],
        'evil origin' => [array_replace($base, ['HTTP_ORIGIN' => 'https://evil.invalid']), 403],
        'evil referer' => [array_replace($base, ['HTTP_REFERER' => 'https://evil.invalid/a']), 403],
        'no ajax header' => [array_diff_key($base, array_flip(['HTTP_X_REQUESTED_WITH'])), 403],
        'no CSRF header' => [array_diff_key($base, array_flip(['HTTP_X_CSRF_TOKEN'])), 403],
        'bad CSRF header' => [array_replace($base, ['HTTP_X_CSRF_TOKEN' => str_repeat('a', 64)]), 403],
        'array CSRF header' => [array_replace($base, ['HTTP_X_CSRF_TOKEN' => ['not-a-header']]), 403],
    ] as $label => [$server, $expected]) {
        $_SERVER = $server;
        uc012Case($label, static fn () => ClaimLegacyMutationGuard::assertAllowed(
            new Uc012UserFake('CLAIM_FIRST'), $intranet, 'FIRST'
        ), $expected);
    }
    $_SERVER = $base;
    uc012Case('other scoped token refused', static function () use ($base, $intranet): void {
        $_SERVER = array_replace($base, ['HTTP_X_CSRF_TOKEN' => IntranetMutationCsrf::token('legacy_invoice')]);
        ClaimLegacyMutationGuard::assertAllowed(new Uc012UserFake('CLAIM_FIRST'), $intranet, 'FIRST');
    }, 403);
    $_SERVER = $base;
    uc012Case('expired token refused', static function () use ($intranet): void {
        $_SESSION['_sif_intranet_mutation_csrf'][ClaimLegacyMutationGuard::CSRF_SCOPE]['created_at'] = time() - 7201;
        ClaimLegacyMutationGuard::assertAllowed(new Uc012UserFake('CLAIM_FIRST'), $intranet, 'FIRST');
    }, 403);
    $token = IntranetMutationCsrf::token(ClaimLegacyMutationGuard::CSRF_SCOPE);
    $_SERVER = array_replace($base, ['HTTP_X_CSRF_TOKEN' => $token]);
    uc012Case('fresh token allowed again', static fn () => ClaimLegacyMutationGuard::assertAllowed(
        new Uc012UserFake('CLAIM_FIRST'), $intranet, 'FIRST'
    ));
    foreach ([1, '4', PHP_INT_MAX] as $valid) {
        uc012Case('valid id '. (string) $valid, static function () use ($valid): void {
            $id = ClaimLegacyMutationGuard::positiveInscriptionId($valid);
            if ($id !== (int) $valid) throw new RuntimeException('Different id');
        });
    }
    foreach ([null, 0, -1, '', '0', '01', '1e3', '2.0', ' 2', '2 ', '2x', true, false, [], 1.2, '9999999999999999999999999999'] as $invalid) {
        uc012Case('invalid id: ' . json_encode($invalid), static fn () =>
            ClaimLegacyMutationGuard::positiveInscriptionId($invalid), 422);
    }
    session_write_close();
    $_SERVER = $base;
    uc012Case('session closed rejected', static fn () => ClaimLegacyMutationGuard::assertAllowed(
        new Uc012UserFake('CLAIM_FIRST'), $intranet, 'FIRST'
    ), 401);
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $_SERVER = $oldServer;
    if ($oldOrigins === false) putenv('INTRANET_ALLOWED_ORIGINS');
    else putenv('INTRANET_ALLOWED_ORIGINS=' . $oldOrigins);
}
foreach ($failed as $error) fwrite(STDERR, $error . "\n");
echo sprintf("UC-012 claim guard tests: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
