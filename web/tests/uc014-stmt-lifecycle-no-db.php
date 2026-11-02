<?php
declare(strict_types=1);

/**
 * Real WEB DB adapter, fake database and fake statements. No network/MySQL.
 * Regression: repeated closeStmt() should not close one mysqli_stmt twice,
 * but a failed real close must still raise the original error.
 */
require_once dirname(__DIR__) . '/app/ConnexioBBDD_PreparedStatment.php';

final class Uc014FakeStatement
{
    public int $closes = 0;
    public bool $throwOnClose = false;

    public function close(): bool
    {
        if ($this->throwOnClose) {
            throw new RuntimeException('FAKE_REAL_CLOSE_ERROR');
        }
        if (++$this->closes !== 1) {
            throw new Error('mysqli_stmt object is already closed');
        }
        return true;
    }
}

final class Uc014FakeConnection
{
    /** @var array<string, Uc014FakeStatement> */
    public array $prepared = [];

    public function prepare(string $query): Uc014FakeStatement
    {
        $stmt = new Uc014FakeStatement();
        $this->prepared[$query] = $stmt;
        return $stmt;
    }
}

$tests = [];
$record = static function (string $name, bool $ok) use (&$tests): void {
    $tests[$name] = $ok;
};
$conn = new Uc014FakeConnection();
$adapter = (new ReflectionClass(ConnexioBBDDSTMT::class))
    ->newInstanceWithoutConstructor();
$adapter->connexio = $conn;

$first = $adapter->prepare('SELECT first');
$adapter->closeStmt();
$adapter->closeStmt();
$record('double-close-is-no-op', $first->closes === 1);

$second = $adapter->prepare('SELECT second');
$adapter->closeStmt();
$adapter->closeStmt();
$record('new-prepare-reopens-lifecycle', $second->closes === 1
    && $first->closes === 1);

$third = $adapter->prepare('SELECT third');
$third->throwOnClose = true;
$caught = null;
try {
    $adapter->closeStmt();
} catch (RuntimeException $e) {
    $caught = $e->getMessage();
}
$record('failed-close-is-not-suppressed',
    $caught === 'FAKE_REAL_CLOSE_ERROR' && $third->closes === 0);

$third->throwOnClose = false;
$adapter->closeStmt();
$record('retry-after-failed-close-still-closes', $third->closes === 1);

$fresh = (new ReflectionClass(ConnexioBBDDSTMT::class))
    ->newInstanceWithoutConstructor();
$raised = false;
try {
    $fresh->closeStmt();
} catch (Error $e) {
    $raised = true;
}
$record('no-prepared-statement-still-errors', $raised);

$failed = array_keys(array_filter($tests, static fn (bool $ok): bool => !$ok));
echo json_encode(['scope' => 'UC014_WEB_STMT_NO_DB', 'checks' => $tests,
    'passed' => count($tests) - count($failed),
    'total' => count($tests), 'failed' => $failed,
    'databaseConnected' => false], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($failed === [] ? 0 : 1);
