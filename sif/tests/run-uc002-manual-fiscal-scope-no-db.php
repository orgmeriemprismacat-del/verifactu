<?php

declare(strict_types=1);

/**
 * UC-002 native pure/PDO-double tests for SIF fiscal-source API guard.
 * No DB connection, CREATE/INSERT/UPDATE, SMTP, HMAC network or fiscal write.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(2); }
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\Uc002ManualInvoiceScopeGuard;

final class Uc002ScopeFakeStatement extends PDOStatement
{
    public ?array $params = null;
    public function __construct(private array $rows, private ?array $invoice = null) {}
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($mode !== PDO::FETCH_ASSOC) throw new RuntimeException('Wrong invoice fetch mode');
        return $this->invoice ?? false;
    }
    public function execute(?array $params = null): bool
    {
        $this->params = $params;
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode !== PDO::FETCH_COLUMN) throw new RuntimeException('Wrong fixture fetch mode');
        return $this->rows;
    }
}
final class Uc002ScopeFakeDb extends PDO
{
    public array $sql = [];
    public function __construct(
        public array $relations, public array $lines, public bool $active = true,
        public ?array $invoice = [
            'ESTAT_FACTURA' => 'ISSUED', 'TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'A',
        ]
    ) {}
    public function inTransaction(): bool { return $this->active; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql[] = $query;
        if (str_contains($query, 'FROM factura WHERE')) return new Uc002ScopeFakeStatement([], $this->invoice);
        if (str_contains($query, 'FROM fact_rels')) return new Uc002ScopeFakeStatement($this->relations);
        if (str_contains($query, 'FROM factura_linia')) return new Uc002ScopeFakeStatement($this->lines);
        throw new RuntimeException('Unexpected SQL in UC002 fiscal guard');
    }
}
function uc002ScopePayload(): array
{
    return [
        'source_channel' => 'INTRANET',
        'method' => 'MANUAL',
        'flow_variant' => 'CURS',
        'allocations' => [[
            'uuid_factura' => '11111111-1111-4111-8111-111111111111',
            'allocation_type' => 'INVOICE_PAYMENT',
            'amount' => '25.00',
        ]],
    ];
}
function uc002ScopeExpectBlocked(Uc002ScopeFakeDb $db, array $payload): void
{
    try {
        (new Uc002ManualInvoiceScopeGuard())->assertOrdinary($db, $payload);
    } catch (SifException|LogicException) {
        return;
    }
    throw new RuntimeException('Unverified fiscal source reached ordinary manual CHARGE');
}

$cases = [
    'ordinary course and enrollment sources pass locked gate' => static function (): void {
        $db = new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO']);
        (new Uc002ManualInvoiceScopeGuard())->assertOrdinary($db, uc002ScopePayload());
        if (count($db->sql) !== 3 || !str_contains($db->sql[0], 'FROM factura WHERE')
            || !str_contains($db->sql[0], 'FOR UPDATE')
            || !str_contains($db->sql[1], 'FOR UPDATE')
            || !str_contains($db->sql[2], 'FOR UPDATE')) {
            throw new RuntimeException('Expected invoice and two locked source SELECTs');
        }
    },
    'ordinary enrollment line without relations still passes' => static function (): void {
        (new Uc002ManualInvoiceScopeGuard())->assertOrdinary(
            new Uc002ScopeFakeDb([], ['INSCRIPCIO']), uc002ScopePayload()
        );
    },
    'installment allocation preserves dedicated-compatible ordinary scope' => static function (): void {
        $p = uc002ScopePayload(); $p['allocations'][0]['allocation_type'] = 'INSTALLMENT_PAYMENT';
        (new Uc002ManualInvoiceScopeGuard())->assertOrdinary(
            new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO']), $p
        );
    },
    'missing fiscal invoice cannot be charged' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO'], true, null), uc002ScopePayload()),
    'draft fiscal invoice cannot be charged' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO'], true, [
            'ESTAT_FACTURA' => 'DRAFT', 'TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'A',
        ]), uc002ScopePayload()),
    'rectified fiscal invoice cannot be charged' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO'], true, [
            'ESTAT_FACTURA' => 'RECTIFIED', 'TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'A',
        ]), uc002ScopePayload()),
    'nonordinary F2 invoice cannot use ordinary manual writer' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO'], true, [
            'ESTAT_FACTURA' => 'ISSUED', 'TIPUS_FACTURA' => 'F2', 'TIPUS_SERIE' => 'A',
        ]), uc002ScopePayload()),
    'rectificative R series cannot use ordinary manual writer' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO'], true, [
            'ESTAT_FACTURA' => 'ISSUED', 'TIPUS_FACTURA' => 'F1', 'TIPUS_SERIE' => 'R',
        ]), uc002ScopePayload()),
    'PACK relation is never ordinary' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['PACK'], ['INSCRIPCIO']), uc002ScopePayload()),
    'GRUP relation is never ordinary' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['GRUP'], ['INSCRIPCIO']), uc002ScopePayload()),
    'REGAL relation is never ordinary' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['REGAL'], ['INSCRIPCIO']), uc002ScopePayload()),
    'USOC line is never ordinary' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['USOC']), uc002ScopePayload()),
    'company line is never ordinary' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['EMPRESA']), uc002ScopePayload()),
    'claim relation is never ordinary' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['RECLAMACIO'], ['INSCRIPCIO']), uc002ScopePayload()),
    'generic discount line cannot hide unknown ownership' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO', 'DESCOMPTE']), uc002ScopePayload()),
    'unknown source type is blocked' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['UNKNOWN'], ['INSCRIPCIO']), uc002ScopePayload()),
    'NULL source type is blocked' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb([null], ['INSCRIPCIO']), uc002ScopePayload()),
    'empty fiscal source is blocked' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb([], []), uc002ScopePayload()),
    'more than 200 relations is blocked' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(array_fill(0, 201, 'CURS'), ['INSCRIPCIO']), uc002ScopePayload()),
    'declared special family is blocked even if rows look ordinary' => static function (): void {
        $p = uc002ScopePayload(); $p['flow_variant'] = 'PACK';
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO']), $p);
    },
    'malformed flow hint is blocked' => static function (): void {
        $p = uc002ScopePayload(); $p['flow_variant'] = ['CURS'];
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO']), $p);
    },
    'multi-invoice manual payment cannot bypass special scope' => static function (): void {
        $p = uc002ScopePayload(); $p['allocations'][] = $p['allocations'][0];
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO']), $p);
    },
    'special allocation type cannot use generic API' => static function (): void {
        $p = uc002ScopePayload(); $p['allocations'][0]['allocation_type'] = 'PACK_PAYMENT';
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO']), $p);
    },
    'invalid fiscal invoice UUID is blocked' => static function (): void {
        $p = uc002ScopePayload(); $p['allocations'][0]['uuid_factura'] = 'bad';
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO']), $p);
    },
    'transaction is mandatory' => static fn() =>
        uc002ScopeExpectBlocked(new Uc002ScopeFakeDb(['CURS'], ['INSCRIPCIO'], false), uc002ScopePayload()),
    'non-INTRANET channel has a distinct owner and skips this guard' => static function (): void {
        $p = uc002ScopePayload(); $p['source_channel'] = 'OTHER';
        $db = new Uc002ScopeFakeDb(['PACK'], ['PACK']);
        (new Uc002ManualInvoiceScopeGuard())->assertOrdinary($db, $p);
        if ($db->sql !== []) throw new RuntimeException('Other channel was queried');
    },
    'non-manual method is owned by another service' => static function (): void {
        $p = uc002ScopePayload(); $p['method'] = 'REDSYS';
        $db = new Uc002ScopeFakeDb(['PACK'], ['PACK']);
        (new Uc002ManualInvoiceScopeGuard())->assertOrdinary($db, $p);
        if ($db->sql !== []) throw new RuntimeException('Other payment method was queried');
    },
];

$passed = $failed = 0;
foreach ($cases as $name => $check) {
    try { $check(); ++$passed; echo '[PASS] ', $name, PHP_EOL; }
    catch (Throwable $error) { ++$failed; echo '[FAIL] ', $name, ': ', $error->getMessage(), PHP_EOL; }
}
echo "UC002 SIF fiscal scope: {$passed} PASS / {$failed} FAIL", PHP_EOL;
exit($failed === 0 && $passed === count($cases) ? 0 : 1);
