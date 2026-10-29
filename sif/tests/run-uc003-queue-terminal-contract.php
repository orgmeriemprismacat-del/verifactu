<?php

declare(strict_types=1);

/**
 * UC-003 repository terminal invariants; never opens a real database.
 * Tests the actual production repository with an unconnected PDO statement spy.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Exception\StaleRedsysJobClaimException;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;

final class Uc003TerminalContractStatement extends PDOStatement
{
    public function __construct(private Uc003TerminalContractPdo $owner) {}

    public function execute(?array $params = null): bool
    {
        $this->owner->lastParams = $params ?? [];
        return true;
    }

    public function rowCount(): int
    {
        return $this->owner->affectedRows;
    }
}

final class Uc003TerminalContractPdo extends PDO
{
    public int $prepareCalls = 0;
    public int $affectedRows = 1;
    public string $lastSql = '';
    public array $lastParams = [];

    public function __construct() {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->prepareCalls;
        $this->lastSql = $query;
        return new Uc003TerminalContractStatement($this);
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

$repository = new RedsysCallbackQueueRepository(new UuidGenerator());
$now = new DateTimeImmutable('2030-06-19 10:00:00');
$base = [
    'ok' => true,
    'uuid_factura' => '11111111-1111-4111-8111-111111111111',
    'uuid_payment' => '22222222-2222-4222-8222-222222222222',
];

// Each malformed result must fail *before SQL*, even if a direct caller
// bypassed RedsysCallbackWorker. No real financial effect is possible here.
$invalid = [
    'boolean false status' => ['status' => false],
    'boolean true status' => ['status' => true],
    'integer status' => ['status' => 0],
    'float status' => ['status' => 0.0],
    'empty fiscal array status' => ['status' => []],
    'fiscal array status' => ['status' => ['invoice' => 'ISSUED']],
    'object status' => ['status' => new stdClass()],
    'unrecognized textual status' => ['status' => 'DONE'],
    'success masquerading as RETRY' => ['status' => 'RETRY'],
    'success masquerading as INCIDENT' => ['status' => 'INCIDENT'],
    'unsuccessful result' => ['ok' => false],
    'missing payment UUID' => ['uuid_payment' => ''],
];
foreach ($invalid as $name => $overrides) {
    $db = new Uc003TerminalContractPdo();
    $rejected = false;
    try {
        $repository->markProcessed($db, 17, array_replace($base, $overrides), $now, 'worker-a', 2);
    } catch (SifException $exception) {
        $rejected = $exception->getCode() === 409;
    } catch (Throwable) {
        $rejected = false;
    }
    $check($rejected && $db->prepareCalls === 0, $name . ' fails closed before SQL');
}

// Preserve original accepted results, including explicit null and whitespace.
foreach ([
    'status absent' => $base,
    'explicit null status' => $base + ['status' => null],
    'PROCESSED status' => $base + ['status' => 'PROCESSED'],
    'whitespace-padded PROCESSED status' => $base + ['status' => ' PROCESSED '],
] as $name => $valid) {
    $db = new Uc003TerminalContractPdo();
    $success = false;
    try {
        $repository->markProcessed($db, 17, $valid, $now, 'worker-a', 2);
        $decoded = json_decode((string) ($db->lastParams[0] ?? ''), true);
        $success = $db->prepareCalls === 1
            && str_contains($db->lastSql, "STATUS = 'PROCESSED'")
            && str_contains($db->lastSql, "LOCKED_BY = ? AND ATTEMPTS = ?")
            && $db->lastParams[4] === 17
            && $db->lastParams[5] === 'worker-a'
            && $db->lastParams[6] === 2
            && $decoded === $valid;
    } catch (Throwable) {
        $success = false;
    }
    $check($success, $name . ' preserves fenced persistence');
}

$db = new Uc003TerminalContractPdo();
$db->affectedRows = 0;
$lostLease = false;
try {
    $repository->markProcessed($db, 17, $base, $now, 'worker-a', 2);
} catch (StaleRedsysJobClaimException) {
    $lostLease = true;
}
$check($lostLease && $db->prepareCalls === 1, 'stale terminal transition stays fenced');

$db = new Uc003TerminalContractPdo();
$badUtf8 = $base + ['irrelevant' => "\xB1"];
$failedEncoding = false;
try {
    $repository->markProcessed($db, 17, $badUtf8, $now, 'worker-a', 2);
} catch (SifException $exception) {
    $failedEncoding = $exception->getCode() === 422;
}
$check($failedEncoding && $db->prepareCalls === 0, 'invalid JSON encoding never reaches SQL');

echo sprintf('UC-003 queue terminal contract: %d passed, %d failed', $passed, $failed), PHP_EOL;
exit($failed === 0 && $passed === 18 ? 0 : 1);
