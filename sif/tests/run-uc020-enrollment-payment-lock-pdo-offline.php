<?php

declare(strict_types=1);

/** UC-020/UC-021 shared enrollment payment mutex: offline PDO fault matrix. */
require __DIR__ . '/../src/Exception/SifException.php';
require __DIR__ . '/../src/Repository/EnrollmentPaymentFlowLockRepository.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

final class Uc020LockStmt extends PDOStatement
{
    public array $parameters = [];
    public function __construct(private array $step)
    {
    }
    public function execute(?array $params = null): bool
    {
        $this->parameters = $params ?? [];
        if (($this->step['execute_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SQL_EXECUTE_ERROR');
        }
        return ($this->step['execute_false'] ?? false) !== true;
    }
    public function fetchColumn(int $column = 0): mixed
    {
        if (($this->step['fetch_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SQL_FETCH_ERROR');
        }
        return $this->step['row'] ?? false;
    }
    public function errorCode(): ?string
    {
        return $this->step['sqlstate'] ?? '00000';
    }
}

final class Uc020LockDb extends PDO
{
    public array $queries = [];
    public array $statements = [];
    private int $position = 0;
    public function __construct(private array $steps, private bool $transaction = true)
    {
    }
    public function inTransaction(): bool
    {
        return $this->transaction;
    }
    public function prepare(string $sql, array $options = []): PDOStatement|false
    {
        $this->queries[] = $sql;
        if (!array_key_exists($this->position, $this->steps)) {
            throw new LogicException('Unexpected query beyond synthetic steps');
        }
        $step = $this->steps[$this->position++];
        if (($step['prepare_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SQL_PREPARE_ERROR');
        }
        if (($step['prepare_false'] ?? false) === true) {
            return false;
        }
        return $this->statements[] = new Uc020LockStmt($step);
    }
}

$pass = 0;
$fail = 0;
function check(string $label, bool $ok): void
{
    global $pass, $fail;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $ok ? ++$pass : ++$fail;
}
function failsWith(callable $call, string $class, int $code): bool
{
    try {
        $call();
        return false;
    } catch (Throwable $e) {
        return $e instanceof $class && $e->getCode() === $code
            && !str_contains($e->getMessage(), 'PRIVATE_SQL_');
    }
}
function lockDb(array $first = [], array $second = []): Uc020LockDb
{
    return new Uc020LockDb([$first, array_replace(['row' => '41'], $second)]);
}

$repo = new EnrollmentPaymentFlowLockRepository();
$db = lockDb();
$repo->lockInscription($db, 41);
check('new-or-existing-row-lock-success', count($db->queries) === 2
    && str_contains($db->queries[0], 'INSERT IGNORE INTO enrollment_payment_flow_lock')
    && str_contains($db->queries[1], 'FOR UPDATE')
    && $db->statements[0]->parameters === ['INSCRIPCIO', 41]
    && $db->statements[1]->parameters === ['INSCRIPCIO', 41]);
foreach ([41, '41'] as $value) {
    $db = lockDb([], ['row' => $value]);
    $repo->lockInscription($db, 41);
    check('valid-db-source-id-' . gettype($value), count($db->queries) === 2);
}
foreach ([0, -1] as $id) {
    $db = new Uc020LockDb([]);
    check('invalid-source-' . $id, failsWith(fn() => $repo->lockInscription($db, $id), SifException::class, 422)
        && count($db->queries) === 0);
}
$db = new Uc020LockDb([], false);
check('transaction-required', failsWith(fn() => $repo->lockInscription($db, 41), LogicException::class, 0)
    && count($db->queries) === 0);
foreach (['prepare_false', 'execute_false', 'prepare_throw', 'execute_throw'] as $mode) {
    $db = new Uc020LockDb([[$mode => true]]);
    check('insert-' . $mode . '-503', failsWith(fn() => $repo->lockInscription($db, 41), SifException::class, 503)
        && count($db->queries) === 1);
    $db = lockDb([], [$mode => true]);
    check('select-' . $mode . '-503', failsWith(fn() => $repo->lockInscription($db, 41), SifException::class, 503)
        && count($db->queries) === 2);
}
foreach (['00000', '02000', 'HY000'] as $state) {
    $db = lockDb([], ['row' => false, 'sqlstate' => $state]);
    check('missing-locked-row-' . $state . '-503', failsWith(fn() => $repo->lockInscription($db, 41), SifException::class, 503));
}
$db = lockDb([], ['fetch_throw' => true]);
check('fetch-exception-503', failsWith(fn() => $repo->lockInscription($db, 41), SifException::class, 503));
foreach ([0, '0', 42, '42', null] as $row) {
    $db = lockDb([], ['row' => $row]);
    check('wrong-or-invalid-locked-row-' . var_export($row, true) . '-503',
        failsWith(fn() => $repo->lockInscription($db, 41), SifException::class, 503));
}
$relations = [
    ['source_type' => 'CURS', 'source_id' => 9],
    ['source_type' => 'INSCRIPCIO', 'source_id' => '7'],
    ['source_type' => 'INSCRIPCIO', 'source_id' => 2],
    ['source_type' => 'inscripcio', 'relation_type' => 'ORIGIN', 'source_id' => 7],
    ['source_type' => 'INSCRIPCIO', 'relation_type' => 'DESTINATION', 'source_id' => 999],
];
$db = new Uc020LockDb([[], ['row' => 2], [], ['row' => 7]]);
$repo->lockRelations($db, $relations);
check('multi-origin-lock-sorted-unique', count($db->statements) === 4
    && $db->statements[0]->parameters === ['INSCRIPCIO', 2]
    && $db->statements[1]->parameters === ['INSCRIPCIO', 2]
    && $db->statements[2]->parameters === ['INSCRIPCIO', 7]
    && $db->statements[3]->parameters === ['INSCRIPCIO', 7]);
foreach ([[], [['source_type' => 'CURS', 'source_id' => 7]]] as $relations) {
    check('missing-eligible-origins-422', failsWith(fn() => $repo->lockRelations(new Uc020LockDb([]), $relations), SifException::class, 422));
}
foreach (['0', '-1', '9223372036854775808', '18446744073709551616'] as $raw) {
    $db = new Uc020LockDb([]);
    check('invalid-origin-' . $raw . '-422',
        failsWith(fn() => $repo->lockRelations($db, [['source_type' => 'INSCRIPCIO', 'source_id' => $raw]]), SifException::class, 422)
        && count($db->queries) === 0);
}

echo "UC-020/021 SIF enrollment mutex PDO: {$pass} PASS / {$fail} FAIL" . PHP_EOL;
exit($fail === 0 ? 0 : 1);
