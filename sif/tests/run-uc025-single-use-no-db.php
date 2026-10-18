<?php

declare(strict_types=1);

// UC-025 x UC-086 contract: audited TPV requests get one transaction.
// Pure fake PDO/writer; no MySQL, network, banking or fiscal mutations.
require __DIR__ . '/bootstrap.php';

$root = trim((string) getenv('UC025_TEST_UC086_SOURCE_ROOT'));
if ($root === '') {
    fwrite(STDERR, "[NO EXECUTAT] UC025 single-use: configure exact #927 source root\n");
    exit(2);
}
foreach (['Exception/CommitOutcomeUnknownException.php', 'Database/TransactionRunner.php',
    'Service/PaymentActionGateway.php'] as $path) {
    $source = $root . '/sif/src/' . $path;
    if (!is_file($source)) {
        fwrite(STDERR, "[NO EXECUTAT] UC025 single-use: missing dependency $path\n");
        exit(2);
    }
    require_once $source;
}
if (!method_exists(\Prisma\Sif\Database\TransactionRunner::class, 'withSingleUse')) {
    fwrite(STDERR, "[NO EXECUTAT] UC025 single-use: #927 lease not available\n");
    exit(2);
}
// Only ASCII identifiers are used in this focused runner. Other UC025 tests
// require the native mbstring extension; this shim is never used in production.
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $value, ?string $encoding = 'UTF-8'): int
    {
        if (preg_match('/[^\x00-\x7F]/', $value) === 1) {
            throw new RuntimeException('ASCII-only UC025 test shim');
        }
        return strlen($value);
    }
    echo "[LIMIT] ASCII-only mb_strlen shim; native mbstring not exercised\n";
}

final class Uc025SingleUsePdo extends PDO
{
    public int $begins = 0;
    public int $rollbacks = 0;
    public int $commits = 0;
    public int $prepares = 0;
    private bool $active = false;

    public function __construct(public int $driverCode, public string $key = 'IDEMPOTENCY_KEY') {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool { ++$this->begins; $this->active = true; return true; }
    public function rollBack(): bool { ++$this->rollbacks; $this->active = false; return true; }
    public function commit(): bool { ++$this->commits; throw new LogicException('Unexpected commit in fault fixture'); }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->prepares;
        $error = new PDOException('Synthetic key: ' . $this->key);
        $error->errorInfo = ['HY000', $this->driverCode, 'synthetic'];
        throw $error;
    }
}

final class Uc025MemoryEventWriter implements \Prisma\Sif\Repository\PaymentActionEventWriter
{
    public array $events = [];
    public function append(PDO $db, array $event): string
    {
        if ($db->inTransaction()) throw new LogicException('Fault fixture must journal outside a rolled-back transaction');
        $id = 'event-' . (count($this->events) + 1);
        $this->events[] = $event + ['uuid_event' => $id];
        return $id;
    }
}

$passed = 0;
$cases = [
    [1062, 'IDEMPOTENCY_KEY', \Prisma\Sif\Exception\SifException::class, 503],
    [1213, 'ANY_KEY', \Prisma\Sif\Exception\SifException::class, 503],
    [1205, 'ANY_KEY', \Prisma\Sif\Exception\SifException::class, 503],
    [1062, 'UNRELATED_INDEX', PDOException::class, null],
    [2006, 'ANY_KEY', PDOException::class, null],
];
foreach ($cases as [$vendorCode, $key, $expected, $httpCode]) {
    $db = new Uc025SingleUsePdo($vendorCode, $key);
    $events = new Uc025MemoryEventWriter();
    $gateway = new \Prisma\Sif\Service\PaymentActionGateway(
        $db, new \Prisma\Sif\Database\TransactionRunner($db), $events
    );
    $context = [
        'request_id' => 'request-' . $vendorCode, 'correlation_id' => 'same-review',
        'action' => 'RECONCILE', 'source_environment' => 'TEST',
        'source_channel' => 'RECONCILIATION', 'actor_type' => 'HUMAN',
        'actor_id' => 'synthetic', 'actor_role' => 'FINANCE',
        'occurred_at' => '2026-10-18 00:00:00',
        'changeset' => ['audit_scope' => 'TPV_RECONCILIATION'],
    ];
    $caught = null;
    try {
        $gateway->runService($context, static function (\Prisma\Sif\Database\TransactionRunner $runner) use ($db): array {
            return (new \Prisma\Sif\Service\TpvReconciliationService(
                $runner, new \Prisma\Sif\Repository\TpvReconciliationRepository(
                    new \Prisma\Sif\Domain\UuidGenerator()
                )
            ))->reconcile(str_repeat('a', 64), 'same-review', 'synthetic', 'same-review', [
                ['ds_order' => '000001', 'movement_type' => 'CHARGE', 'amount' => '1.00', 'movement_date' => '2026-10-16'],
            ]);
        });
    } catch (Throwable $error) {
        $caught = $error;
    }
    $outcomes = array_column($events->events, 'result');
    if (!$caught instanceof $expected || ($httpCode !== null && $caught->getCode() !== $httpCode)
        || $db->begins !== 1 || $db->rollbacks !== 1 || $db->commits !== 0 || $db->prepares !== 1
        || $outcomes !== ['REQUESTED', 'FAILED']) {
        throw new RuntimeException('FAIL single-use ' . $vendorCode . '/' . $key . ': ' .
            json_encode(['error' => $caught?->getMessage(), 'exception' => $caught ? get_class($caught) : null,
                'begins' => $db->begins, 'rollbacks' => $db->rollbacks,
                'prepares' => $db->prepares, 'outcomes' => $outcomes]));
    }
    ++$passed;
    echo "[PASS] one audited transaction, error $vendorCode/$key\n";
}
echo "UC025 single-use: $passed PASS / 0 FAIL (fake PDO, no real DB)\n";
