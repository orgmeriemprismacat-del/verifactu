<?php

declare(strict_types=1);

// Exercise the real migration read boundary with PDO doubles only.
// No connection, migration, ledger mutation or fiscal service is invoked.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\MigrationReadOnlyPdo;

final class MigrationReadBoundaryStatement extends \PDOStatement
{
    public int $executeCalls = 0;
    public int $fetches = 0;

    public function __construct(private array $config) {}

    public function execute(?array $params = null): bool
    {
        $this->executeCalls++;
        if ($this->config['execute_throw'] ?? false) {
            throw new \PDOException('Synthetic execute failure');
        }
        return !($this->config['execute_false'] ?? false);
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if ($column !== 0 || $this->executeCalls !== 1) {
            throw new \LogicException('COUNT read did not follow one confirmed execute');
        }
        $this->fetches++;
        if ($this->config['fetch_throw'] ?? false) {
            throw new \PDOException('Synthetic scalar fetch failure');
        }
        return array_key_exists('value', $this->config) ? $this->config['value'] : 0;
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode !== \PDO::FETCH_ASSOC || $this->executeCalls !== 1) {
            throw new \LogicException('Row read did not use associative rows after one execute');
        }
        $this->fetches++;
        if ($this->config['fetch_throw'] ?? false) {
            throw new \PDOException('Synthetic rows fetch failure');
        }
        return $this->config['rows'] ?? [];
    }

    public function errorCode(): ?string
    {
        $when = $this->fetches === 0 ? 'before' : 'after';
        if ($this->config['error_throw_' . $when] ?? false) {
            throw new \PDOException('Synthetic SQLSTATE failure');
        }
        return array_key_exists('state_' . $when, $this->config)
            ? $this->config['state_' . $when] : '00000';
    }
}

final class MigrationReadBoundaryPdo extends \PDO
{
    public array $prepared = [];
    public array $statements = [];
    public array $rawQueries = [];
    public array $mutations = [];

    public function __construct(private array $config = []) {}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        $this->prepared[] = $query;
        if ($this->config['prepare_throw'] ?? false) {
            throw new \PDOException('Synthetic prepare failure');
        }
        if ($this->config['prepare_false'] ?? false) {
            return false;
        }
        $statement = new MigrationReadBoundaryStatement($this->config);
        $this->statements[] = $statement;
        return $statement;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): \PDOStatement|false
    {
        $this->rawQueries[] = $query;
        throw new \LogicException('Read helper must use confirmed prepared execution');
    }

    public function exec(string $statement): int|false
    {
        $this->mutations[] = $statement;
        throw new \LogicException('Read helper attempted a mutation');
    }

    public function beginTransaction(): bool
    {
        $this->mutations[] = 'BEGIN';
        throw new \LogicException('Read helper attempted a transaction');
    }

    public function commit(): bool
    {
        $this->mutations[] = 'COMMIT';
        throw new \LogicException('Read helper attempted a commit');
    }

    public function rollBack(): bool
    {
        $this->mutations[] = 'ROLLBACK';
        throw new \LogicException('Read helper attempted a rollback');
    }

    public function errorCode(): ?string
    {
        return '00000';
    }
}

$cases = [];
$add = static function (string $name, string $method, array $config, mixed $expected = null,
    bool $reject = false, ?string $sql = null, bool $beforeSql = false) use (&$cases): void {
    $cases[$name] = compact('method', 'config', 'expected', 'reject', 'sql', 'beforeSql');
};
foreach ([0, '0', 1, '1', PHP_INT_MAX, (string) PHP_INT_MAX] as $index => $value) {
    $add('COUNT valid canonical scalar ' . $index, 'count', ['value' => $value], (int) $value);
}
foreach ([
    'false' => false, 'NULL' => null, 'negative' => -1, 'zero float' => 0.0,
    'positive float' => 1.2, 'boolean' => true, 'leading zero' => '00',
    'plus sign' => '+0', 'exponent' => '1e2', 'nondigit' => 'abc',
    'empty' => '', 'overflow' => (string) PHP_INT_MAX . '0',
] as $name => $value) {
    $add('COUNT rejects ' . $name, 'count', ['value' => $value], null, true);
}
foreach (['count', 'rows'] as $method) {
    foreach (['HY000', null, '02000'] as $state) {
        $add($method . ' rejects pre-fetch SQLSTATE ' . ($state ?? 'NULL'), $method,
            ['state_before' => $state], null, true);
    }
    foreach (['HY000', null] as $state) {
        $add($method . ' rejects post-fetch SQLSTATE ' . ($state ?? 'NULL'), $method,
            ['state_after' => $state], null, true);
    }
    foreach (['before', 'after'] as $when) {
        $add($method . ' rejects errorCode throwing ' . $when, $method,
            ['error_throw_' . $when => true], null, true);
    }
    foreach (['prepare_false', 'prepare_throw', 'execute_false', 'execute_throw', 'fetch_throw'] as $failure) {
        $add($method . ' rejects ' . $failure, $method, [$failure => true], null, true);
    }
}
$add('COUNT zero with EOF SQLSTATE is not a scalar result', 'count', ['state_after' => '02000'], null, true);
$add('rows nonempty with EOF SQLSTATE is not qualified data', 'rows',
    ['rows' => [['ID' => 1]], 'state_after' => '02000'], null, true);
$add('rows empty success is an empty list', 'rows', [], []);
$add('rows empty EOF is an empty list', 'rows', ['state_after' => '02000'], []);
$add('rows one associative record is preserved', 'rows', ['rows' => [['ID' => 1]]], [['ID' => 1]]);
$add('rows several associative records are preserved', 'rows',
    ['rows' => [['ID' => 1], ['ID' => 2]]], [['ID' => 1], ['ID' => 2]]);
$add('rows associative envelope is not a result list', 'rows', ['rows' => ['row' => ['ID' => 1]]], null, true);
$add('rows scalar members are not row arrays', 'rows', ['rows' => [false]], null, true);
foreach ([
    'INSERT INTO synthetic_contract VALUES (1)', 'UPDATE synthetic_contract SET ID=1',
    'DELETE FROM synthetic_contract', 'ALTER TABLE synthetic_contract ADD ID INT',
    'DROP TABLE synthetic_contract', 'SET FOREIGN_KEY_CHECKS=0',
] as $index => $sql) {
    $add('non-SELECT is rejected before SQL ' . $index, $index % 2 === 0 ? 'count' : 'rows',
        [], null, true, $sql, true);
}

$passed = 0;
foreach ($cases as $name => $case) {
    $pdo = new MigrationReadBoundaryPdo($case['config']);
    try {
        $blocked = false;
        $result = null;
        $sql = $case['sql'] ?? ($case['method'] === 'count'
            ? 'SELECT COUNT(*) FROM synthetic_contract WHERE ID=?'
            : 'SELECT ID FROM synthetic_contract WHERE ID=?');
        try {
            $result = $case['method'] === 'count'
                ? MigrationReadOnlyPdo::count($pdo, $sql, [1])
                : MigrationReadOnlyPdo::rows($pdo, $sql, [1]);
        } catch (\RuntimeException|\InvalidArgumentException|\DomainException $exception) {
            $blocked = true;
        }
        $valid = $blocked === $case['reject'] && $pdo->rawQueries === [] && $pdo->mutations === [];
        if (!$case['reject']) {
            $valid = $valid && $result === $case['expected'] && count($pdo->prepared) === 1
                && count($pdo->statements) === 1 && $pdo->statements[0]->executeCalls === 1
                && $pdo->statements[0]->fetches === 1;
        }
        if ($case['beforeSql']) {
            $valid = $valid && $pdo->prepared === [] && $pdo->statements === [];
        }
        echo $valid ? '[PASS] ' : '[FAIL] ', $name, PHP_EOL;
        $passed += (int) $valid;
    } catch (\Throwable $exception) {
        echo '[FAIL] ', $name, ': ', $exception->getMessage(), PHP_EOL;
    }
}
echo 'Migration read-only PDO boundary: ', $passed, '/', count($cases), ' passed; no connection or SQL mutation', PHP_EOL;
exit($passed === count($cases) ? 0 : 1);
