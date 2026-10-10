<?php

declare(strict_types=1);

final class Uc007PolicyStatement
{
    private string $url = '';
    private mixed $bound = null;
    private array $rows = [];
    private int $limit = 0;

    public function __construct(string $sql)
    {
        if (!str_contains($sql, 'WHERE URL = ?')) {
            throw new RuntimeException('Expected parameterized URL');
        }
        preg_match('/\\bLIMIT\\s+(\\d+)/i', $sql, $matches);
        $this->limit = (int) ($matches[1] ?? 0);
    }

    public function bind_param(string $type, string &$url): void
    {
        if ($type !== 's') throw new RuntimeException('URL should be bound as string');
        $this->url = $url;
    }

    public function execute(): void
    {
        $this->rows = ConnexioIntranet::$policyRows[$this->url] ?? [];
        if ($this->limit > 0) $this->rows = array_slice($this->rows, 0, $this->limit);
    }

    public function store_result(): void {}
    public function num_rows(): int { return count($this->rows); }
    public function bind_result(mixed &$roles): void { $this->bound =& $roles; }
    public function fetch(): bool
    {
        if ($this->rows === []) return false;
        $this->bound = $this->rows[0];
        return true;
    }
}

final class ConnexioIntranet
{
    public static array $policyRows = [];
    public ?object $connexio = null;
    public function connectarBD(): void {}
    public function prepare(string $sql): Uc007PolicyStatement { return new Uc007PolicyStatement($sql); }
    public function closeStmt(): void {}
    public function desconectarBD(): void {}
}

final class Uc007PolicyUser
{
    public function tePermisVisualitzacio(string $policy): bool { return $policy === 'ROLE_INVOICE_READ'; }
}

require dirname(__DIR__) . '/LegacyInvoiceReadAuthorization.php';

$passed = 0;
$failed = [];
function checkPolicy(string $description, array $rows, bool $allowed): void
{
    global $passed, $failed;
    ConnexioIntranet::$policyRows = ['/alumnes/factura/' => $rows];
    try {
        LegacyInvoiceReadAuthorization::assertCanView(new Uc007PolicyUser());
        if (!$allowed) $failed[] = "$description incorrectly allowed";
        else ++$passed;
    } catch (RuntimeException $exception) {
        if ($allowed || $exception->getCode() !== 403) $failed[] = "$description gave unexpected error {$exception->getCode()}";
        else ++$passed;
    }
}

checkPolicy('single valid policy', ['ROLE_INVOICE_READ'], true);
checkPolicy('no policy', [], false);
checkPolicy('empty policy', [''], false);
checkPolicy('duplicate identical policies', ['ROLE_INVOICE_READ', 'ROLE_INVOICE_READ'], false);
checkPolicy('duplicate contradictory policies', ['ROLE_INVOICE_READ', 'ROLE_ADMIN'], false);

foreach ($failed as $description) fwrite(STDERR, "[FAIL] $description\\n");
echo sprintf("UC-007 unique read policy: %d passed, %d failed\\n", $passed, count($failed));
exit($failed === [] ? 0 : 1);
