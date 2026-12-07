<?php
declare(strict_types=1);

/**
 * UC-112: test both *real create()* idempotency paths (first-read replay and
 * MySQL 1062 recovery) with a simulated PDO and the real SIF repository.
 *
 * A process-local DEV/TEST toggle enables a synthetic withdrawn-debt intent,
 * which intentionally avoids any real F-03/COURSE/PACK fiscal operations.
 * No network, actual MySQL, HTTP/HMAC, payments, migrations or flags change.
 */
require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Service\RedsysPaymentIntentService;

final class Uc112GenericReplayPdo extends PDO
{
    public array $queries = [];
    public ?array $saved = null;
    public ?string $blocked = null;
    public bool $initialVisible = true;
    public bool $winnerVisible = true;
    public bool $duplicateOnInsert = false;
    public bool $missingCustodyTable = false;
    public ?string $silentBankSource = null;
    public ?string $silentBankPhase = null;
    public bool $active = false;
    public int $started = 0;
    public int $committed = 0;
    public int $rolledBack = 0;
    public int $insertAttempts = 0;

    public function __construct() {}
    public function inTransaction(): bool { return $this->active; }
    public function beginTransaction(): bool { $this->active = true; ++$this->started; return true; }
    public function commit(): bool { $this->active = false; ++$this->committed; return true; }
    public function rollBack(): bool { $this->active = false; ++$this->rolledBack; return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if ($this->silentBankSource !== null
            && stripos($query, 'FROM ' . $this->silentBankSource) !== false
            && $this->silentBankPhase === 'prepare_false') {
            return false;
        }
        return new Uc112GenericReplayStatement($this, $query);
    }
}

final class Uc112GenericReplayStatement extends PDOStatement
{
    public function __construct(
        private Uc112GenericReplayPdo $db,
        private string $sql
    ) {}

    public function execute(?array $params = null): bool
    {
        $this->db->queries[] = ['sql' => $this->sql, 'params' => $params ?? []];
        if ($this->isSilentBankSource()
            && $this->db->silentBankPhase === 'execute_false') {
            return false;
        }

        if (str_starts_with($this->sql, 'INSERT INTO redsys_payment_intent')) {
            ++$this->db->insertAttempts;
            if ($this->db->duplicateOnInsert) {
                $error = new PDOException('synthetic duplicate bank order');
                $error->errorInfo = ['23000', 1062, 'Duplicate'];
                throw $error;
            }
        }
        if ($this->db->missingCustodyTable
            && str_starts_with($this->sql, 'SELECT 1 FROM redsys_signed_callback_evidence')) {
            $error = new PDOException('synthetic missing evidence table');
            $error->errorInfo = ['42S02', 1146, 'table missing'];
            throw $error;
        }
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (!str_starts_with($this->sql, 'SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ?')) {
            throw new LogicException('Unexpected fetch in UC112 replay synthetic PDO');
        }
        $locked = str_ends_with(trim($this->sql), 'FOR UPDATE');
        return (($locked ? $this->db->winnerVisible : $this->db->initialVisible)
            && $this->db->saved !== null) ? $this->db->saved : false;
    }

    private function isSilentBankSource(): bool
    {
        return $this->db->silentBankSource !== null
            && stripos($this->sql, 'FROM ' . $this->db->silentBankSource) !== false;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->isSilentBankSource()
            && $this->db->silentBankPhase === 'fetch_false') {
            return false;
        }
        return $this->db->blocked !== null && str_contains($this->sql, 'FROM ' . $this->db->blocked)
            ? 1 : false;
    }

    // Exact owner #976 repository checks SQLSTATE after an empty fetch().
    public function errorCode(): ?string
    {
        return $this->isSilentBankSource()
            && $this->db->silentBankPhase === 'fetch_false' ? 'HY000' : '00000';
    }
}

function uc112GenericService(): RedsysPaymentIntentService
{
    // Bypass constructor only to avoid unrelated course snapshot wiring;
    // this calls the original full create() and original repository methods.
    $service = (new ReflectionClass(RedsysPaymentIntentService::class))
        ->newInstanceWithoutConstructor();
    (new ReflectionProperty(RedsysPaymentIntentService::class, 'intents'))
        ->setValue($service, new RedsysPaymentIntentRepository());
    (new ReflectionProperty(RedsysPaymentIntentService::class, 'uuidGenerator'))
        ->setValue($service, new UuidGenerator());
    return $service;
}

$case = [
    'snapshot' => ['reference' => 'uc112-generic-bank-evidence'],
    'idpag' => 42,
    'source_type' => 'WITHDRAWN_COURSE_DEBT',
    'source_id' => '423',
    'expected_amount' => '12.30',
    'ds_order' => '2026UC112R1',
    'currency' => 'EUR',
    'terminal' => '1',
];
$row = [
    'UUID_INTENT' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
    'DS_ORDER' => $case['ds_order'],
    'STATUS' => 'PENDING',
    'IDPAG' => 42,
    'SOURCE_TYPE' => $case['source_type'],
    'SOURCE_ID' => $case['source_id'],
    'EXPECTED_AMOUNT' => $case['expected_amount'],
    'CURRENCY' => $case['currency'],
    'TERMINAL' => $case['terminal'],
    'SNAPSHOT_JSON' => json_encode($case['snapshot'], JSON_THROW_ON_ERROR),
    'CREATED_BY' => null,
    'EXPIRES_AT' => null, // historical SQL NULL, never an empty string
];

$passed = 0; $failed = 0;
$check = static function (string $name, bool $ok) use (&$passed, &$failed): void {
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . PHP_EOL;
    $ok ? ++$passed : ++$failed;
};
$service = uc112GenericService();
$prevEnv = getenv('SIF_ENV');
$prevFlag = getenv('SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED');
putenv('SIF_ENV=test');
putenv('SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED=1');

$call = static function (Uc112GenericReplayPdo $db) use ($case, $service): array {
    return $service->create($db, $case);
};
$reject = static function (Uc112GenericReplayPdo $db) use ($call): bool {
    try { $call($db); }
    catch (SifException $error) { return $error->getCode() === 409; }
    return false;
};
$fixture = static function () use ($row): Uc112GenericReplayPdo {
    $db = new Uc112GenericReplayPdo();
    $db->saved = $row;
    return $db;
};

try {
    $db = $fixture();
    $result = $call($db);
    $check('Ordinary replay returns original signed intent', $result['uuid_intent'] === $row['UUID_INTENT']
        && $result['ds_order'] === $case['ds_order'] && $result['idempotency_reused'] === true);
    $check('Ordinary replay uses current row lock after first read',
        count(array_filter($db->queries, static fn (array $q): bool =>
            str_contains($q['sql'], 'SELECT * FROM redsys_payment_intent')
            && str_ends_with(trim($q['sql']), 'FOR UPDATE'))) === 1);
    $check('Five bank evidence queries are executed',
        count(array_filter($db->queries, static fn (array $q): bool =>
            str_starts_with($q['sql'], 'SELECT 1 FROM '))) === 5);
    $check('Bank evidence reads are locking and byte-exact',
        count(array_filter($db->queries, static fn (array $q): bool =>
            str_starts_with($q['sql'], 'SELECT 1 FROM ')
            && str_ends_with(trim($q['sql']), 'FOR UPDATE'))) === 5
        && count(array_filter($db->queries, static fn (array $q): bool =>
            str_contains($q['sql'], 'BINARY DS_ORDER = BINARY ?')
            && $q['params'] === [$case['ds_order'], $case['ds_order']])) === 3);
    $check('Claim uses exact DS_ORDER key',
        count(array_filter($db->queries, static fn (array $q): bool =>
            str_contains($q['sql'], 'FROM payment_external_receipt_claim')
            && $q['params'] === ['DS_ORDER|' . $case['ds_order']] )) === 1);
    $check('Queue uses immutable UUID intent',
        count(array_filter($db->queries, static fn (array $q): bool =>
            str_contains($q['sql'], 'FROM redsys_callback_queue')
            && $q['params'] === [$row['UUID_INTENT']])) === 1);
    $check('Owned replay commits one transaction without inserting',
        $db->started === 1 && $db->committed === 1 && $db->rolledBack === 0
        && $db->insertAttempts === 0);

    foreach ([
        'redsys_signed_callback_evidence', 'redsys_notifications',
        'payment_transaction', 'payment_external_receipt_claim', 'redsys_callback_queue',
    ] as $table) {
        $db = $fixture(); $db->blocked = $table;
        $check('Normal replay refuses ' . $table,
            $reject($db) && $db->rolledBack === 1 && $db->committed === 0
            && $db->insertAttempts === 0);
    }

    $db = $fixture(); $db->initialVisible = false; $db->duplicateOnInsert = true;
    $result = $call($db);
    $check('MySQL 1062 winner replay uses same guarded result',
        $result['idempotency_reused'] === true && $result['uuid_intent'] === $row['UUID_INTENT']);
    $check('1062 recovery performs locking current read after failed INSERT',
        $db->insertAttempts === 1 && count(array_filter($db->queries, static fn (array $q): bool =>
            str_contains($q['sql'], 'SELECT * FROM redsys_payment_intent')
            && str_ends_with(trim($q['sql']), 'FOR UPDATE'))) === 1);
    $check('1062 replay commits its own transaction', $db->committed === 1 && $db->rolledBack === 0);

    foreach ([
        'redsys_signed_callback_evidence', 'redsys_notifications',
        'payment_transaction', 'payment_external_receipt_claim', 'redsys_callback_queue',
    ] as $table) {
        $db = $fixture(); $db->initialVisible = false; $db->duplicateOnInsert = true;
        $db->blocked = $table;
        $check('1062 recovery refuses ' . $table,
            $reject($db) && $db->insertAttempts === 1
            && $db->rolledBack === 1 && $db->committed === 0);
    }

    $db = $fixture(); $db->initialVisible = false; $db->winnerVisible = false;
    $db->duplicateOnInsert = true;
    $notDsOrder = false;
    try { $call($db); }
    catch (PDOException $e) { $notDsOrder = (int) ($e->errorInfo[1] ?? 0) === 1062; }
    $check('A different unique-key collision preserves original PDO exception',
        $notDsOrder && $db->rolledBack === 1);

    $db = $fixture(); $db->saved = null; $db->initialVisible = false;
    $new = $call($db);
    $check('Fresh nonduplicate intent still uses its original insert path',
        $new['idempotency_reused'] === false && $db->insertAttempts === 1
        && $db->started === 0 && $db->committed === 0
        && count(array_filter($db->queries, static fn (array $q): bool =>
            str_starts_with($q['sql'], 'SELECT 1 FROM '))) === 0);

    $db = $fixture(); $db->saved['EXPECTED_AMOUNT'] = '99.99';
    $check('Existing bank amount mismatch cannot reuse signed order',
        $reject($db) && $db->rolledBack === 1);
    $db = $fixture(); $db->saved['EXPIRES_AT'] = '';
    $check('Explicit blank TTL is not historical SQL NULL',
        $reject($db) && $db->rolledBack === 1);

    $db = $fixture(); $db->saved['STATUS'] = 'REVIEW';
    $check('Review status cannot become a new bank authorization',
        $reject($db) && $db->insertAttempts === 0);
    $db = $fixture(); $db->saved['EXPIRES_AT'] = '2000-01-01 00:00:00';
    $check('Expired legacy bank order cannot be reissued',
        $reject($db) && $db->insertAttempts === 0);

    $db = $fixture(); $db->missingCustodyTable = true;
    $unavailable = false;
    try { $call($db); }
    catch (SifException $e) { $unavailable = $e->getCode() === 503; }
    $check('Missing signed evidence table fails closed as 503 and rolls back',
        $unavailable && $db->rolledBack === 1 && $db->committed === 0);

    // Silent PDO bank failure must stop BOTH the existing-order and 1062
    // winner-replay entrypoints, never return idempotency_reused=true.
    foreach (['prepare_false', 'execute_false', 'fetch_false'] as $phase) {
        foreach ([false, true] as $duplicate) {
            $db = $fixture();
            $db->silentBankSource = 'redsys_signed_callback_evidence';
            $db->silentBankPhase = $phase;
            $db->initialVisible = !$duplicate;
            $db->duplicateOnInsert = $duplicate;
            $unavailable = false;
            try { $call($db); }
            catch (SifException $e) { $unavailable = $e->getCode() === 503; }
            $check('Signed bank ' . $phase . ' fails closed on '
                . ($duplicate ? '1062 replay' : 'regular replay'),
                $unavailable && $db->rolledBack === 1
                && $db->committed === 0);
        }
    }

    $db = $fixture(); $db->active = true;
    $result = $call($db);
    $check('Already owned transaction is never committed by the helper',
        $result['idempotency_reused'] === true && $db->started === 0
        && $db->committed === 0 && $db->active === true);

    $db = $fixture(); $db->active = true; $db->blocked = 'redsys_signed_callback_evidence';
    $check('Owner transaction failure is left to caller for rollback',
        $reject($db) && $db->rolledBack === 0 && $db->active === true);
} finally {
    putenv('SIF_ENV' . ($prevEnv === false ? '' : '=' . $prevEnv));
    putenv('SIF_WITHDRAWAL_DEBT_REDSYS_SETTLEMENT_ENABLED'
        . ($prevFlag === false ? '' : '=' . $prevFlag));
}

echo "UC-112 generic bank custody (real create + PDO fake): {$passed} PASS / {$failed} FAIL" . PHP_EOL;
// Keep strict accounting: the original 29 checks plus the six additional
// normal/1062 replay PDO failure scenarios added by UC-112.
exit($failed === 0 && $passed === 35 ? 0 : 1);
