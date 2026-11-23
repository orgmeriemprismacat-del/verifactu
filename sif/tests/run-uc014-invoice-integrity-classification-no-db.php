<?php

declare(strict_types=1);

// Offline regression for UC-014 approved Redsys receipts stopped by SQLSTATE 23000.
// No MySQL, HTTP, Redsys gateway, fiscal writes or money movement.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Service\InvoiceService;

final class MissingInvoiceStatement extends PDOStatement
{
    public function __construct() {}
    public function execute(?array $params = null): bool { return true; }
    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed { return false; }
}

final class MissingInvoicePdo extends PDO
{
    public bool $active = false;
    public int $rollbacks = 0;

    public function __construct() {}
    public function beginTransaction(): bool
    {
        if ($this->active) { throw new RuntimeException('Unexpected nested transaction'); }
        $this->active = true;
        return true;
    }
    public function inTransaction(): bool { return $this->active; }
    public function commit(): bool { throw new RuntimeException('Unexpected COMMIT on failed collision'); }
    public function rollBack(): bool
    {
        $this->rollbacks++;
        $this->active = false;
        return true;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (!str_contains($query, 'SELECT * FROM factura WHERE IDEMPOTENCY_KEY')) {
            throw new RuntimeException('Unexpected SQL in no-DB fixture');
        }
        return new MissingInvoiceStatement();
    }
}

function integrityException(string $sqlstate, int $driverCode, string $driverMessage): PDOException
{
    $error = new PDOException('Synthetic DB failure');
    $error->errorInfo = [$sqlstate, $driverCode, $driverMessage];
    return $error;
}

function checkIntegrity(bool $ok, string $message): void
{
    if (!$ok) { throw new RuntimeException($message); }
}

$ref = new ReflectionClass(InvoiceService::class);
$service = $ref->newInstanceWithoutConstructor();
$classifier = $ref->getMethod('isDuplicateKeyException');
foreach ([
    ['23000', 1062, true],
    ['23000', 1452, false],
    ['23000', 1048, false],
    ['23000', 3819, false],
    ['42000', 1062, false],
] as [$sqlstate, $code, $expected]) {
    $actual = $classifier->invoke($service, integrityException($sqlstate, $code, 'fixture'));
    checkIntegrity($actual === $expected, "Incorrect driver code classification: {$sqlstate} / {$code}");
}

$constraint = $ref->getMethod('duplicateKeyConstraintName');
$original = integrityException('23000', 1062,
    "Duplicate entry 'PRIVATE_CUSTOMER_DATA' for key 'factura.uq_factura_num'");
checkIntegrity(
    $constraint->invoke($service, $original) === 'factura.uq_factura_num',
    'Expected only a whitelisted index identifier'
);
checkIntegrity(
    $constraint->invoke($service, integrityException('23000', 1062, 'opaque SQL error'))
        === 'UNKNOWN_KEY',
    'Fallback must not leak raw SQL error values'
);

// A 1062 on any other unique index must NEVER be silently accepted as a
// replay of an invoice that does not exist by its original idempotency key.
$db = new MissingInvoicePdo();
$ref->getProperty('transactions')->setValue($service, new TransactionRunner($db));
$ref->getProperty('invoices')->setValue(
    $service,
    (new ReflectionClass(InvoiceRepository::class))->newInstanceWithoutConstructor()
);
try {
    $ref->getMethod('reuseInvoiceAfterDuplicateKey')->invoke(
        $service,
        $original,
        ['idempotency_key' => 'REDSYS|CURS|IDPAG:3000003|ORDER:665437302429']
    );
    throw new RuntimeException('Unrelated duplicate was incorrectly accepted');
} catch (SifException $caught) {
    checkIntegrity((int) $caught->getCode() === 409, 'Must fail closed with conflict');
    checkIntegrity(str_contains($caught->getMessage(), 'factura.uq_factura_num'), 'Index not exposed');
    checkIntegrity(!str_contains($caught->getMessage(), 'PRIVATE_CUSTOMER_DATA'), 'Raw SQL value leaked');
}
checkIntegrity($db->rollbacks === 1 && !$db->inTransaction(), 'Missing rollback');

echo "UC014 SQLSTATE integrity classification and unrelated 1062 replay: PASS\n";
