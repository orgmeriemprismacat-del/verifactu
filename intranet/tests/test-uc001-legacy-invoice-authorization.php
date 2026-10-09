<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/LegacyInvoiceMutationAuthorization.php';

final class Uc001TestUser
{
    public function __construct(private bool $allowed) {}
    public function tePermisVisualitzacio(string $roles): bool
    {
        return $this->allowed && $roles === 'ROLE_INVOICE_EDIT';
    }
}

final class Uc001TestIntranet
{
    public function consultaRolsEdiicio(string $page): string
    {
        return $page === '/alumnes/factura/' ? 'ROLE_INVOICE_EDIT' : '';
    }
}

$originalServer = $_SERVER;
$previousOrigins = getenv('INTRANET_ALLOWED_ORIGINS');
$passed = 0;
$failed = [];

function uc001Case(string $label, array $server, ?int $expectedException): void
{
    global $passed, $failed;
    $_SERVER = $server;
    try {
        LegacyInvoiceMutationAuthorization::assertSameOrigin();
        if ($expectedException !== null) {
            $failed[] = $label . ': unexpectedly allowed';
        } else {
            ++$passed;
        }
    } catch (Throwable $exception) {
        if ($expectedException === $exception->getCode()) {
            ++$passed;
        } else {
            $failed[] = $label . ': unexpected exception code ' . $exception->getCode();
        }
    }
}

try {
    putenv('INTRANET_ALLOWED_ORIGINS=https://intranet.prisma.cat');
    $ajax = ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'];
    uc001Case('same origin', $ajax + ['HTTP_ORIGIN' => 'https://intranet.prisma.cat'], null);
    uc001Case('same referer', $ajax + ['HTTP_REFERER' => 'https://intranet.prisma.cat/alumnes/factura/'], null);
    uc001Case('both valid', $ajax + ['HTTP_ORIGIN' => 'https://intranet.prisma.cat', 'HTTP_REFERER' => 'https://intranet.prisma.cat/a'], null);
    uc001Case('no origin nor referer', $ajax, 403);
    uc001Case('evil origin', $ajax + ['HTTP_ORIGIN' => 'https://evil.invalid'], 403);
    uc001Case('evil referer', $ajax + ['HTTP_REFERER' => 'https://evil.invalid/a'], 403);
    uc001Case('mixed origin referer', $ajax + ['HTTP_ORIGIN' => 'https://intranet.prisma.cat', 'HTTP_REFERER' => 'https://evil.invalid/a'], 403);
    uc001Case('null origin', $ajax + ['HTTP_ORIGIN' => 'null'], 403);
    uc001Case('missing ajax header', ['HTTP_ORIGIN' => 'https://intranet.prisma.cat'], 403);
    uc001Case('malformed referer', $ajax + ['HTTP_REFERER' => 'not-a-url'], 403);

    try {
        LegacyInvoiceMutationAuthorization::assertCanEdit(new Uc001TestUser(true), new Uc001TestIntranet());
        ++$passed;
    } catch (Throwable $exception) {
        $failed[] = 'authorized role: ' . $exception->getMessage();
    }
    foreach ([new Uc001TestUser(false), null] as $user) {
        try {
            LegacyInvoiceMutationAuthorization::assertCanEdit($user, new Uc001TestIntranet());
            $failed[] = 'unauthorized user was allowed';
        } catch (Throwable $exception) {
            if ($exception->getCode() === 403) ++$passed;
            else $failed[] = 'unexpected permission exception';
        }
    }
} finally {
    $_SERVER = $originalServer;
    if ($previousOrigins === false) putenv('INTRANET_ALLOWED_ORIGINS');
    else putenv('INTRANET_ALLOWED_ORIGINS=' . $previousOrigins);
}

foreach ($failed as $error) fwrite(STDERR, $error . "\n");
echo sprintf("UC-001 authorization tests: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
