<?php

declare(strict_types=1);

/**
 * Exercise the ACTUAL AeatReconciliationRecordGuard::assertBound() and
 * FiscalQueueRepository::assertImmutablePayload() on synthetic PDO SELECTs.
 *
 * No driver, MySQL, SOAP, certificates, private evidence files or mutations.
 * Run: php sif/tests/run-uc009-record-binding-pdo-no-db.php
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\FiscalQueueRepository;
use Prisma\Sif\Service\AeatReconciliationRecordGuard;

final class Uc009BoundStatement extends PDOStatement
{
    public ?array $parameters = null;

    public function __construct(private mixed $row)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->parameters = $params;
        return true;
    }

    public function fetch(
        int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT,
        int $cursorOffset = 0
    ): mixed {
        return $this->row ?? false;
    }
}

final class Uc009BoundPdo extends PDO
{
    /** @var list<string> */
    public array $queries = [];
    /** @var list<Uc009BoundStatement> */
    public array $statements = [];

    public function __construct(
        public mixed $attemptRecord,
        public mixed $frozenRecord,
        public bool $failPrepare = false
    ) {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if ($this->failPrepare) {
            throw new PDOException('SYNTHETIC_UC009_DATABASE_UNAVAILABLE');
        }

        if (str_contains($query, 'FROM factura_registres')
            && str_contains($query, 'WHERE ID = ?')
            && str_contains($query, 'FOR UPDATE')
        ) {
            $result = $this->attemptRecord;
        } elseif (str_contains($query, 'FROM factura_registres')
            && str_contains($query, 'WHERE UUID_FACTURA = ? AND FISCAL_ORDER = ?')
        ) {
            $result = $this->frozenRecord;
        } else {
            throw new RuntimeException('Unexpected or mutating SQL from record binding guard');
        }

        $statement = new Uc009BoundStatement($result);
        $this->statements[] = $statement;
        return $statement;
    }
}

$uuid = 'abcdefab-cdef-4abc-8def-abcdefabcdef';
$payload = ['fiscal_order' => 3, 'aeat' => ['fixture_type' => 'F1']];
$queueItem = [
    'ID' => 7,
    'UUID_FACTURA' => $uuid,
    'PAYLOAD_JSON' => json_encode($payload, JSON_THROW_ON_ERROR),
];
$attempt = ['FISCAL_QUEUE_ID' => 7, 'FACTURA_REGISTRE_ID' => 42];
$record = ['ID' => 42, 'UUID_FACTURA' => $uuid, 'FISCAL_ORDER' => 3];
$frozen = [
    'PAYLOAD_JSON' => json_encode($payload, JSON_THROW_ON_ERROR),
    'HASH_FACT' => (new HashCalculator())->calculate($payload, null),
    'HASH_FACT_ANT' => null,
];

$passed = 0;
$failed = 0;

$case = static function (
    string $name,
    ?string $errorClass,
    array $queue,
    array $attemptRow,
    array $payloadRow,
    Uc009BoundPdo $db,
    ?callable $inspect = null
) use (&$passed, &$failed): void {
    try {
        AeatReconciliationRecordGuard::assertBound(
            $db, new FiscalQueueRepository(), $queue, $attemptRow, $payloadRow
        );
        if ($errorClass !== null) {
            throw new RuntimeException('Expected failure did not occur');
        }
        if ($inspect !== null) {
            $inspect($db);
        }
        ++$passed;
        echo "[PASS] {$name}\n";
    } catch (Throwable $error) {
        if ($errorClass !== null && $error instanceof $errorClass
            && ($errorClass !== SifException::class || $error->getCode() === 409)
        ) {
            ++$passed;
            echo "[PASS] {$name} blocked (" . get_class($error) . ")\n";
            return;
        }
        ++$failed;
        fwrite(STDERR, "[FAIL] {$name}: {$error->getMessage()}\n");
    }
};

$case('valid locked attempt and immutable hash-chain', null,
    $queueItem, $attempt, $payload, new Uc009BoundPdo($record, $frozen),
    static function (Uc009BoundPdo $db) use ($uuid): void {
        if (count($db->queries) !== 2 || count($db->statements) !== 2
            || $db->statements[0]->parameters !== ['42']
            || $db->statements[1]->parameters !== [$uuid, 3]
            || !str_contains($db->queries[0], 'FOR UPDATE')
        ) {
            throw new RuntimeException('Unexpected record lock or immutable payload SQL bindings');
        }
        foreach ($db->queries as $sql) {
            if (preg_match('/^\s*SELECT\b/i', $sql) !== 1) {
                throw new RuntimeException('Binding guard attempted a mutation');
            }
        }
    }
);
$case('foreign attempt points to another fiscal record', SifException::class,
    $queueItem, $attempt, $payload, new Uc009BoundPdo(
        array_replace($record, ['UUID_FACTURA' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee']), $frozen
    ));
$case('fiscal order cannot be substituted', SifException::class,
    $queueItem, $attempt, $payload, new Uc009BoundPdo(
        array_replace($record, ['FISCAL_ORDER' => 4]), $frozen
    ));
$case('attempt references missing fiscal record', SifException::class,
    $queueItem, $attempt, $payload, new Uc009BoundPdo(false, $frozen));
$case('frozen fiscal registration missing', SifException::class,
    $queueItem, $attempt, $payload, new Uc009BoundPdo($record, false));
$case('frozen fiscal payload modified after issue', SifException::class,
    $queueItem, $attempt, $payload, new Uc009BoundPdo($record, array_replace($frozen, [
        'PAYLOAD_JSON' => json_encode(array_replace($payload, ['fiscal_order' => 4]), JSON_THROW_ON_ERROR),
    ])));
$case('frozen chain hash modified after issue', SifException::class,
    $queueItem, $attempt, $payload, new Uc009BoundPdo($record, array_replace($frozen, [
        'HASH_FACT' => str_repeat('0', 64),
    ])));
$case('queue/attempt ID mismatch', SifException::class,
    $queueItem, array_replace($attempt, ['FISCAL_QUEUE_ID' => 8]),
    $payload, new Uc009BoundPdo($record, $frozen));
$case('malformed attempt record ID fails before SQL', SifException::class,
    $queueItem, array_replace($attempt, ['FACTURA_REGISTRE_ID' => '42e0']),
    $payload, new Uc009BoundPdo($record, $frozen));
$case('PDO failure remains PDOException, not fabricated fiscal conflict', PDOException::class,
    $queueItem, $attempt, $payload, new Uc009BoundPdo($record, $frozen, true));

echo "UC-009 bound fiscal record and frozen chain FakePDO: {$passed} PASS / {$failed} FAIL\n";
exit($failed === 0 && $passed === 10 ? 0 : 1);
