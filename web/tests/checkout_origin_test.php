<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/CheckoutOrigin.php';

function same(string $wanted, string $actual): void
{
    if (!hash_equals($wanted, $actual)) {
        throw new RuntimeException("Esperat: $wanted; rebut: $actual");
    }
}

function mustFail(callable $callback, string $exceptionClass): void
{
    try {
        $callback();
    } catch (Throwable $e) {
        if ($e instanceof $exceptionClass) {
            return;
        }
        throw $e;
    }
    throw new RuntimeException('Calia rebutjar aquesta ruta/configuració.');
}

$cases = [
    'legacy per defecte' => static function (): void {
        putenv('PRISMA_PAY_CHECKOUT_ENABLED');
        putenv('PRISMA_ENVIRONMENT');
        same('https://www.prisma.cat/pagament/abC+/z==', CheckoutOrigin::url('pagament', 'abC+/z=='));
    },
    'legacy curs' => static function (): void {
        putenv('PRISMA_ENVIRONMENT=production');
        putenv('PRISMA_PAY_CHECKOUT_ENABLED=0');
        same('https://www.prisma.cat/confirmacio/curs/abc==', CheckoutOrigin::url('confirmacio', 'curs/abc=='));
    },
    'web-dev legacy' => static function (): void {
        putenv('PRISMA_ENVIRONMENT=development');
        same('https://web-dev.prisma.cat/pagament/x', CheckoutOrigin::url('pagament', 'x'));
    },
    'test no inventar web-test' => static function (): void {
        putenv('PRISMA_ENVIRONMENT=test');
        mustFail(static fn () => CheckoutOrigin::url('pagament', 'x'), RuntimeException::class);
    },
    'pay-dev directe' => static function (): void {
        putenv('PRISMA_ENVIRONMENT=development');
        putenv('PRISMA_PAY_CHECKOUT_ENABLED=1');
        same('https://pay-dev.prisma.cat/pagament/x', CheckoutOrigin::url('pagament', 'x'));
    },
    'pay-test directe' => static function (): void {
        putenv('PRISMA_ENVIRONMENT=test');
        same('https://pay-test.prisma.cat/pagaments/x', CheckoutOrigin::url('pagaments', 'x'));
    },
    'pay-pre directe' => static function (): void {
        putenv('PRISMA_ENVIRONMENT=preproduction');
        same('https://pay-pre.prisma.cat/tallers/confirmacio/x', CheckoutOrigin::url('tallers/confirmacio', 'x'));
    },
    'pay-prod directe i query RFC3986' => static function (): void {
        putenv('PRISMA_ENVIRONMENT=production');
        same('https://pay.prisma.cat/regal/pagament/x?k=a%26b', CheckoutOrigin::url('regal/pagament', 'x', ['k' => 'a&b']));
    },
    'pack sense token' => static function (): void {
        same('https://pay.prisma.cat/packs/confirmacio/', CheckoutOrigin::url('packs/confirmacio'));
    },
    'POST directament a pay' => static function (): void {
        same('https://pay.prisma.cat/efectPagAuto/', CheckoutOrigin::url('efectPagAuto'));
    },
    'falta entorn amb flag actiu' => static function (): void {
        putenv('PRISMA_ENVIRONMENT');
        mustFail(static fn () => CheckoutOrigin::url('pagament', 'x'), RuntimeException::class);
        putenv('PRISMA_ENVIRONMENT=production');
    },
    'no rutes Prova' => static function (): void {
        mustFail(static fn () => CheckoutOrigin::url('pagamentProva', 'x'), InvalidArgumentException::class);
    },
    'no callback com checkout' => static function (): void {
        mustFail(static fn () => CheckoutOrigin::url('api/redsys/callback.php', 'x'), InvalidArgumentException::class);
    },
    'no token buit' => static function (): void {
        mustFail(static fn () => CheckoutOrigin::url('pagament'), InvalidArgumentException::class);
    },
    'no query injectada al token' => static function (): void {
        mustFail(static fn () => CheckoutOrigin::url('pagament', 'x?next=https://evil.invalid'), InvalidArgumentException::class);
    },
    'no CRLF codificat' => static function (): void {
        mustFail(static fn () => CheckoutOrigin::url('pagament', 'x%0d%0a'), InvalidArgumentException::class);
    },
    'no traversals' => static function (): void {
        mustFail(static fn () => CheckoutOrigin::url('pagament', '../private'), InvalidArgumentException::class);
    },
    'no token en formulari POST' => static function (): void {
        mustFail(static fn () => CheckoutOrigin::url('efectPagGrupsAuto', 'x'), InvalidArgumentException::class);
    },
];

$pass = 0;
$failed = 0;
foreach ($cases as $name => $case) {
    try {
        $case();
        echo "PASS $name\n";
        ++$pass;
    } catch (Throwable $exception) {
        fwrite(STDERR, "FAIL $name: {$exception->getMessage()}\n");
        ++$failed;
    }
}
echo "$pass PASS, $failed FAIL\n";
exit($failed === 0 ? 0 : 1);
