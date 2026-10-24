<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\GroupConfirmedReceiptFundAttributionService;

/**
 * UC-016: invoke the real GROUP fund-attribution service with fake PDO.
 * A malformed invoice SOURCE_ID must fail before fetching allocations or
 * writing funds, even if casting it to int would produce a real enrollment.
 * A canonical positive ID must pass this boundary and reach the next query.
 * No MySQL, Redsys, invoice or payment is mutated.
 */
final class Uc016FiscalSourceStatement extends PDOStatement
{
    private array $rows = [];
    private int $offset = 0;

    public function __construct(private Uc016FiscalSourceDb $db, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        $this->rows = $this->db->rowsFor($this->sql, $params ?? []);
        $this->offset = 0;
        return true;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rows = array_slice($this->rows, $this->offset);
        $this->offset = count($this->rows);
        return $rows;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        $row = $this->rows[$this->offset++] ?? null;
        return $row === null ? false : (array_values($row)[$column] ?? false);
    }
}

final class Uc016FiscalSourceDb extends PDO
{
    public int $paymentQueries = 0;
    public function __construct(public mixed $sourceId, public string $sourceType = 'INSCRIPCIO') {}
    public function inTransaction(): bool { return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc016FiscalSourceStatement($this, $query);
    }
    public function rowsFor(string $sql, array $params): array
    {
        if (str_contains($sql, 'SELECT TOTAL FROM factura')) {
            return [['TOTAL' => '100.00']];
        }
        if (str_contains($sql, 'FROM factura_linia WHERE UUID_FACTURA')) {
            return [[
                'SOURCE_TYPE' => $this->sourceType,
                'SOURCE_ID' => $this->sourceId,
                'TOTAL' => '100.00',
            ]];
        }
        if (str_contains($sql, 'FROM payment_allocation pa')) {
            ++$this->paymentQueries;
            throw new RuntimeException('REACHED_CANONICAL_PAYMENT_BOUNDARY');
        }
        throw new LogicException('Unrecognized SQL in fake PDO');
    }
}

function uc016SourceReject(mixed $sourceId, string $sourceType = 'INSCRIPCIO'): void
{
    $db = new Uc016FiscalSourceDb($sourceId, $sourceType);
    try {
        (new GroupConfirmedReceiptFundAttributionService())->allocate(
            $db, '00000000-0000-4000-8000-000000001500',
            '00000000-0000-4000-8000-000000001502', 'REDSYS|TEST-SOURCE-ID'
        );
    } catch (SifException $e) {
        if ($e->getCode() !== 409) {
            throw new RuntimeException('Expected conflict 409, got ' . $e->getCode());
        }
        if ($db->paymentQueries !== 0) {
            throw new RuntimeException('Malformed fiscal SOURCE_ID reached settlement query');
        }
        return;
    }
    throw new RuntimeException('Malformed fiscal SOURCE_ID was allowed');
}

function uc016SourceAcceptAtBoundary(int|string $sourceId): void
{
    $db = new Uc016FiscalSourceDb($sourceId);
    try {
        (new GroupConfirmedReceiptFundAttributionService())->allocate(
            $db, '00000000-0000-4000-8000-000000001500',
            '00000000-0000-4000-8000-000000001502', 'REDSYS|TEST-SOURCE-ID'
        );
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'REACHED_CANONICAL_PAYMENT_BOUNDARY'
            || $db->paymentQueries !== 1) {
            throw $e;
        }
        return;
    }
    throw new RuntimeException('Canonical ID did not reach payment preflight');
}

$tests = [
    'canonical integer fiscal SOURCE_ID reaches payment boundary' =>
        static fn () => uc016SourceAcceptAtBoundary(701),
    'canonical numeric string fiscal SOURCE_ID reaches payment boundary' =>
        static fn () => uc016SourceAcceptAtBoundary('701'),
    'suffixed invoice SOURCE_ID cannot alias a student' =>
        static fn () => uc016SourceReject('701junk'),
    'leading-zero invoice SOURCE_ID is not canonical' =>
        static fn () => uc016SourceReject('0701'),
    'exponential invoice SOURCE_ID is not canonical' =>
        static fn () => uc016SourceReject('7.01e2'),
    'decimal invoice SOURCE_ID is not canonical' =>
        static fn () => uc016SourceReject('701.0'),
    'overflow invoice SOURCE_ID cannot wrap or truncate' =>
        static fn () => uc016SourceReject('99999999999999999999999'),
    'boolean invoice SOURCE_ID cannot become student one' =>
        static fn () => uc016SourceReject(true),
    'array invoice SOURCE_ID cannot be converted to student' =>
        static fn () => uc016SourceReject([]),
    'missing invoice SOURCE_ID must fail before allocations' =>
        static fn () => uc016SourceReject(null),
    'zero invoice SOURCE_ID cannot identify a student' =>
        static fn () => uc016SourceReject(0),
    'discount source is not a GRUP student even with valid ID' =>
        static fn () => uc016SourceReject(701, 'DESCOMPTE'),
];
$pass = 0;
$fail = 0;
foreach ($tests as $name => $test) {
    try {
        $test();
        echo "[PASS] {$name}\n";
        ++$pass;
    } catch (Throwable $error) {
        echo "[FAIL] {$name}: {$error->getMessage()}\n";
        ++$fail;
    }
}
echo "{$pass} PASS / {$fail} FAIL (real attribution service, fake PDO; no DB)\n";
exit($fail === 0 ? 0 : 1);
