<?php

declare(strict_types=1);

// Stand-alone database fake: deliberately does not connect to intranet or SIF.
final class Uc007ReadStatement
{
    private string $page = '';
    private mixed $roles = null;
    private mixed $result = null;

    public function bind_param(string $type, string &$page): void
    {
        if ($type !== 's') throw new RuntimeException('Missing bound string parameter');
        $this->page = $page;
    }

    public function execute(): void
    {
        ConnexioIntranet::$lastPage = $this->page;
        $this->result = ConnexioIntranet::$policies[$this->page] ?? null;
    }

    public int $num_rows = 0;
    public function store_result(): void { $this->num_rows = $this->result === null ? 0 : 1; }
    public function bind_result(mixed &$roles): void { $this->roles =& $roles; }
    public function fetch(): bool
    {
        if ($this->result === null) return false;
        $this->roles = $this->result;
        return true;
    }
}

final class ConnexioIntranet
{
    public static array $policies = ['/alumnes/factura/' => 'ROLE_INVOICE_READ'];
    public static string $lastPage = '';
    public static string $lastSql = '';
    public static bool $failConnection = false;
    public static int $closedStatements = 0;
    public ?object $connexio = null;

    public function connectarBD(): void
    {
        if (self::$failConnection) throw new RuntimeException('Simulated database failure', 503);
    }
    public function prepare(string $sql): Uc007ReadStatement
    {
        self::$lastSql = $sql;
        return new Uc007ReadStatement();
    }
    public function closeStmt(): void { self::$closedStatements++; }
    public function desconectarBD(): void {}
}

final class Uc007ReadUser
{
    public function __construct(private array $allowedRoles = []) {}
    public function tePermisVisualitzacio(string $roles): bool
    {
        return in_array($roles, $this->allowedRoles, true);
    }
}

require_once dirname(__DIR__) . '/LegacyInvoiceReadAuthorization.php';

$passed = 0;
$failed = [];
function uc007Check(string $label, ?int $expectedError, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        if ($expectedError !== null) $failed[] = $label . ': incorrectly granted';
        else $passed++;
    } catch (Throwable $error) {
        if ($expectedError === $error->getCode()) $passed++;
        else $failed[] = $label . ': got ' . $error->getCode() . ', expected ' . ($expectedError ?? 'success');
    }
}

uc007Check('authorized role', null, static fn() => LegacyInvoiceReadAuthorization::assertCanView(new Uc007ReadUser(['ROLE_INVOICE_READ'])));
uc007Check('missing role', 403, static fn() => LegacyInvoiceReadAuthorization::assertCanView(new Uc007ReadUser(['OTHER'])));
uc007Check('missing user', 403, static fn() => LegacyInvoiceReadAuthorization::assertCanView(null));
uc007Check('no authorization method', 403, static fn() => LegacyInvoiceReadAuthorization::assertCanView(new stdClass()));
uc007Check('missing policy row', 403, static fn() => LegacyInvoiceReadAuthorization::assertCanView(new Uc007ReadUser(['ROLE_INVOICE_READ']), '/unknown/'));
ConnexioIntranet::$policies['/alumnes/factura/'] = '  ';
uc007Check('empty role policy', 403, static fn() => LegacyInvoiceReadAuthorization::assertCanView(new Uc007ReadUser(['ROLE_INVOICE_READ'])));
ConnexioIntranet::$policies['/alumnes/factura/'] = 'ROLE_INVOICE_READ';
$untrustedPath = "/alumnes/factura/' OR '1'='1";
uc007Check('injection-looking path is bound, not interpolated', 403, static fn() => LegacyInvoiceReadAuthorization::assertCanView(new Uc007ReadUser(['ROLE_INVOICE_READ']), $untrustedPath));
if (ConnexioIntranet::$lastPage !== $untrustedPath || !str_contains(ConnexioIntranet::$lastSql, 'URL = ?')) $failed[] = 'query was not parameterized';
else $passed++;
ConnexioIntranet::$failConnection = true;
uc007Check('connection failure not fail-open', 503, static fn() => LegacyInvoiceReadAuthorization::assertCanView(new Uc007ReadUser(['ROLE_INVOICE_READ'])));
ConnexioIntranet::$failConnection = false;
if (ConnexioIntranet::$closedStatements < 4) $failed[] = 'statement cleanup unexpectedly absent';
else $passed++;

foreach ($failed as $error) fwrite(STDERR, '[FAIL] ' . $error . "\n");
echo sprintf("UC-007 read-policy fake-DB: %d passed, %d failed\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
