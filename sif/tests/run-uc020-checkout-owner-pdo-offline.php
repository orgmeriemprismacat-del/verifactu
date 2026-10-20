<?php

declare(strict_types=1);

// UC-020/UC-019: exercise the real private SQL and transaction guards by
// reflection without constructing the checkout's external dependencies.
// Fake PDO never opens a connection or creates bank/payment/fiscal state.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PrismaStudentCourseCheckoutService;

final class Uc020CheckoutStmt extends PDOStatement
{
    public array $bindings = [];

    public function __construct(private array $step)
    {
    }

    public function execute(?array $params = null): bool
    {
        $this->bindings = $params ?? [];
        if (($this->step['execute_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SQL_EXECUTE');
        }
        return ($this->step['execute_false'] ?? false) !== true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT,
        int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (($this->step['fetch_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SQL_FETCH');
        }
        return $this->step['row'] ?? false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array|false
    {
        if (($this->step['fetch_all_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SQL_FETCH_ALL');
        }
        return $this->step['rows'] ?? [];
    }

    public function errorCode(): ?string
    {
        if (($this->step['error_code_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SQL_ERROR_CODE');
        }
        return array_key_exists('sqlstate', $this->step) ? $this->step['sqlstate'] : '00000';
    }
}

final class Uc020CheckoutDb extends PDO
{
    public array $queries = [];
    public array $statements = [];
    public int $begins = 0;
    public int $commits = 0;
    public int $rollbacks = 0;
    private int $position = 0;

    public function __construct(private array $steps = [], private array $transaction = [])
    {
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->queries[] = $query;
        if (!array_key_exists($this->position, $this->steps)) {
            throw new LogicException('Unexpected extra SQL statement in synthetic PDO');
        }
        $step = $this->steps[$this->position++];
        if (($step['prepare_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_SQL_PREPARE');
        }
        if (($step['prepare_false'] ?? false) === true) {
            return false;
        }
        return $this->statements[] = new Uc020CheckoutStmt($step);
    }

    public function inTransaction(): bool
    {
        return (bool) ($this->transaction['in_transaction'] ?? true);
    }

    public function beginTransaction(): bool
    {
        ++$this->begins;
        if (($this->transaction['begin_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_BEGIN_TRANSACTION');
        }
        return ($this->transaction['begin_false'] ?? false) !== true;
    }

    public function commit(): bool
    {
        ++$this->commits;
        if (($this->transaction['commit_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_COMMIT_TRANSACTION');
        }
        return ($this->transaction['commit_false'] ?? false) !== true;
    }

    public function rollBack(): bool
    {
        ++$this->rollbacks;
        if (($this->transaction['rollback_throw'] ?? false) === true) {
            throw new PDOException('PRIVATE_ROLLBACK_TRANSACTION');
        }
        return ($this->transaction['rollback_false'] ?? false) !== true;
    }
}

function uc020Reflect(string $method, array $arguments): mixed
{
    static $service = null;
    $service ??= (new ReflectionClass(PrismaStudentCourseCheckoutService::class))
        ->newInstanceWithoutConstructor();
    return (new ReflectionMethod(PrismaStudentCourseCheckoutService::class, $method))
        ->invokeArgs($service, $arguments);
}

function uc020Expect(callable $call, int $status): bool
{
    try {
        $call();
        return false;
    } catch (Throwable $exception) {
        return $exception instanceof SifException && $exception->getCode() === $status
            && !str_contains($exception->getMessage(), 'PRIVATE_');
    }
}

$passed = $failed = 0;
function uc020Check(string $name, bool $okay): void
{
    global $passed, $failed;
    echo ($okay ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
    $okay ? ++$passed : ++$failed;
}

foreach ([
    'beginTransactionRequired' => ['begin_false', 'begin_throw', 'begins'],
    'commitRequired' => ['commit_false', 'commit_throw', 'commits'],
    'rollBackRequired' => ['rollback_false', 'rollback_throw', 'rollbacks'],
] as $method => [$retFalse, $throws, $counter]) {
    $db = new Uc020CheckoutDb();
    uc020Reflect($method, [$db]);
    uc020Check($method . '-success', $db->{$counter} === 1);
    foreach ([$retFalse, $throws] as $failure) {
        $db = new Uc020CheckoutDb([], [$failure => true]);
        uc020Check($method . '-' . $failure . '-503',
            uc020Expect(fn() => uc020Reflect($method, [$db]), 503)
            && $db->{$counter} === 1);
    }
}

foreach (['one', 'execute'] as $method) {
    foreach (['prepare_false', 'prepare_throw', 'execute_false', 'execute_throw'] as $fault) {
        $db = new Uc020CheckoutDb([[$fault => true]]);
        uc020Check($method . '-' . $fault . '-503',
            uc020Expect(fn() => uc020Reflect($method, [$db, 'SELECT X WHERE ID=?', [41]]), 503)
            && count($db->queries) === 1);
    }
    $db = new Uc020CheckoutDb([['row' => ['ID' => '41']]]);
    $result = uc020Reflect($method, [$db, 'SELECT X WHERE ID=?', [41]]);
    uc020Check($method . '-success-and-bindings',
        ($method === 'execute' ? $result === null : $result === ['ID' => '41'])
        && $db->statements[0]->bindings === [41]);
}

foreach (['00000', '02000'] as $state) {
    $db = new Uc020CheckoutDb([['row' => false, 'sqlstate' => $state]]);
    uc020Check('one-empty-' . $state, uc020Reflect('one', [$db, 'SELECT X', []]) === null);
}
foreach ([null, '', 'HY000', '23000'] as $state) {
    $db = new Uc020CheckoutDb([['row' => false, 'sqlstate' => $state]]);
    uc020Check('one-uncertain-state-' . var_export($state, true) . '-503',
        uc020Expect(fn() => uc020Reflect('one', [$db, 'SELECT X', []]), 503));
}
foreach (['fetch_throw', 'error_code_throw'] as $fault) {
    $db = new Uc020CheckoutDb([[$fault => true]]);
    uc020Check('one-' . $fault . '-503',
        uc020Expect(fn() => uc020Reflect('one', [$db, 'SELECT X', []]), 503));
}

$pending = [
    'DS_ORDER' => '20261019A', 'IDPAG' => '700',
    'NOTIFICATION_STATUS' => null, 'NOTIFICATION_ID' => null,
    'CONFIRMED_RECEIPTS' => '0',
];
$settled = [
    'DS_ORDER' => '20261018A', 'IDPAG' => '700',
    'NOTIFICATION_STATUS' => 'VALIDATED', 'NOTIFICATION_ID' => '90',
    'CONFIRMED_RECEIPTS' => '1',
];
foreach (['prepare_false', 'prepare_throw', 'execute_false', 'execute_throw',
    'fetch_all_throw'] as $fault) {
    $db = new Uc020CheckoutDb([[$fault => true]]);
    uc020Check('unsettled-' . $fault . '-503',
        uc020Expect(fn() => uc020Reflect('assertNoUnsettledIntent', [$db, 41, 700, '20261019A']), 503));
}
$db = new Uc020CheckoutDb([['rows' => false]]);
uc020Check('unsettled-fetch-all-false-503',
    uc020Expect(fn() => uc020Reflect('assertNoUnsettledIntent', [$db, 41, 700, '20261019A']), 503));
foreach ([[], [$pending], [$settled], [$settled, $pending]] as $rows) {
    $db = new Uc020CheckoutDb([['rows' => $rows]]);
    uc020Reflect('assertNoUnsettledIntent', [$db, 41, 700, '20261019A']);
    uc020Check('unsettled-valid-' . count($rows) . '-' . (count($rows) > 0 ? $rows[0]['DS_ORDER'] : 'empty'),
        count($db->queries) === 1
        && str_contains($db->queries[0], 'FOR UPDATE')
        && $db->statements[0]->bindings === ['41']);
}
foreach ([
    'foreign-idpag' => [array_replace($pending, ['IDPAG' => '701'])],
    'older-unnotified' => [array_replace($pending, ['DS_ORDER' => '20261018A'])],
    'same-notified' => [array_replace($pending, ['NOTIFICATION_ID' => 91])],
    'older-underpaid' => [array_replace($settled, ['CONFIRMED_RECEIPTS' => '0'])],
    'older-overpaid' => [array_replace($settled, ['CONFIRMED_RECEIPTS' => '2'])],
] as $name => $rows) {
    $db = new Uc020CheckoutDb([['rows' => $rows]]);
    uc020Check('unsettled-conflict-' . $name, uc020Expect(
        fn() => uc020Reflect('assertNoUnsettledIntent', [$db, 41, 700, '20261019A']), 409));
}
foreach ([null, '', 'invalid', '-1', '9223372036854775808'] as $bad) {
    $db = new Uc020CheckoutDb([['rows' => [array_replace($pending, ['CONFIRMED_RECEIPTS' => $bad])]]]);
    uc020Check('unsettled-invalid-receipt-count-' . var_export($bad, true) . '-503',
        uc020Expect(fn() => uc020Reflect('assertNoUnsettledIntent', [$db, 41, 700, '20261019A']), 503));
}

echo "UC-020 AP owner checkout PDO: {$passed} PASS / {$failed} FAIL" . PHP_EOL;
exit($failed === 0 && $passed >= 40 ? 0 : 1);
