<?php

declare(strict_types=1);

// UC-020/UC-014: exercise actual private PDO/fiscal pre-issued invoice methods
// through Reflection. No DB, no bank, no SMTP and no fiscal writes.
require_once dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysCoursePaymentIntentService;

final class Uc020CourseStmt extends PDOStatement
{
    public array $bound = [];

    public function __construct(public array $setup)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->bound = $params ?? [];
        if (($this->setup['execute_throws'] ?? false) === true) {
            throw new PDOException('SECRET_PDO_EXECUTE');
        }
        return ($this->setup['execute_false'] ?? false) !== true;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (($this->setup['column_throws'] ?? false) === true) {
            throw new PDOException('SECRET_PDO_FETCH');
        }
        return $this->setup['column'] ?? false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array|false
    {
        if (($this->setup['all_throws'] ?? false) === true) {
            throw new PDOException('SECRET_PDO_FETCH_ALL');
        }
        return $this->setup['all'] ?? [];
    }

    public function errorCode(): ?string
    {
        if (($this->setup['state_throws'] ?? false) === true) {
            throw new PDOException('SECRET_PDO_STATE');
        }
        return array_key_exists('state', $this->setup) ? $this->setup['state'] : '00000';
    }
}

final class Uc020CourseDb extends PDO
{
    public array $queries = [];
    public array $statements = [];
    private int $next = 0;
    public int $begins = 0;
    public int $commits = 0;
    public int $rollbacks = 0;

    public function __construct(public array $steps = [], public array $tx = [])
    {
    }

    public function prepare(string $sql, array $options = []): PDOStatement|false
    {
        $this->queries[] = $sql;
        if (!array_key_exists($this->next, $this->steps)) {
            throw new LogicException('Unexpected extra SQL query');
        }
        $step = $this->steps[$this->next++];
        if (($step['prepare_throws'] ?? false) === true) {
            throw new PDOException('SECRET_PDO_PREPARE');
        }
        if (($step['prepare_false'] ?? false) === true) {
            return false;
        }
        return $this->statements[] = new Uc020CourseStmt($step);
    }

    public function beginTransaction(): bool
    {
        ++$this->begins;
        if (($this->tx['begin_throws'] ?? false) === true) {
            throw new PDOException('SECRET_PDO_BEGIN');
        }
        return ($this->tx['begin_false'] ?? false) !== true;
    }

    public function commit(): bool
    {
        ++$this->commits;
        if (($this->tx['commit_throws'] ?? false) === true) {
            throw new PDOException('SECRET_PDO_COMMIT');
        }
        return ($this->tx['commit_false'] ?? false) !== true;
    }

    public function rollBack(): bool
    {
        ++$this->rollbacks;
        if (($this->tx['rollback_throws'] ?? false) === true) {
            throw new PDOException('SECRET_PDO_ROLLBACK');
        }
        return ($this->tx['rollback_false'] ?? false) !== true;
    }
}

function uc020OwnerCall(object $instance, string $method, mixed ...$args): mixed
{
    return (new ReflectionMethod($instance, $method))->invoke($instance, ...$args);
}

function uc020OwnerError(callable $fn, int $code): bool
{
    try {
        $fn();
        return false;
    } catch (Throwable $error) {
        return $error instanceof SifException
            && $error->getCode() === $code
            && !str_contains($error->getMessage(), 'SECRET_PDO_');
    }
}

$pass = $fail = 0;
function uc020OwnerCheck(string $name, bool $condition): void
{
    global $pass, $fail;
    echo ($condition ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $condition ? ++$pass : ++$fail;
}

$service = (new ReflectionClass(RedsysCoursePaymentIntentService::class))->newInstanceWithoutConstructor();
foreach (['beginRequired' => 'begin', 'commitRequired' => 'commit', 'rollBackRequired' => 'rollback'] as $method => $flag) {
    $db = new Uc020CourseDb();
    uc020OwnerCall($service, $method, $db);
    uc020OwnerCheck($flag . '-true', $db->{$flag === 'begin' ? 'begins' : ($flag === 'commit' ? 'commits' : 'rollbacks')} === 1);
    foreach ([$flag . '_false', $flag . '_throws'] as $fault) {
        $db = new Uc020CourseDb([], [$fault => true]);
        uc020OwnerCheck($flag . '-' . $fault . '-503', uc020OwnerError(
            fn() => uc020OwnerCall($service, $method, $db), 503
        ));
    }
}

foreach (['prepare_false', 'execute_false', 'prepare_throws', 'execute_throws'] as $fault) {
    $db = new Uc020CourseDb([[$fault => true]]);
    uc020OwnerCheck('query-' . $fault . '-503', uc020OwnerError(
        fn() => uc020OwnerCall($service, 'queryRequired', $db, 'SELECT 1', [41]), 503
    ));
}
$db = new Uc020CourseDb([[]]);
$result = uc020OwnerCall($service, 'queryRequired', $db, 'SELECT 1 WHERE ID=?', [41]);
uc020OwnerCheck('query-success-binding', $result instanceof PDOStatement && $db->statements[0]->bound === [41]);
foreach ([1, '1', 0, '0'] as $n) {
    uc020OwnerCheck('column-scalar-' . var_export($n, true),
        uc020OwnerCall($service, 'columnRequired', new Uc020CourseStmt(['column' => $n])) === $n);
}
foreach (['00000', '02000'] as $state) {
    uc020OwnerCheck('column-no-row-' . $state,
        uc020OwnerCall($service, 'columnRequired', new Uc020CourseStmt(['column' => false, 'state' => $state])) === false);
}
foreach ([null, '', 'HY000', '23000'] as $state) {
    uc020OwnerCheck('column-unknown-state-' . var_export($state, true) . '-503', uc020OwnerError(
        fn() => uc020OwnerCall($service, 'columnRequired', new Uc020CourseStmt(['column' => false, 'state' => $state])), 503
    ));
}
foreach (['column_throws', 'state_throws'] as $fault) {
    uc020OwnerCheck('column-' . $fault . '-503', uc020OwnerError(
        fn() => uc020OwnerCall($service, 'columnRequired', new Uc020CourseStmt([$fault => true])), 503
    ));
}
foreach (['all_throws', 'all_false'] as $fault) {
    uc020OwnerCheck('rows-' . $fault . '-503', uc020OwnerError(
        fn() => uc020OwnerCall($service, 'rowsRequired', new Uc020CourseStmt([$fault => true, 'all' => false])), 503
    ));
}
uc020OwnerCheck('rows-empty-is-legitimate', uc020OwnerCall($service, 'rowsRequired', new Uc020CourseStmt(['all' => []])) === []);
uc020OwnerCheck('rows-valid', uc020OwnerCall($service, 'rowsRequired', new Uc020CourseStmt(['all' => [['ID' => 41]]])) === [['ID' => 41]]);

// The invoice is EUR 80 net: one EUR 100 product, one EUR -20 discount.
$invoiceSteps = [
    ['column' => '80.00'],
    ['all' => [
        ['TOTAL' => '100.00', 'DESC_IMPORT' => '0.00', 'SOURCE_TYPE' => 'INSCRIPCIO', 'SOURCE_ID' => '41'],
        ['TOTAL' => '-20.00', 'DESC_IMPORT' => '20.00', 'SOURCE_TYPE' => '', 'SOURCE_ID' => ''],
    ]],
    ['all' => [['TIPUS_MOVIMENT' => 'CHARGE', 'IMPORT_ASSIGNAT' => '30.00']]],
];
$good = new Uc020CourseDb($invoiceSteps);
uc020OwnerCall($service, 'assertPreissuedCourseInvoiceAllocatable', $good, 'invoice-uuid', 41, 5000);
uc020OwnerCheck('preissued-80-paid30-collect50', count($good->queries) === 3
    && $good->statements[0]->bound === ['invoice-uuid']
    && $good->statements[1]->bound === ['invoice-uuid']
    && $good->statements[2]->bound === ['invoice-uuid']
    && count(array_filter($good->queries, fn(string $sql): bool => str_contains($sql, 'FOR UPDATE'))) === 3);

foreach ([0, 5001, 8000] as $requested) {
    uc020OwnerCheck('preissued-invalid-request-' . $requested . '-409', uc020OwnerError(
        fn() => uc020OwnerCall($service, 'assertPreissuedCourseInvoiceAllocatable', new Uc020CourseDb($invoiceSteps), 'invoice-uuid', 41, $requested), 409
    ));
}
foreach (range(0, 2) as $step) {
    foreach (['prepare_false', 'execute_false', 'prepare_throws', 'execute_throws'] as $fault) {
        $steps = $invoiceSteps;
        $steps[$step] = [$fault => true];
        uc020OwnerCheck('preissued-step-' . $step . '-' . $fault . '-503', uc020OwnerError(
            fn() => uc020OwnerCall($service, 'assertPreissuedCourseInvoiceAllocatable', new Uc020CourseDb($steps), 'invoice-uuid', 41, 5000), 503
        ));
    }
}
foreach ([1, 2] as $step) {
    foreach (['all_false', 'all_throws'] as $fault) {
        $steps = $invoiceSteps;
        $steps[$step] = [$fault => true, 'all' => false];
        uc020OwnerCheck('preissued-row-read-' . $step . '-' . $fault . '-503', uc020OwnerError(
            fn() => uc020OwnerCall($service, 'assertPreissuedCourseInvoiceAllocatable', new Uc020CourseDb($steps), 'invoice-uuid', 41, 5000), 503
        ));
    }
}
foreach ([null, 'HY000'] as $state) {
    $steps = $invoiceSteps;
    $steps[0] = ['column' => false, 'state' => $state];
    uc020OwnerCheck('preissued-failed-total-' . var_export($state, true) . '-503', uc020OwnerError(
        fn() => uc020OwnerCall($service, 'assertPreissuedCourseInvoiceAllocatable', new Uc020CourseDb($steps), 'invoice-uuid', 41, 5000), 503
    ));
}
$steps = $invoiceSteps;
$steps[0] = ['column' => false, 'state' => '02000'];
uc020OwnerCheck('preissued-no-invoice-409', uc020OwnerError(
    fn() => uc020OwnerCall($service, 'assertPreissuedCourseInvoiceAllocatable', new Uc020CourseDb($steps), 'invoice-uuid', 41, 5000), 409
));
$steps = $invoiceSteps;
$steps[1]['all'][0]['SOURCE_ID'] = '42';
uc020OwnerCheck('preissued-wrong-student-409', uc020OwnerError(
    fn() => uc020OwnerCall($service, 'assertPreissuedCourseInvoiceAllocatable', new Uc020CourseDb($steps), 'invoice-uuid', 41, 5000), 409
));
$steps = $invoiceSteps;
$steps[2]['all'][0]['IMPORT_ASSIGNAT'] = '80.00';
uc020OwnerCheck('preissued-fully-paid-409', uc020OwnerError(
    fn() => uc020OwnerCall($service, 'assertPreissuedCourseInvoiceAllocatable', new Uc020CourseDb($steps), 'invoice-uuid', 41, 5000), 409
));
$steps = $invoiceSteps;
$steps[2]['all'][0]['TIPUS_MOVIMENT'] = 'UNVERIFIED';
uc020OwnerCheck('preissued-unknown-payment-409', uc020OwnerError(
    fn() => uc020OwnerCall($service, 'assertPreissuedCourseInvoiceAllocatable', new Uc020CourseDb($steps), 'invoice-uuid', 41, 5000), 409
));

printf('UC-020 course owner PDO: %d PASS / %d FAIL' . PHP_EOL, $pass, $fail);
exit($fail === 0 && $pass >= 40 ? 0 : 1);
