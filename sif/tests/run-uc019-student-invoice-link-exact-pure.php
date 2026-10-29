<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocStudentInvoiceLinkRepository;

final class Uc019StudentLinkPdo extends PDO
{
    public array $queries = [];
    public array $bindings = [];
    public function __construct(public ?array $row) {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_starts_with($query, 'SELECT ')
            || !str_contains($query, 'r.SOURCE_TYPE = \'INSCRIPCIO\'')
            || !str_contains($query, 'r.VISIBLE_ALUMNE = 1')) {
            throw new RuntimeException('Student-invoice lookup must be SELECT-only and enrollment-scoped');
        }
        $this->queries[] = $query;
        return new Uc019StudentLinkStmt($this);
    }
}
final class Uc019StudentLinkStmt extends PDOStatement
{
    public function __construct(private Uc019StudentLinkPdo $db) {}
    public function execute(?array $params = null): bool
    {
        $this->db->bindings[] = $params;
        return true;
    }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        return $this->db->row ?? false;
    }
}

$passes = 0;
$equal = static function (mixed $expected, mixed $actual, string $label) use (&$passes): void {
    if ($expected !== $actual) throw new RuntimeException($label . ': unexpected result');
    ++$passes;
};
$reject = static function (callable $fn, int $expectedCode, string $label) use (&$passes): void {
    try {
        $fn();
    } catch (SifException $exception) {
        if ($exception->getCode() !== $expectedCode) {
            throw new RuntimeException($label . ': expected ' . $expectedCode . ', got ' . $exception->getCode());
        }
        ++$passes;
        return;
    }
    throw new RuntimeException($label . ': malformed invoice link was accepted');
};
$row = [
    'UUID_FACTURA' => 'invoice-uuid',
    'SOURCE_CHANNEL' => 'REDSYS',
    'IDEMPOTENCY_KEY' => 'REDSYS|USOC_ALUMNE|IDPAG:201|ORDER:00001',
    'TOTAL' => '10.00',
];
$repo = new UsocStudentInvoiceLinkRepository();
$db = new Uc019StudentLinkPdo($row);
$repo->assertMatches($db, 'invoice-uuid', 101, 201, '10.00');
$equal([['invoice-uuid', 101, 201]], $db->bindings, 'idpag and enrollment are bound');
$equal(1, count($db->queries), 'single read');
$repo->assertMatches(new Uc019StudentLinkPdo($row), 'invoice-uuid', 101, 201, '010.0');
++$passes;
foreach (['10.004', '10e0', '9.995', '10.01', '10,00', '-10.00', ''] as $bad) {
    $invalid = $row;
    $invalid['TOTAL'] = $bad;
    $reject(static fn () => $repo->assertMatches(new Uc019StudentLinkPdo($invalid), 'invoice-uuid', 101, 201, '10.00'), 409, 'invalid stored total ' . $bad);
}
$float = $row;
$float['TOTAL'] = 10.0;
$reject(static fn () => $repo->assertMatches(new Uc019StudentLinkPdo($float), 'invoice-uuid', 101, 201, '10.00'), 409, 'float total forbidden');
foreach (['10.004', '10e0', '-1.00', '0.00'] as $bad) {
    $reject(static fn () => $repo->assertMatches(new Uc019StudentLinkPdo($row), 'invoice-uuid', 101, 201, $bad), 409, 'invalid expected amount ' . $bad);
}
$near = $row;
$near['TOTAL'] = '9999999999.98';
$reject(static fn () => $repo->assertMatches(new Uc019StudentLinkPdo($near), 'invoice-uuid', 101, 201, '9999999999.99'), 409, 'distinct high-value cents');
$repo->assertMatches(new Uc019StudentLinkPdo($near), 'invoice-uuid', 101, 201, '9999999999.98');
++$passes;
$reject(static fn () => $repo->assertMatches(new Uc019StudentLinkPdo(null), 'invoice-uuid', 101, 201, '10.00'), 409, 'missing invoice');
$wrong = $row;
$wrong['SOURCE_CHANNEL'] = 'INTRANET';
$reject(static fn () => $repo->assertMatches(new Uc019StudentLinkPdo($wrong), 'invoice-uuid', 101, 201, '10.00'), 409, 'wrong source');
$wrong = $row;
$wrong['IDEMPOTENCY_KEY'] = 'REDSYS|USOC_ENTITAT|IDPAG:201|ORDER:00001';
$reject(static fn () => $repo->assertMatches(new Uc019StudentLinkPdo($wrong), 'invoice-uuid', 101, 201, '10.00'), 409, 'entity invoice cannot substitute student invoice');
$reject(static fn () => $repo->assertMatches(new Uc019StudentLinkPdo($row), '', 101, 201, '10.00'), 422, 'missing UUID');
$reject(static fn () => $repo->assertMatches(new Uc019StudentLinkPdo($row), 'invoice-uuid', 0, 201, '10.00'), 422, 'missing enrollment ID');
$reject(static fn () => $repo->assertMatches(new Uc019StudentLinkPdo($row), 'invoice-uuid', 101, 0, '10.00'), 422, 'missing payment ID');

echo "UC019 student invoice link exact cents: {$passes} PASS / 0 FAIL\n";
