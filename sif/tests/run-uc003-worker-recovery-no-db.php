<?php

declare(strict_types=1);

namespace Prisma\Sif\Tests\Offline\Uc003Recovery;

// Production worker, repositories, journal, redactor and classifier; only PDO
// and the economic processor are simulated. No config, credentials or DB.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Exception\StaleRedsysJobClaimException;
use Prisma\Sif\Repository\IncidentRepository;
use Prisma\Sif\Repository\RedsysCallbackQueueRepository;
use Prisma\Sif\Service\RedsysCallbackWorker;
use Prisma\Sif\Service\RedsysJobProcessor;
use Prisma\Sif\Service\RedsysWorkerResultClassifier;

function check(bool $condition, string $message): void
{
    if (!$condition) throw new \RuntimeException($message);
}

final class RecoveryStatement extends \PDOStatement
{
    private array $result = [];
    public function __construct(private RecoveryPdo $db, private string $sql) {}
    public function execute(?array $params = null): bool
    {
        $this->result = $this->db->executeSql($this->sql, $params ?? []);
        return true;
    }
    public function fetchColumn(int $column = 0): mixed { return $this->result['column'] ?? false; }
    public function fetch(int $mode = \PDO::FETCH_DEFAULT, int $cursorOrientation = \PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    { return $this->result['row'] ?? false; }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    { return $this->result['rows'] ?? []; }
    public function rowCount(): int { return $this->result['affected'] ?? 0; }
}

final class RecoveryPdo extends \PDO
{
    public array $queue;
    public array $incidents = [];
    public array $actions = [];
    public array $events = [];
    public bool $locked = false;
    public bool $failRelease = false;
    public int $terminalUpdateAttempts = 0;
    public bool $failJournal = false;
    public bool $revokeIntent = false;
    private bool $transaction = false;
    private array $before = [];
    public function __construct(int $attempts = 1)
    {
        $this->queue = ['ID' => 17, 'STATUS' => 'PROCESSING',
            'LOCKED_BY' => 'worker-a', 'ATTEMPTS' => $attempts];
    }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    { return new RecoveryStatement($this, preg_replace('/\s+/', ' ', trim($query))); }
    public function inTransaction(): bool { return $this->transaction; }
    public function beginTransaction(): bool
    {
        check(!$this->transaction, 'Unexpected nested transaction');
        $this->before = [$this->queue, $this->incidents, $this->actions];
        $this->events[] = 'BEGIN';
        return $this->transaction = true;
    }
    public function commit(): bool
    {
        check($this->transaction, 'Commit without transaction');
        $this->transaction = false; $this->events[] = 'COMMIT';
        return true;
    }
    public function rollBack(): bool
    {
        check($this->transaction, 'Rollback without transaction');
        [$this->queue, $this->incidents, $this->actions] = $this->before;
        $this->transaction = false; $this->events[] = 'ROLLBACK';
        return true;
    }
    public function lastInsertId(?string $name = null): string { return '1'; }
    public function executeSql(string $sql, array $params): array
    {
        if (str_starts_with($sql, 'SELECT GET_LOCK')) {
            check(!$this->locked, 'Lock already held');
            $this->locked = true; $this->events[] = 'LOCK';
            return ['column' => 1];
        }
        if (str_starts_with($sql, 'SELECT RELEASE_LOCK')) {
            check($this->locked, 'Release without ownership');
            // Simulate MySQL reporting an unsuccessful lock release after a
            // completed queue write; the fake session is then made inert.
            $this->locked = false;
            $this->events[] = $this->failRelease ? 'UNLOCK_FAILED' : 'UNLOCK';
            return ['column' => $this->failRelease ? 0 : 1];
        }
        if (str_starts_with($sql, 'SELECT 1 FROM redsys_callback_queue')) {
            check($this->locked, 'Claim check without order lock');
            return ['column' => $this->queue['STATUS'] === 'PROCESSING'
                && $params === [17, $this->queue['LOCKED_BY'], $this->queue['LOCKED_BY'], $this->queue['ATTEMPTS']] ? 1 : false];
        }
        if (str_contains($sql, 'FROM redsys_payment_intent i')) {
            check($this->locked, 'Intent check without order lock');
            return ['row' => ['STATUS' => $this->revokeIntent ? 'CANCELLED' : 'PENDING',
                'REVOKED_INTENT' => $this->revokeIntent ? 'revoked-intent' : null]];
        }
        if (str_contains($sql, 'FROM redsys_signed_callback_evidence')) {
            check($this->locked, 'Evidence check without order lock');
            return ['rows' => []]; // Compatibility with pre-journal queued jobs.
        }
        if (str_starts_with($sql, 'UPDATE redsys_callback_queue')) {
            ++$this->terminalUpdateAttempts;
            check(str_contains($sql, "STATUS = 'PROCESSING' AND LOCKED_BY = ? AND ATTEMPTS = ?"),
                'Terminal update lost fencing');
            if ($this->queue['STATUS'] !== 'PROCESSING'
                || array_slice($params, -3) !== [17, $this->queue['LOCKED_BY'], $this->queue['ATTEMPTS']]) {
                return ['affected' => 0];
            }
            if (str_contains($sql, "SET STATUS = 'PROCESSED'")) {
                $this->queue['STATUS'] = 'PROCESSED';
                $this->queue['RESULT'] = json_decode($params[0], true, 512, JSON_THROW_ON_ERROR);
            } elseif (str_contains($sql, "SET STATUS = 'RETRY'")) {
                $this->queue['STATUS'] = 'RETRY';
                $this->queue['AVAILABLE_AT'] = $params[0];
                $this->queue['LAST_ERROR'] = $params[1];
            } elseif (str_contains($sql, "SET STATUS = 'INCIDENT'")) {
                check($this->transaction, 'Incident queue transition outside transaction');
                $this->queue['STATUS'] = 'INCIDENT'; $this->queue['LAST_ERROR'] = $params[0];
            } else {
                throw new \RuntimeException('Unexpected queue UPDATE');
            }
            $this->events[] = $this->queue['STATUS'];
            return ['affected' => 1];
        }
        if (str_starts_with($sql, 'SELECT * FROM errors_verifactu WHERE IDEMPOTENCY_KEY')) {
            return ['row' => false];
        }
        if (str_starts_with($sql, 'INSERT INTO errors_verifactu')) {
            check($this->transaction && $this->queue['STATUS'] === 'INCIDENT',
                'Incident and queue transition must share transaction');
            $this->incidents[] = ['ID' => 1, 'UUID_INCIDENT' => $params[0],
                'SOURCE_ID' => $params[6], 'SEVERITY' => $params[8],
                'CORRELATION_ID' => $params[9], 'REASON_CODE' => $params[12],
                'DETAILS' => $params[13], 'ESTAT' => 'OPEN'];
            $this->events[] = 'INCIDENT_INSERT';
            return ['affected' => 1];
        }
        if (str_starts_with($sql, 'SELECT * FROM errors_verifactu WHERE ID =')) {
            return ['row' => $this->incidents[0] ?? false];
        }
        if (str_starts_with($sql, 'SELECT * FROM sif_incident_action')) return ['row' => false];
        if (str_starts_with($sql, 'INSERT INTO sif_incident_action')) {
            check($this->transaction, 'Journal insert outside transaction');
            if ($this->failJournal) throw new \RuntimeException('SYNTHETIC_JOURNAL_FAILURE');
            $this->actions[] = ['type' => $params[4], 'status' => $params[6],
                'actor' => $params[9], 'role' => $params[10], 'details' => $params[12]];
            $this->events[] = 'JOURNAL_INSERT';
            return ['affected' => 1];
        }
        throw new \RuntimeException('Unexpected recovery fixture SQL: ' . $sql);
    }
}

final class RecoveryProcessor implements RedsysJobProcessor
{
    public int $calls = 0;
    public function __construct(private \Closure $action) {}
    public function process(\PDO $sifDb, array $job): array
    {
        ++$this->calls;
        return ($this->action)($sifDb, $job);
    }
}

function completed(array $extra = []): array
{
    return $extra + ['ok' => true,
        'uuid_factura' => '11111111-1111-4111-8111-111111111111',
        'uuid_payment' => '22222222-2222-4222-8222-222222222222'];
}

function process(RecoveryPdo $db, RecoveryProcessor $processor): ?array
{
    $worker = new RedsysCallbackWorker(new RedsysCallbackQueueRepository(new UuidGenerator()),
        $processor, new IncidentRepository(), 5);
    // Start with an already acquired claim. Acquisition is covered separately
    // by run-uc003-guard-unit and run-uc003-claim-acquisition-pure.
    $job = ['ID' => 17, 'UUID_JOB' => '33333333-3333-4333-8333-333333333333',
        'DS_ORDER' => '1234RECOVERY', 'LOCKED_BY' => 'worker-a',
        'ATTEMPTS' => $db->queue['ATTEMPTS']];
    try {
        return (new \ReflectionMethod($worker, 'processClaimedJob'))->invoke(
            $worker, $db, $job, new \DateTimeImmutable('2030-06-19T10:00:00+00:00'));
    } finally {
        check(!$db->locked, 'Order lock leaked after worker exit');
        check(!$db->inTransaction(), 'Owned transaction leaked after worker exit');
    }
}

function assertIncident(RecoveryPdo $db, array $result): void
{
    check($result['ok'] === false && $result['status'] === 'INCIDENT', 'Expected incident result');
    check($db->queue['STATUS'] === 'INCIDENT' && !isset($db->queue['RESULT']),
        'Invalid completion persisted as PROCESSED');
    check(count($db->incidents) === 1 && count($db->actions) === 1, 'Incident/journal missing');
    check($db->actions[0]['actor'] === 'redsys-callback-worker'
        && $db->actions[0]['role'] === 'SYSTEM', 'Journal actor lost');
    check(array_slice($db->events, -5) === ['BEGIN', 'INCIDENT', 'INCIDENT_INSERT', 'JOURNAL_INSERT', 'COMMIT'],
        'Incident transition/journal did not commit together');
    check((new RedsysWorkerResultClassifier())->classify($result) === 'INCIDENT', 'Incident not countable');
}

$tests = [];
foreach ([1 => 1, 2 => 5, 3 => 15, 4 => 60] as $attempt => $delay) {
    $tests["technical failure at attempt {$attempt} retries after {$delay} minutes"] = static function () use ($attempt, $delay): void {
        $db = new RecoveryPdo($attempt);
        $processor = new RecoveryProcessor(static function (): array {
            throw new \RuntimeException('password=SYNTHETIC_SECRET pan=4111111111111111');
        });
        $result = process($db, $processor);
        check($result === ['ok' => false, 'status' => 'RETRY'] && $processor->calls === 1, 'Retry contract changed');
        check($db->queue['STATUS'] === 'RETRY'
            && $db->queue['AVAILABLE_AT'] === (new \DateTimeImmutable('2030-06-19T10:00:00+00:00'))->modify("+{$delay} minutes")->format('Y-m-d H:i:s'),
            'Retry deadline mismatch');
        check(!str_contains($db->queue['LAST_ERROR'], 'SYNTHETIC_SECRET')
            && !str_contains($db->queue['LAST_ERROR'], '4111111111111111'), 'Retry leaked sensitive fixture');
        check($db->incidents === [] && $db->actions === [], 'Retry opened terminal incident');
        check((new RedsysWorkerResultClassifier())->classify($result) === 'RETRY', 'Retry not countable');
    };
}

foreach ([409, 422] as $code) {
    $tests["functional {$code} commits incident and journal"] = static function () use ($code): void {
        $db = new RecoveryPdo();
        $p = new RecoveryProcessor(static function () use ($code): array {
            throw $code === 409 ? SifException::conflict('fixture conflict') : SifException::validation('fixture invalid');
        });
        assertIncident($db, process($db, $p));
    };
}
$tests['fifth technical failure commits redacted incident'] = static function (): void {
    $db = new RecoveryPdo(5);
    $p = new RecoveryProcessor(static function (): array { throw new \RuntimeException('password=SYNTHETIC_SECRET'); });
    assertIncident($db, process($db, $p));
    check(!str_contains(json_encode([$db->incidents, $db->actions]), 'SYNTHETIC_SECRET'), 'Journal leaked fixture secret');
};

foreach ([
    'unknown scalar status' => completed(['status' => 'DONE']),
    'success claiming retry' => completed(['status' => 'RETRY']),
    'success claiming incident' => completed(['status' => 'INCIDENT']),
    'numeric status' => completed(['status' => 0]),
    'object status' => completed(['status' => new \stdClass()]),
    'conflicting fiscal projection' => completed(['status' => ['invoice' => 'ISSUED'],
        'fiscal_status' => ['invoice' => 'CANCELLED']]),
    'missing payment UUID' => ['ok' => true, 'uuid_factura' => 'fixture-invoice'],
    'unsuccessful processor' => ['ok' => false],
] as $name => $payload) {
    $tests[$name . ' cannot persist PROCESSED'] = static function () use ($payload): void {
        $db = new RecoveryPdo();
        $p = new RecoveryProcessor(static fn (): array => $payload);
        assertIncident($db, process($db, $p));
    };
}

$tests['journal failure rolls back both incident and queue transition'] = static function (): void {
    $db = new RecoveryPdo(); $db->failJournal = true;
    $p = new RecoveryProcessor(static function (): array { throw SifException::conflict('fixture conflict'); });
    try { process($db, $p); throw new \LogicException('Expected journal failure'); }
    catch (\RuntimeException $e) { check($e->getMessage() === 'SYNTHETIC_JOURNAL_FAILURE', 'Wrong journal error'); }
    check($db->queue['STATUS'] === 'PROCESSING' && $db->incidents === [] && $db->actions === [],
        'Partial incident commit after journal failure');
    check(end($db->events) === 'ROLLBACK', 'Missing owned rollback');
};
$tests['superseded claim cannot publish completion or incident'] = static function (): void {
    $db = new RecoveryPdo();
    $p = new RecoveryProcessor(static function (RecoveryPdo $db): array {
        $db->queue['LOCKED_BY'] = 'worker-b'; $db->queue['ATTEMPTS'] = 2;
        return completed();
    });
    try { process($db, $p); throw new \LogicException('Expected stale claim'); }
    catch (StaleRedsysJobClaimException) {}
    check($db->queue === ['ID' => 17, 'STATUS' => 'PROCESSING', 'LOCKED_BY' => 'worker-b', 'ATTEMPTS' => 2],
        'Stale worker modified new owner');
    check($db->incidents === [] && $db->actions === [], 'Stale worker published incident');
};
$tests['revoked intent becomes incident before processor effects'] = static function (): void {
    $db = new RecoveryPdo(); $db->revokeIntent = true;
    $p = new RecoveryProcessor(static fn (): array => completed());
    assertIncident($db, process($db, $p));
    check($p->calls === 0, 'Revoked intent reached economic processor');
};
$tests['pre-normalized fiscal result remains compatible with shared bridge'] = static function (): void {
    $db = new RecoveryPdo(); $fiscal = ['invoice' => 'ISSUED', 'payment' => 'PARTIAL', 'aeat' => 'PENDING'];
    $payload = completed(['status' => 'PROCESSED', 'fiscal_status' => $fiscal,
        'fiscal_documents' => [['uuid_factura' => 'fixture-invoice']]]);
    $result = process($db, new RecoveryProcessor(static fn (): array => $payload));
    check($result === $payload && $db->queue['RESULT'] === $payload, 'Already-normalized result changed');
    check((new RedsysWorkerResultClassifier())->classify($result) === 'PROCESSED', 'Completion not countable');
};

$tests['lock release failure after committed PROCESSED cannot retry receipt'] = static function (): void {
    $db = new RecoveryPdo();
    $db->failRelease = true;
    $originalFiscal = ['invoice' => 'ISSUED', 'payment' => 'PAID'];
    $p = new RecoveryProcessor(static fn (): array => completed(['status' => $originalFiscal]));
    try {
        process($db, $p);
        throw new \LogicException('Expected lock release failure');
    } catch (\RuntimeException $exception) {
        check($exception->getMessage() === 'REDSYS_ORDER_LOCK_RELEASE_FAILED',
            'Cleanup error was masked by a second queue transition');
    }
    check($p->calls === 1 && $db->queue['STATUS'] === 'PROCESSED',
        'Confirmed receipt was not persisted once');
    check(($db->queue['RESULT']['status'] ?? null) === 'PROCESSED'
        && ($db->queue['RESULT']['fiscal_status'] ?? null) === $originalFiscal,
        'Fiscal status was lost at terminal normalization');
    check($db->terminalUpdateAttempts === 1, 'Postterminal error retried or incidented the queue');
    check(array_slice($db->events, -2) === ['PROCESSED', 'UNLOCK_FAILED'],
        'Lock cleanup must follow committed terminal state');
    check($db->incidents === [] && $db->actions === [],
        'Postterminal cleanup opened a contradictory incident');
};

$failed = 0;
foreach ($tests as $name => $test) {
    try { $test(); echo "[PASS] {$name}\n"; }
    catch (\Throwable $e) { ++$failed; echo "[FAIL] {$name}: {$e->getMessage()}\n"; }
}
echo (count($tests) - $failed) . ' passed, ' . $failed . " failed (real worker/repositories, simulated PDO; no MySQL/E2E)\n";
exit($failed === 0 && count($tests) === 20 ? 0 : 1);
