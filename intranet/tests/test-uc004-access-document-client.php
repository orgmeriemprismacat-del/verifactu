<?php

declare(strict_types=1);

// PHPUnit-free, no DB/HTTP test of UC-004 access and signed document client input.
require dirname(__DIR__) . '/SifInvoiceBeforePaymentAccess.php';
require dirname(__DIR__) . '/SifInternalDocumentClient.php';

final class Uc004TestText
{
    public function __construct(private string $value) {}
    public function get(): string { return $this->value; }
}
final class Uc004TestActor
{
    public function __construct(
        private bool $allow = true,
        private string $id = 'staff01',
        private array $roles = ['admin', 'admin']
    ) {}
    public function getUsuari(): Uc004TestText { return new Uc004TestText($this->id); }
    public function getRols(): array { return $this->roles; }
    public function tePermisVisualitzacio(string $required): bool { return $this->allow && $required === 'ADMIN'; }
    public function replaceRols(string $roles): void {}
}
final class Uc004TestIntranet
{
    public function consultaRolsUsuari(): string { return 'ADMIN'; }
    public function consultaRolsEdiicio(string $url): string
    {
        if ($url !== '/alumnes/genera-factura-abans-pagar/') {
            throw new RuntimeException('Unexpected permission scope');
        }
        return 'ADMIN';
    }
}

function uc004Same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}
function uc004Throws(string $class, callable $action, ?int $code = null): void
{
    try {
        $action();
    } catch (Throwable $error) {
        if (!$error instanceof $class || ($code !== null && $error->getCode() !== $code)) {
            throw new RuntimeException('Wrong error ' . $error::class . ' (' . $error->getCode() . ')');
        }
        return;
    }
    throw new RuntimeException('Expected error was not thrown: ' . $class);
}

$tests = [
    'role and identity normalization' => static function (): void {
        $scope = SifInvoiceBeforePaymentAccess::resolve(new Uc004TestActor(), new Uc004TestIntranet());
        uc004Same('staff01', $scope['actor_id']);
        uc004Same(['ADMIN'], $scope['roles']);
        uc004Same('ADMIN', $scope['edit_roles']);
    },
    'denied role does not issue invoices' => static function (): void {
        uc004Throws(RuntimeException::class,
            static fn () => SifInvoiceBeforePaymentAccess::resolve(
                new Uc004TestActor(false), new Uc004TestIntranet()
            ), 403);
    },
    'empty identity fails closed' => static function (): void {
        uc004Throws(RuntimeException::class,
            static fn () => SifInvoiceBeforePaymentAccess::resolve(
                new Uc004TestActor(true, ''), new Uc004TestIntranet()
            ), 401);
    },
    'valid CSRF accepted' => static function (): void {
        $_SESSION = [];
        $token = SifInvoiceBeforePaymentAccess::csrfToken();
        uc004Same(64, strlen($token));
        SifInvoiceBeforePaymentAccess::assertCsrf(['HTTP_X_CSRF_TOKEN' => $token]);
    },
    'wrong CSRF rejected' => static function (): void {
        $_SESSION = [];
        SifInvoiceBeforePaymentAccess::csrfToken();
        uc004Throws(RuntimeException::class,
            static fn () => SifInvoiceBeforePaymentAccess::assertCsrf([
                'HTTP_X_CSRF_TOKEN' => str_repeat('0', 64),
            ]), 403);
    },
    'expired CSRF rejected and rotated' => static function (): void {
        $_SESSION = [];
        $token = SifInvoiceBeforePaymentAccess::csrfToken();
        $_SESSION['sif_uc004_csrf_created_at'] = time() - 7201;
        uc004Throws(RuntimeException::class,
            static fn () => SifInvoiceBeforePaymentAccess::assertCsrf(['HTTP_X_CSRF_TOKEN' => $token]), 403);
        $rotated = SifInvoiceBeforePaymentAccess::csrfToken();
        if ($token === $rotated) {
            throw new RuntimeException('Expired CSRF token was not rotated');
        }
    },
    'client rejects unsigned remote HTTP' => static function (): void {
        uc004Throws(RuntimeException::class,
            static fn () => new SifInternalDocumentClient(
                'http://outside.invalid/api/factures/before-payment-document.php',
                '/api/factures/before-payment-document.php',
                'key-1',
                str_repeat('s', 32)
            ));
    },
    'client rejects weak secret' => static function (): void {
        uc004Throws(RuntimeException::class,
            static fn () => new SifInternalDocumentClient(
                'https://sif.example.invalid/api/factures/before-payment-document.php',
                '/api/factures/before-payment-document.php',
                'key-1',
                'weak'
            ));
    },
    'client rejects invalid document ID or invoice UUID before network' => static function (): void {
        $client = new SifInternalDocumentClient(
            'https://sif.example.invalid/api/factures/before-payment-document.php',
            '/api/factures/before-payment-document.php',
            'key-1',
            str_repeat('s', 32)
        );
        uc004Throws(InvalidArgumentException::class,
            static fn () => $client->beforePaymentStatus('staff01', ['ADMIN'], 'invalid'));
        uc004Throws(InvalidArgumentException::class,
            static fn () => $client->downloadBeforePayment(
                'staff01', ['ADMIN'], '11111111-1111-4111-8111-111111111111', 0
            ));
    },
    'client rejects actor header injection before network' => static function (): void {
        $client = new SifInternalDocumentClient(
            'https://sif.example.invalid/api/factures/before-payment-document.php',
            '/api/factures/before-payment-document.php', 'key-1', str_repeat('s', 32)
        );
        uc004Throws(InvalidArgumentException::class,
            static fn () => $client->beforePaymentStatus(
                "staff\r\nX-Injected: yes", ['ADMIN'],
                '11111111-1111-4111-8111-111111111111'
            ));
    },
    'client rejects roles with control characters' => static function (): void {
        $client = new SifInternalDocumentClient(
            'https://sif.example.invalid/api/factures/before-payment-document.php',
            '/api/factures/before-payment-document.php', 'key-1', str_repeat('s', 32)
        );
        uc004Throws(InvalidArgumentException::class,
            static fn () => $client->beforePaymentStatus(
                'staff', ["ADMIN\r\nX-Injected: yes"],
                '11111111-1111-4111-8111-111111111111'
            ));
    },
    'client rejects comma-separated role spoofing' => static function (): void {
        $client = new SifInternalDocumentClient(
            'https://sif.example.invalid/api/factures/before-payment-document.php',
            '/api/factures/before-payment-document.php', 'key-1', str_repeat('s', 32)
        );
        uc004Throws(InvalidArgumentException::class,
            static fn () => $client->beforePaymentStatus(
                'staff', ['ADMIN,ROOT'],
                '11111111-1111-4111-8111-111111111111'
            ));
    },
    'client rejects non-string roles' => static function (): void {
        $client = new SifInternalDocumentClient(
            'https://sif.example.invalid/api/factures/before-payment-document.php',
            '/api/factures/before-payment-document.php', 'key-1', str_repeat('s', 32)
        );
        uc004Throws(InvalidArgumentException::class,
            static fn () => $client->beforePaymentStatus(
                'staff', [true],
                '11111111-1111-4111-8111-111111111111'
            ));
    },
    'document client never follows signed HTTP redirects' => static function (): void {
        $source = file_get_contents(dirname(__DIR__) . '/SifInternalDocumentClient.php');
        if (!is_string($source)
            || !str_contains($source, 'CURLOPT_FOLLOWLOCATION => false')
            || !str_contains($source, "'follow_location' => 0")
            || !str_contains($source, "'max_redirects' => 0")
        ) {
            throw new RuntimeException('Both curl and stream transports must forbid redirects');
        }
    },
    'document client discards interim headers before final HTTP response' => static function (): void {
        $source = file_get_contents(dirname(__DIR__) . '/SifInternalDocumentClient.php');
        if (!is_string($source)
            || !str_contains($source, "if (preg_match('~^HTTP/")
            || substr_count($source, '$responseHeaders = [];') < 3
        ) {
            throw new RuntimeException('Interim/proxy headers may contaminate the final response');
        }
    },
    'session actor rejects CRLF before HMAC' => static function (): void {
        uc004Throws(RuntimeException::class, static fn () =>
            SifInvoiceBeforePaymentAccess::resolve(
                new Uc004TestActor(true, "staff\r\nX-Test: injected"),
                new Uc004TestIntranet()
            ), 401);
    },
    'session actor rejects oversized identity' => static function (): void {
        uc004Throws(RuntimeException::class, static fn () =>
            SifInvoiceBeforePaymentAccess::resolve(
                new Uc004TestActor(true, str_repeat('A', 121)),
                new Uc004TestIntranet()
            ), 401);
    },
    'session role rejects control characters' => static function (): void {
        uc004Throws(RuntimeException::class, static fn () =>
            SifInvoiceBeforePaymentAccess::resolve(
                new Uc004TestActor(true, 'staff', ["ADMIN\r\nOTHER"]),
                new Uc004TestIntranet()
            ), 401);
    },
    'session role rejects comma-joined role spoofing' => static function (): void {
        uc004Throws(RuntimeException::class, static fn () =>
            SifInvoiceBeforePaymentAccess::resolve(
                new Uc004TestActor(true, 'staff', ['ADMIN,ROOT']),
                new Uc004TestIntranet()
            ), 401);
    },
    'session role rejects non-string type' => static function (): void {
        uc004Throws(RuntimeException::class, static fn () =>
            SifInvoiceBeforePaymentAccess::resolve(
                new Uc004TestActor(true, 'staff', [true]),
                new Uc004TestIntranet()
            ), 401);
    },
];

foreach ($tests as $name => $test) {
    try {
        $test();
        echo "[PASS] $name\n";
    } catch (Throwable $error) {
        fwrite(STDERR, "[FAIL] $name: {$error->getMessage()}\n");
        exit(1);
    }
}
echo count($tests) . " UC-004 PHP unit tests passed (no DB/HTTP)\n";
