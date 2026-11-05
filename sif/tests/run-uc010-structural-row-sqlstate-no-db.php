<?php

declare(strict_types=1);

// Regression for TWO existing UC010 structural row-reader methods.
// Only PDO doubles: no DB connection, migration, trigger, grant or ledger write.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Database\Uc010MigrationSafetyGuard;
use Prisma\Sif\Database\Uc010GovernancePrefixRecoveryGuard;

final class Uc010ReadStateStatement extends \PDOStatement
{
    private bool $fetched = false;

    public function __construct(private string $fault) {}

    public function execute(?array $params = null): bool
    {
        return $this->fault !== 'execute_false';
    }

    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode !== \PDO::FETCH_ASSOC) {
            throw new \LogicException('Unexpected row protocol');
        }
        $this->fetched = true;
        if ($this->fault === 'fetch_exception') {
            throw new \RuntimeException('Synthetic fetch error');
        }
        return [['COLUMN_NAME' => 'synthetic']];
    }

    public function errorCode(): ?string
    {
        if (!$this->fetched) {
            throw new \LogicException('Status was checked before the fetch');
        }
        if ($this->fault === 'errorcode_exception') {
            throw new \RuntimeException('Synthetic SQLSTATE error');
        }
        return match ($this->fault) {
            'HY000' => 'HY000',
            '02000' => '02000',
            'null' => null,
            default => '00000',
        };
    }
}

final class Uc010ReadStatePdo extends \PDO
{
    public int $writes = 0;
    public int $reads = 0;

    public function __construct(private string $fault) {}

    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if ($query !== 'SELECT COLUMN_NAME FROM information_schema.COLUMNS') {
            throw new \LogicException('Unexpected SQL');
        }
        $this->reads++;
        return $this->fault === 'prepare_false'
            ? false
            : new Uc010ReadStateStatement($this->fault);
    }

    public function exec(string $statement): int|false
    {
        $this->writes++;
        throw new \LogicException('No mutations in UC010 reader tests');
    }
}

$checks = [
    'Uc010MigrationSafetyGuard::firstBlockRows' =>
        [new Uc010MigrationSafetyGuard(), 'firstBlockRows'],
    'Uc010GovernancePrefixRecoveryGuard::rows' =>
        [new Uc010GovernancePrefixRecoveryGuard(), 'rows'],
];
$cases = [
    'clean' => true,
    'HY000' => false,
    '02000' => false,
    'null' => false,
    'errorcode_exception' => false,
    'prepare_false' => false,
    'execute_false' => false,
    'fetch_exception' => false,
];

$passed = 0;
$failures = [];
foreach ($checks as $reader => [$instance, $method]) {
    $reflection = new \ReflectionMethod($instance, $method);
    foreach ($cases as $fault => $shouldAccept) {
        $pdo = new Uc010ReadStatePdo($fault);
        $accepted = false;
        $result = null;
        try {
            $result = $reflection->invoke($instance, $pdo,
                'SELECT COLUMN_NAME FROM information_schema.COLUMNS', []);
            $accepted = true;
        } catch (\RuntimeException $failure) {
            // Failed metadata is a hard stop before any DDL.
        }
        $okay = ($accepted === $shouldAccept
            && $pdo->writes === 0 && $pdo->reads === 1
            && (!$accepted || $result === [['COLUMN_NAME' => 'synthetic']]));
        if ($okay) $passed++; else $failures[] = $reader . '|' . $fault;
        echo ($okay ? '[PASS] ' : '[FAIL] ') . $reader . ' | ' . $fault . "\n";
    }
}
echo json_encode([
    'suite' => 'uc010-structural-row-sqlstate-no-db',
    'passed' => $passed, 'failed' => count($failures),
    'failures' => $failures, 'mysql' => 'NOT_EXECUTED',
    'schema_writes' => false,
], JSON_THROW_ON_ERROR), "\n";
exit($failures === [] && $passed === count($checks)*count($cases) ? 0 : 1);
