<?php

declare(strict_types=1);

/**
 * UC-003: exact DS_ORDER lookups, including the 1062 duplicate recovery path.
 * Runs against the real repository class with a deliberately case-insensitive
 * PDO test double. No connection, configuration, money movement or DDL.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Repository\RedsysNotificationRepository;

final class Uc003OrderExactStatement extends PDOStatement
{
    public function __construct(private Uc003OrderExactPdo $owner, private string $sql) {}

    public function execute(?array $params = null): bool
    {
        $this->owner->queries[] = ['sql' => $this->sql, 'params' => $params ?? []];
        if ($this->owner->forceDuplicate && str_starts_with($this->sql, 'INSERT INTO redsys_notifications')) {
            $error = new PDOException('Simulated unique DS_ORDER collision');
            $error->errorInfo = ['23000', 1062, 'Duplicate entry'];
            throw $error;
        }
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($this->owner->storedRow === null) {
            return false;
        }
        $params = $this->owner->queries[array_key_last($this->owner->queries)]['params'];
        $storedOrder = (string) $this->owner->storedRow['DS_ORDER'];
        $requestedOrder = (string) ($params[0] ?? '');
        // A normal DS_ORDER = ? comparison under a CI collation accepts both.
        if (strcasecmp($storedOrder, $requestedOrder) !== 0) {
            return false;
        }
        // BINARY comparison must reject a differently-cased signed identity.
        if (str_contains($this->sql, 'BINARY DS_ORDER = BINARY ?')
            && ($params[1] ?? null) !== $storedOrder) {
            return false;
        }
        return $this->owner->storedRow;
    }
}

final class Uc003OrderExactPdo extends PDO
{
    public array $queries = [];
    public ?array $storedRow = null;
    public bool $forceDuplicate = false;

    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new Uc003OrderExactStatement($this, $query);
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return '42';
    }
}

$passed = 0;
$failed = 0;
$check = static function (bool $condition, string $name) use (&$passed, &$failed): void {
    if ($condition) {
        ++$passed;
        echo '[PASS] ', $name, PHP_EOL;
    } else {
        ++$failed;
        echo '[FAIL] ', $name, PHP_EOL;
    }
};

$db = new Uc003OrderExactPdo();
$db->storedRow = [
    'ID' => 37,
    'DS_ORDER' => '1234AbCd',
    'IMPORT' => '10.00',
    'CURRENCY_CODE' => 'EUR',
    'TERMINAL' => '1',
    'RESPONSE_CODE' => '0000',
    'STATUS' => 'VALIDATED',
    'SIGNATURE_VERSION' => 'HMAC_SHA256_V1',
    'PAYLOAD_HASH' => str_repeat('a', 64),
];
$repository = new RedsysNotificationRepository();

$found = $repository->findByDsOrder($db, '1234AbCd');
$check(is_array($found) && $found['ID'] === 37, 'exact notification identity is found');
$query = $db->queries[array_key_last($db->queries)];
$check(str_contains($query['sql'], 'DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?'), 'lookup requires binary DS_ORDER predicate');
$check($query['params'] === ['1234AbCd', '1234AbCd'], 'lookup binds identical signed order twice');

$wrongCase = $repository->findByDsOrder($db, '1234abcd');
$check($wrongCase === null, 'case-insensitive collation cannot return another signed order');
$locked = $repository->findByDsOrder($db, '1234AbCd', true);
$query = $db->queries[array_key_last($db->queries)];
$check(is_array($locked) && $locked['ID'] === 37, 'exact locking lookup still reads the order');
$check(str_ends_with($query['sql'], ' FOR UPDATE'), 'locking lookup retains FOR UPDATE');
$check($query['params'] === ['1234AbCd', '1234AbCd'], 'locking lookup preserves exact parameters');
$check($repository->findByDsOrder($db, '1234abcd', true) === null, 'locking lookup rejects case variant');

$db->forceDuplicate = true;
$payload = [
    'currency_code' => 'EUR',
    'terminal' => '1',
    'signature_version' => 'HMAC_SHA256_V1',
    'payload_hash' => str_repeat('a', 64),
];
$replay = $repository->recordReceived($db, '1234AbCd', null, '10.00', '0000', true, $payload, 'VALIDATED');
$check(($replay['duplicate'] ?? null) === true && ($replay['notification_id'] ?? null) === 37,
    'exact duplicate of signed notification remains idempotent');

$db->storedRow['DS_ORDER'] = '1234abcd';
$rejected = false;
try {
    $repository->recordReceived($db, '1234AbCd', null, '10.00', '0000', true, $payload, 'VALIDATED');
} catch (PDOException $error) {
    $rejected = (int) ($error->errorInfo[1] ?? 0) === 1062;
}
$check($rejected, 'colliding case variant cannot be classified as an exact duplicate');
$check(count(array_filter($db->queries, static fn (array $q): bool => str_starts_with($q['sql'], 'INSERT INTO redsys_notifications'))) === 2,
    'only the two simulated INSERT attempts reach the write boundary');

echo sprintf('UC-003 notification DS_ORDER: %d passed, %d failed', $passed, $failed), PHP_EOL;
exit($failed === 0 && $passed === 11 ? 0 : 1);
